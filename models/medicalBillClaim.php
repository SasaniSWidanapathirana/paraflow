<?php
declare(strict_types=1);

require_once __DIR__ . '/Workflow.php';
require_once __DIR__ . '/RequestModel.php';
require_once __DIR__ . '/../includes/uploads.php';

/**
 * Medical bill claims: a `requests` row (type 1) plus a `medical_claims` row,
 * a sensitive receipt attachment, and routing to the first workflow step (HR).
 */
final class MedicalBillClaim
{
    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** Check the form against the configured benefit rule. Throws ValidationError. */
    public function validate(array $d, ?array $rule, bool $enforceAge = true): void
    {
        if (!array_key_exists($d['claim_subtype'] ?? '', MEDICAL_SUBTYPES)) {
            throw new ValidationError('Select the claim type: OPD or Hospital charges.');
        }
        if ($d['title'] === '' || mb_strlen($d['title']) > 200) {
            throw new ValidationError('Enter a claim title (up to 200 characters).');
        }
        if ($d['description'] === '' || mb_strlen($d['description']) > 500) {
            throw new ValidationError('Enter a brief description (up to 500 characters).');
        }
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/', $d['amount']) || (float)$d['amount'] <= 0) {
            throw new ValidationError('Enter a valid claim amount in LKR.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $d['treatment_date']);
        if (!$date || $date->format('Y-m-d') !== $d['treatment_date']) {
            throw new ValidationError('Enter a valid treatment date.');
        }
        $today = new DateTimeImmutable('today');
        if ($date > $today) {
            throw new ValidationError('Treatment date cannot be in the future.');
        }
        if ($enforceAge && $rule && $date < $today->modify('-' . (int)$rule['max_claim_age_days'] . ' days')) {
            throw new ValidationError('Claims must be submitted within ' . (int)$rule['max_claim_age_days'] . ' days of treatment.');
        }
    }

    /**
     * The claim may not exceed what is left of the yearly benefit for its type.
     * $ownAmount: this claim's amount already counted as pending (when correcting a Returned claim).
     * Throws ValidationError.
     */
    public function checkBenefit(int $userId, array $d, ?array $rule, float $ownAmount = 0.0): void
    {
        $year = (int)date('Y', strtotime($d['treatment_date']));
        $subtype = $d['claim_subtype'];
        $use = (new RequestModel($this->db))->benefitUsage($userId, $year, $subtype);
        $remaining = max(0.0, subtype_annual_limit($rule, $subtype) - $use['approved'] - $use['pending'] + $ownAmount);
        $label = medical_subtype_label($subtype);
        if ((float)$d['amount'] > $remaining + 0.004) {
            throw new ValidationError($remaining <= 0
                ? sprintf('You have no %s benefit left for %d, so this claim cannot be submitted.', $label, $year)
                : sprintf('The claim amount is above your remaining %s benefit for %d (LKR %s). Enter %s or less.', $label, $year, number_format($remaining, 2), number_format($remaining, 2)));
        }
    }

    /** Create the claim and route it. Returns id and reference number. */
    public function create(int $userId, array $d, array $receipt, ?array $rule): array
    {
        $workflow = new Workflow($this->db);
        $workflowId = $workflow->activeWorkflowId(TYPE_MEDICAL);

        store_upload($receipt);
        $this->db->beginTransaction();
        try {
            // Lock the employee's row so two claims sent together cannot both use the same balance
            $this->db->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE')->execute([$userId]);
            $this->checkBenefit($userId, $d, $rule);
            $this->db->prepare(
                "INSERT INTO requests (reference_no, request_type_id, workflow_id, submitted_by, title, total_amount, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'In Review')"
            )->execute(['MC-TMP-' . bin2hex(random_bytes(8)), TYPE_MEDICAL, $workflowId, $userId, $d['title'], $d['amount']]);
            $id = (int)$this->db->lastInsertId();
            $reference = sprintf('MC-%s-%04d', date('Y'), $id);
            $this->db->prepare('UPDATE requests SET reference_no = ? WHERE request_id = ?')->execute([$reference, $id]);

            $this->db->prepare('INSERT INTO medical_claims (request_id, claim_subtype, treatment_date, claim_amount, description) VALUES (?, ?, ?, ?, ?)')
                     ->execute([$id, $d['claim_subtype'], $d['treatment_date'], $d['amount'], $d['description']]);

            insert_attachment($this->db, $id, 'receipt', 'Medical Receipt', $receipt, true, $userId);

            $workflow->start($id, $workflowId, (float)$d['amount'], $userId, $reference, 'Medical claim');

            $this->db->commit();
            return ['request_id' => $id, 'reference_no' => $reference];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            @unlink(UPLOAD_DIR . $receipt['stored_name']);
            throw $e;
        }
    }

    /** Employee corrects a Returned claim and sends it back through approval (new cycle). */
    public function resubmit(int $userId, array $request, array $d, ?array $receipt, string $note, ?array $rule, float $ownAmount): int
    {
        $id = (int)$request['request_id'];
        if ($receipt) {
            store_upload($receipt);
        }
        $this->db->beginTransaction();
        try {
            // Lock the employee's row so two claims sent together cannot both use the same balance
            $this->db->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE')->execute([$userId]);
            $lock = $this->db->prepare('SELECT status FROM requests WHERE request_id = ? AND submitted_by = ? FOR UPDATE');
            $lock->execute([$id, $userId]);
            if ($lock->fetchColumn() !== 'Returned') {
                throw new ValidationError('This claim is no longer waiting for your correction.');
            }
            $this->checkBenefit($userId, $d, $rule, $ownAmount);
            $this->db->prepare('UPDATE requests SET title = ?, total_amount = ? WHERE request_id = ?')
                     ->execute([$d['title'], $d['amount'], $id]);
            $this->db->prepare('UPDATE medical_claims SET claim_subtype = ?, treatment_date = ?, claim_amount = ?, description = ?, eligible_amount = NULL WHERE request_id = ?')
                     ->execute([$d['claim_subtype'], $d['treatment_date'], $d['amount'], $d['description'], $id]);

            $cycle = (int)$request['submission_cycle'] + 1;
            if ($receipt) {
                insert_attachment($this->db, $id, 'receipt', 'Medical Receipt', $receipt, true, $userId, next_revision($this->db, $id, 'receipt'), $cycle);
            }
            $newCycle = (new Workflow($this->db))->restart($request, (float)$d['amount'], $userId, 'Medical claim', $note);

            $this->db->commit();
            return $newCycle;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($receipt) {
                @unlink(UPLOAD_DIR . $receipt['stored_name']);
            }
            throw $e;
        }
    }
}
