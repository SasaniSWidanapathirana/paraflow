<?php
declare(strict_types=1);

require_once __DIR__ . '/Workflow.php';
require_once __DIR__ . '/../includes/uploads.php';

/**
 * Purchase requests: a `requests` row (type 2), a `purchase_requests` row,
 * one or more `purchase_items`, an optional quotation, and routing to the
 * first workflow step (Head of Operations).
 */
final class PurchaseRequest
{
    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function activeCategories(): array
    {
        return $this->db->query('SELECT * FROM purchase_categories WHERE is_active = 1 ORDER BY category_id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function category(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM purchase_categories WHERE category_id = ? AND is_active = 1');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Validate the form and return cleaned items and the total (always calculated here).
     * Throws ValidationError with a message safe to show.
     */
    public function validate(array $d, array $rawItems, ?array $category, bool $hasQuotation): array
    {
        if (!$category) {
            throw new ValidationError('Choose a valid category.');
        }
        if ($d['title'] === '' || mb_strlen($d['title']) > 200) {
            throw new ValidationError('Enter a request title (up to 200 characters).');
        }
        if ($d['justification'] === '' || mb_strlen($d['justification']) > 2000) {
            throw new ValidationError('Enter a business justification (up to 2000 characters).');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $d['needed_by']);
        if (!$date || $date->format('Y-m-d') !== $d['needed_by'] || $date < new DateTimeImmutable('today')) {
            throw new ValidationError('Needed-by date must be today or later.');
        }

        // Each item: description, quantity and estimated unit price. The total is always calculated here.
        $items = [];
        $total = 0.0;
        foreach ($rawItems as $item) {
            $desc = trim((string)($item['description'] ?? ''));
            $qty  = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
            $rawPrice = trim((string)($item['unit_price'] ?? ''));
            if ($desc === '' && ($item['quantity'] ?? '') === '' && $rawPrice === '') {
                continue; // blank row
            }
            if ($desc === '' || mb_strlen($desc) > 255) {
                throw new ValidationError('Each item needs a description (up to 255 characters).');
            }
            if ($qty === false) {
                throw new ValidationError('Quantity must be a whole number of at least 1.');
            }
            if ($rawPrice === '' || !is_numeric($rawPrice) || (float)$rawPrice <= 0 || (float)$rawPrice > 99999999.99) {
                throw new ValidationError('Enter an estimated unit price greater than 0 for every item.');
            }
            $price = round((float)$rawPrice, 2);
            $total += round($qty * $price, 2);
            $items[] = ['description' => $desc, 'quantity' => $qty, 'unit_price' => number_format($price, 2, '.', '')];
        }
        if (!$items) {
            throw new ValidationError('Add at least one item.');
        }
        $total = round($total, 2);
        if ($total > 9999999999.99) {
            throw new ValidationError('The estimated total is too large.');
        }
        $quoteLimit = $category['quotation_required_above'] ?? null;
        if ($quoteLimit !== null && $quoteLimit !== '' && $total > (float)$quoteLimit && !$hasQuotation) {
            throw new ValidationError(sprintf('A supplier quotation is required for %s requests above LKR %s.',
                $category['category_name'], number_format((float)$quoteLimit, 2)));
        }
        return ['items' => $items, 'total' => $total];
    }

    /**
     * The category's approved and waiting requests for the year may not go above its yearly limit.
     * The category row is locked so two requests sent together cannot both use the same balance.
     * Must run inside the caller's transaction. Throws ValidationError.
     */
    private function checkCategoryLimit(int $categoryId, float $total, int $year, int $exceptRequestId = 0): void
    {
        $st = $this->db->prepare('SELECT category_name, annual_limit FROM purchase_categories WHERE category_id = ? FOR UPDATE');
        $st->execute([$categoryId]);
        $category = $st->fetch(PDO::FETCH_ASSOC);
        if (!$category || $category['annual_limit'] === null) {
            return; // no yearly limit set
        }
        $used = $this->db->prepare(
            "SELECT COALESCE(SUM(r.total_amount), 0)
             FROM requests r JOIN purchase_requests pr ON pr.request_id = r.request_id
             WHERE pr.category_id = ? AND YEAR(r.created_at) = ? AND r.request_id <> ?
               AND r.status IN ('In Review', 'Returned', 'Approved')"
        );
        $used->execute([$categoryId, $year, $exceptRequestId]);
        $remaining = max(0.0, (float)$category['annual_limit'] - (float)$used->fetchColumn());
        if ($total > $remaining + 0.004) {
            throw new ValidationError(sprintf('This request is above the remaining %d budget for %s (LKR %s left of LKR %s).',
                $year, $category['category_name'], number_format($remaining, 2), number_format((float)$category['annual_limit'], 2)));
        }
    }

    public function create(int $userId, array $d, array $items, float $total, ?array $quotation): array
    {
        $workflow = new Workflow($this->db);
        $workflowId = $workflow->activeWorkflowId(TYPE_PURCHASE);

        if ($quotation) {
            store_upload($quotation);
        }
        $this->db->beginTransaction();
        try {
            $this->checkCategoryLimit((int)$d['category_id'], $total, (int)date('Y'));
            $this->db->prepare(
                "INSERT INTO requests (reference_no, request_type_id, workflow_id, submitted_by, title, total_amount, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'In Review')"
            )->execute(['PR-TMP-' . bin2hex(random_bytes(8)), TYPE_PURCHASE, $workflowId, $userId, $d['title'], $total]);
            $id = (int)$this->db->lastInsertId();
            $reference = sprintf('PR-%s-%04d', date('Y'), $id);
            $this->db->prepare('UPDATE requests SET reference_no = ? WHERE request_id = ?')->execute([$reference, $id]);

            $this->db->prepare('INSERT INTO purchase_requests (request_id, category_id, business_justification, needed_by_date) VALUES (?, ?, ?, ?)')
                     ->execute([$id, $d['category_id'], $d['justification'], $d['needed_by']]);

            $insertItem = $this->db->prepare('INSERT INTO purchase_items (request_id, item_description, quantity, estimated_unit_price) VALUES (?, ?, ?, ?)');
            foreach ($items as $item) {
                $insertItem->execute([$id, $item['description'], $item['quantity'], $item['unit_price']]);
            }

            if ($quotation) {
                insert_attachment($this->db, $id, 'quotation', 'Quotation', $quotation, false, $userId);
            }

            $workflow->start($id, $workflowId, $total, $userId, $reference, 'Purchase request');

            $this->db->commit();
            return ['request_id' => $id, 'reference_no' => $reference, 'total_amount' => $total];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($quotation) {
                @unlink(UPLOAD_DIR . $quotation['stored_name']);
            }
            throw $e;
        }
    }

    /** Employee corrects a Returned purchase request and sends it back through approval (new cycle). */
    public function resubmit(int $userId, array $request, array $d, array $items, float $total, ?array $quotation, string $note): int
    {
        $id = (int)$request['request_id'];
        if ($quotation) {
            store_upload($quotation);
        }
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT status FROM requests WHERE request_id = ? AND submitted_by = ? FOR UPDATE');
            $lock->execute([$id, $userId]);
            if ($lock->fetchColumn() !== 'Returned') {
                throw new ValidationError('This request is no longer waiting for your correction.');
            }
            $this->checkCategoryLimit((int)$d['category_id'], $total, (int)substr((string)$request['created_at'], 0, 4), $id);
            $this->db->prepare('UPDATE requests SET title = ?, total_amount = ? WHERE request_id = ?')
                     ->execute([$d['title'], $total, $id]);
            $this->db->prepare('UPDATE purchase_requests SET category_id = ?, business_justification = ?, needed_by_date = ? WHERE request_id = ?')
                     ->execute([$d['category_id'], $d['justification'], $d['needed_by'], $id]);

            $this->db->prepare('DELETE FROM purchase_items WHERE request_id = ?')->execute([$id]);
            $insertItem = $this->db->prepare('INSERT INTO purchase_items (request_id, item_description, quantity, estimated_unit_price) VALUES (?, ?, ?, ?)');
            foreach ($items as $item) {
                $insertItem->execute([$id, $item['description'], $item['quantity'], $item['unit_price']]);
            }

            $cycle = (int)$request['submission_cycle'] + 1;
            if ($quotation) {
                insert_attachment($this->db, $id, 'quotation', 'Quotation', $quotation, false, $userId, next_revision($this->db, $id, 'quotation'), $cycle);
            }
            $newCycle = (new Workflow($this->db))->restart($request, $total, $userId, 'Purchase request', $note);

            $this->db->commit();
            return $newCycle;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($quotation) {
                @unlink(UPLOAD_DIR . $quotation['stored_name']);
            }
            throw $e;
        }
    }
}
