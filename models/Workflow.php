<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/uploads.php'; // ValidationError
require_once __DIR__ . '/RequestModel.php';

/**
 * Common workflow engine helpers shared by medical claims and purchase requests.
 * Routing comes from workflow_steps, so changing a step, role or threshold
 * in the database changes the route without touching this code.
 */
final class Workflow
{
    public function __construct(private PDO $db) {}

    /** Active workflow for a request type (medical claim = 1, purchase = 2). */
    public function activeWorkflowId(int $requestTypeId): int
    {
        $st = $this->db->prepare('SELECT workflow_id FROM workflow_definitions WHERE request_type_id = ? AND is_active = 1 ORDER BY workflow_id LIMIT 1');
        $st->execute([$requestTypeId]);
        $id = $st->fetchColumn();
        if (!$id) {
            throw new RuntimeException('No active workflow configured for this request type.');
        }
        return (int)$id;
    }

    /** All active steps of a workflow in order, with approver role names. */
    public function steps(int $workflowId): array
    {
        $st = $this->db->prepare(
            'SELECT ws.*, r.role_name
             FROM workflow_steps ws JOIN roles r ON r.role_id = ws.approver_role_id
             WHERE ws.workflow_id = ? AND ws.is_active = 1
             ORDER BY ws.step_order'
        );
        $st->execute([$workflowId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Does a step's optional condition (e.g. total_amount > 100000) apply? */
    public static function conditionMet(array $step, float $amount): bool
    {
        if (empty($step['condition_field'])) {
            return true;
        }
        $value = (float)$step['condition_value'];
        return match ($step['condition_operator']) {
            '>'  => $amount > $value,
            '>=' => $amount >= $value,
            '<'  => $amount < $value,
            '<=' => $amount <= $value,
            '='  => abs($amount - $value) < 0.005,
            default => true,
        };
    }

    /** Steps that apply to a request. Finance checks every request, whatever the amount. */
    public function routeFor(int $workflowId, float $amount): array
    {
        return array_values(array_filter($this->steps($workflowId), fn($s) =>
            (int)$s['approver_role_id'] === ROLE_FINANCE || self::conditionMet($s, $amount)));
    }

    /**
     * Progress tracker for a request: Submitted → each applicable step → Decision.
     * Each entry: label, state (done|current|returned|rejected|skipped|upcoming), note.
     */
    public static function progress(array $request, array $approvals, array $route): array
    {
        $cycle = (int)$request['submission_cycle'];
        $steps = [['label' => 'Submitted', 'state' => 'done', 'note' => fmt_date($request['created_at'], 'd M')]];
        $finished = in_array($request['status'], ['Approved', 'Rejected', 'Cancelled'], true);

        foreach ($route as $step) {
            $latest = null;
            foreach ($approvals as $a) {
                if ((int)$a['step_id'] === (int)$step['step_id'] && (int)$a['cycle_no'] === $cycle) {
                    $latest = $a;
                }
            }
            [$state, $note] = match ($latest['status'] ?? null) {
                'Approved' => ['done', fmt_date($latest['acted_at'], 'd M')],
                'Pending'  => ['current', 'In review'],
                'Returned' => ['returned', 'Returned'],
                'Rejected' => ['rejected', 'Rejected'],
                'Skipped'  => ['skipped', 'Not needed'],
                default    => $finished ? ['skipped', $request['status'] === 'Approved' ? 'Not needed' : 'Not reached'] : ['upcoming', 'Waiting'],
            };
            $steps[] = ['label' => $step['step_name'], 'state' => $state, 'note' => $note];
        }

        $steps[] = match ($request['status']) {
            'Approved'  => ['label' => 'Decision', 'state' => 'done', 'note' => 'Approved'],
            'Rejected'  => ['label' => 'Decision', 'state' => 'rejected', 'note' => 'Rejected'],
            'Cancelled' => ['label' => 'Decision', 'state' => 'skipped', 'note' => 'Cancelled'],
            'Returned'  => ['label' => 'Decision', 'state' => 'upcoming', 'note' => 'Awaiting correction'],
            default     => ['label' => 'Decision', 'state' => 'upcoming', 'note' => 'Pending'],
        };
        return $steps;
    }

    /** True when the submitter is the only active person in a role, so nobody could review that step. */
    private function onlySubmitterHolds(int $roleId, int $submittedBy): bool
    {
        $st = $this->db->prepare('SELECT user_id FROM users WHERE role_id = ? AND is_active = 1');
        $st->execute([$roleId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) === [$submittedBy];
    }

    /**
     * First step after $afterOrder that someone other than the submitter can review.
     * Nobody may approve their own request, so a step whose only reviewer is the submitter
     * is recorded as Skipped and the request moves on to the next step.
     */
    private function nextStep(array $route, int $afterOrder, int $requestId, int $cycle, int $submittedBy): ?array
    {
        $skipped = [];
        $next = null;
        foreach ($route as $step) {
            if ((int)$step['step_order'] <= $afterOrder) {
                continue;
            }
            if (!$this->onlySubmitterHolds((int)$step['approver_role_id'], $submittedBy)) {
                $next = $step;
                break;
            }
            $skipped[] = $step;
        }
        if (!$next && $afterOrder === 0) {
            // Every step belongs to the submitter: never let a request through without a review
            throw new ValidationError('Nobody else can review this request at the moment. Please contact the Administrator.');
        }
        $st = $this->db->prepare("INSERT INTO request_approvals (request_id, step_id, cycle_no, status, comment) VALUES (?, ?, ?, 'Skipped', ?)");
        foreach ($skipped as $step) {
            $st->execute([$requestId, $step['step_id'], $cycle, 'Skipped: the submitter is the only ' . $step['role_name'] . ' and cannot review their own request']);
        }
        return $next;
    }

    /**
     * Put a newly inserted request onto its first applicable step:
     * pending approval row, current step, audit entry and approver alerts.
     * Must run inside the caller's transaction.
     */
    public function start(int $requestId, int $workflowId, float $amount, int $submittedBy, string $reference, string $label): void
    {
        $route = $this->routeFor($workflowId, $amount);
        if (!$route) {
            throw new RuntimeException('Workflow has no applicable steps.');
        }
        $first = $this->nextStep($route, 0, $requestId, 1, $submittedBy);

        $this->db->prepare("UPDATE requests SET current_step_id = ?, status = 'In Review' WHERE request_id = ?")
                 ->execute([$first['step_id'], $requestId]);

        $this->db->prepare("INSERT INTO request_approvals (request_id, step_id, cycle_no, status) VALUES (?, ?, 1, 'Pending')")
                 ->execute([$requestId, $first['step_id']]);

        $this->audit($requestId, $submittedBy, 'SUBMITTED', null, 'In Review', $label . ' submitted');

        // Alert every active user with the approver role (the single Head of Operations covers all departments)
        $sql = 'SELECT user_id FROM users WHERE role_id = ? AND is_active = 1 AND user_id <> ?';
        $params = [$first['approver_role_id'], $submittedBy];
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $notify = $this->db->prepare("INSERT INTO notifications (user_id, request_id, notif_type, message) VALUES (?, ?, 'Pending Approval', ?)");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $approverId) {
            $notify->execute([$approverId, $requestId, sprintf('%s %s awaiting %s', $label, $reference, $first['step_name'])]);
        }
    }

    /**
     * Owner withdraws a request. Records are never deleted (approval rows and the
     * audit log are protected by triggers); the request becomes Cancelled instead.
     * Caller must check RequestModel::canCancel first.
     */
    public function cancel(array $request, int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare(
                "UPDATE requests SET status = 'Cancelled', current_step_id = NULL, completed_at = NOW()
                 WHERE request_id = ? AND submitted_by = ? AND status IN ('In Review', 'Returned')"
            );
            $st->execute([$request['request_id'], $userId]);
            if ($st->rowCount() !== 1) {
                throw new RuntimeException('Request can no longer be cancelled.');
            }
            $this->db->prepare("UPDATE request_approvals SET status = 'Skipped' WHERE request_id = ? AND status = 'Pending'")
                     ->execute([$request['request_id']]);
            $this->audit((int)$request['request_id'], $userId, 'CANCELLED', $request['status'], 'Cancelled', 'Withdrawn by submitter');
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * This year's budget of a purchase request's category. Only approved requests use up the budget,
     * in the year they were approved (that is when the money is committed).
     * Returns null when the category has no yearly limit.
     * $lock = true (final approval, inside a transaction) makes other approvals in the same
     * category wait, so two requests cannot both spend the same money.
     */
    public function categoryBudget(array $request, bool $lock = false): ?array
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        $year = (int)date('Y');

        $st = $this->db->prepare('SELECT category_id FROM purchase_requests WHERE request_id = ?');
        $st->execute([$request['request_id']]);
        $categoryId = (int)$st->fetchColumn();

        $st = $this->db->prepare('SELECT category_name, annual_limit FROM purchase_categories WHERE category_id = ?' . $forUpdate);
        $st->execute([$categoryId]);
        $category = $st->fetch(PDO::FETCH_ASSOC);
        if (!$category || $category['annual_limit'] === null) {
            return null;
        }

        $st = $this->db->prepare(
            "SELECT COALESCE(SUM(r.total_amount), 0)
             FROM requests r JOIN purchase_requests pr ON pr.request_id = r.request_id
             WHERE pr.category_id = ? AND r.status = 'Approved' AND YEAR(COALESCE(r.completed_at, r.created_at)) = ?" . $forUpdate
        );
        $st->execute([$categoryId, $year]);
        $limit = (float)$category['annual_limit'];
        $approved = (float)$st->fetchColumn();
        return ['category' => $category['category_name'], 'year' => $year, 'limit' => $limit,
                'approved' => $approved, 'remaining' => max(0.0, round($limit - $approved, 2))];
    }

    /**
     * Medical approval: save the eligible amount, which must fit in what is left of the employee's
     * yearly benefit after their approved claims. Returns a note for the audit log.
     * Must run inside the caller's transaction.
     */
    private function approveEligibleAmount(array $request, float $eligible): string
    {
        // Lock the employee so two of their claims cannot both use the same balance
        $this->db->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE')->execute([$request['submitted_by']]);

        $requests = new RequestModel($this->db);
        $claim = $requests->medicalDetails((int)$request['request_id']);
        if ($eligible > $requests->approvableBenefit((int)$request['submitted_by'], $claim)) {
            throw new ValidationError('The eligible amount is above the remaining yearly benefit.');
        }
        $this->db->prepare('UPDATE medical_claims SET eligible_amount = ? WHERE request_id = ?')
                 ->execute([$eligible, $request['request_id']]);

        $before = $claim['eligible_amount'];
        $changed = $before !== null && round((float)$before, 2) !== round($eligible, 2);
        return ' [Eligible amount ' . money($eligible) . ($changed ? ', was ' . money($before) : '') . ']';
    }

    /**
     * Record a reviewer decision on the pending approval of a request.
     * $decision: 'approve' | 'return' | 'reject'. Caller must have checked
     * RequestModel::pendingApprovalFor and that a comment was given.
     * Approve moves to the next applicable step, or finishes the request.
     * Return sends it back to the submitter; Reject ends it.
     * Returns the request's new status.
     */
    public function decide(array $request, array $approval, int $userId, string $decision, string $comment, ?float $eligible = null): string
    {
        $map = ['approve' => 'Approved', 'return' => 'Returned', 'reject' => 'Rejected'];
        if (!isset($map[$decision])) {
            throw new InvalidArgumentException('Unknown decision.');
        }
        $approvalStatus = $map[$decision];
        $requestId = (int)$request['request_id'];
        $reference = (string)$request['reference_no'];
        $label = ((int)$request['request_type_id'] === TYPE_MEDICAL) ? 'Medical claim' : 'Purchase request';
        $oldStatus = (string)$request['status'];

        $this->db->beginTransaction();
        try {
            // Lock the pending row so two reviewers cannot decide the same step twice
            $lock = $this->db->prepare("SELECT status FROM request_approvals WHERE approval_id = ? FOR UPDATE");
            $lock->execute([$approval['approval_id']]);
            if ($lock->fetchColumn() !== 'Pending') {
                throw new RuntimeException('This step has already been decided.');
            }

            $this->db->prepare("UPDATE request_approvals SET status = ?, acted_by = ?, acted_at = NOW(), comment = ? WHERE approval_id = ?")
                     ->execute([$approvalStatus, $userId, $comment, $approval['approval_id']]);

            $notifySubmitter = null;   // [type, message]
            $newStatus = 'In Review';
            $auditNote = '';

            if ($decision === 'approve') {
                if ((int)$request['request_type_id'] === TYPE_MEDICAL && $eligible !== null) {
                    $auditNote = $this->approveEligibleAmount($request, $eligible);
                }
                // Next applicable step after the one just approved
                $orderSt = $this->db->prepare('SELECT step_order FROM workflow_steps WHERE step_id = ?');
                $orderSt->execute([$approval['step_id']]);
                $currentOrder = (int)$orderSt->fetchColumn();
                $next = $this->nextStep($this->routeFor((int)$request['workflow_id'], (float)$request['total_amount']),
                                        $currentOrder, $requestId, (int)$request['submission_cycle'], (int)$request['submitted_by']);
                if ($next) {
                    $this->db->prepare("UPDATE requests SET current_step_id = ? WHERE request_id = ?")
                             ->execute([$next['step_id'], $requestId]);
                    $this->db->prepare("INSERT INTO request_approvals (request_id, step_id, cycle_no, status) VALUES (?, ?, ?, 'Pending')")
                             ->execute([$requestId, $next['step_id'], $request['submission_cycle']]);
                    $find = $this->db->prepare('SELECT user_id FROM users WHERE role_id = ? AND is_active = 1 AND user_id <> ?');
                    $find->execute([$next['approver_role_id'], $request['submitted_by']]);
                    $notify = $this->db->prepare("INSERT INTO notifications (user_id, request_id, notif_type, message) VALUES (?, ?, 'Pending Approval', ?)");
                    foreach ($find->fetchAll(PDO::FETCH_COLUMN) as $approverId) {
                        $notify->execute([$approverId, $requestId, sprintf('%s %s awaiting %s', $label, $reference, $next['step_name'])]);
                    }
                } else {
                    // Final approval of a purchase: it must fit in what is left of the yearly budget
                    if ((int)$request['request_type_id'] === TYPE_PURCHASE) {
                        $budget = $this->categoryBudget($request, true);
                        if ($budget && (float)$request['total_amount'] > $budget['remaining']) {
                            throw new ValidationError('Not enough budget left for this purchase request.');
                        }
                    }
                    $newStatus = 'Approved';
                    $this->db->prepare("UPDATE requests SET status = 'Approved', current_step_id = NULL, completed_at = NOW() WHERE request_id = ?")
                             ->execute([$requestId]);
                    $notifySubmitter = ['Approved', sprintf('%s %s was approved', $label, $reference)];
                }
            } elseif ($decision === 'return') {
                $newStatus = 'Returned';
                $this->db->prepare("UPDATE requests SET status = 'Returned', current_step_id = NULL WHERE request_id = ?")
                         ->execute([$requestId]);
                $notifySubmitter = ['Correction Requested', sprintf('%s %s was returned for correction: %s', $label, $reference, $comment)];
            } else {
                $newStatus = 'Rejected';
                $this->db->prepare("UPDATE requests SET status = 'Rejected', current_step_id = NULL, completed_at = NOW() WHERE request_id = ?")
                         ->execute([$requestId]);
                $this->db->prepare("UPDATE request_approvals SET status = 'Skipped' WHERE request_id = ? AND status = 'Pending'")
                         ->execute([$requestId]);
                $notifySubmitter = ['Rejected', sprintf('%s %s was rejected: %s', $label, $reference, $comment)];
            }

            if ($notifySubmitter) {
                $this->db->prepare("INSERT INTO notifications (user_id, request_id, notif_type, message) VALUES (?, ?, ?, ?)")
                         ->execute([$request['submitted_by'], $requestId, $notifySubmitter[0], $notifySubmitter[1]]);
            }

            $this->audit($requestId, $userId, strtoupper($approvalStatus), $oldStatus, $newStatus, $comment . $auditNote);
            $this->db->commit();
            return $newStatus;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Send a Returned request back through its route as a new submission cycle:
     * first applicable step becomes pending again and its approvers are alerted.
     * Must run inside the caller's transaction, after the request's amount and details are updated.
     */
    public function restart(array $request, float $amount, int $userId, string $label, string $note): int
    {
        $requestId = (int)$request['request_id'];
        $reference = (string)$request['reference_no'];
        $cycle = (int)$request['submission_cycle'] + 1;

        $route = $this->routeFor((int)$request['workflow_id'], $amount);
        if (!$route) {
            throw new RuntimeException('Workflow has no applicable steps.');
        }
        $first = $this->nextStep($route, 0, $requestId, $cycle, $userId);

        $this->db->prepare("UPDATE requests SET status = 'In Review', current_step_id = ?, submission_cycle = ?, completed_at = NULL WHERE request_id = ?")
                 ->execute([$first['step_id'], $cycle, $requestId]);
        $this->db->prepare("INSERT INTO request_approvals (request_id, step_id, cycle_no, status) VALUES (?, ?, ?, 'Pending')")
                 ->execute([$requestId, $first['step_id'], $cycle]);

        $details = sprintf('Resubmitted (cycle %d): %s', $cycle, $note);
        try {
            $this->audit($requestId, $userId, 'RESUBMITTED', 'Returned', 'In Review', $details);
        } catch (PDOException $e) {
            // Older audit_log definitions may not list RESUBMITTED: fall back to SUBMITTED with the same details
            $this->audit($requestId, $userId, 'SUBMITTED', 'Returned', 'In Review', $details);
        }

        $find = $this->db->prepare('SELECT user_id FROM users WHERE role_id = ? AND is_active = 1 AND user_id <> ?');
        $find->execute([$first['approver_role_id'], $userId]);
        $notify = $this->db->prepare("INSERT INTO notifications (user_id, request_id, notif_type, message) VALUES (?, ?, 'Pending Approval', ?)");
        foreach ($find->fetchAll(PDO::FETCH_COLUMN) as $approverId) {
            $notify->execute([$approverId, $requestId, sprintf('%s %s resubmitted (cycle %d), awaiting %s', $label, $reference, $cycle, $first['step_name'])]);
        }
        return $cycle;
    }

    public function audit(?int $requestId, ?int $userId, string $action, ?string $old, ?string $new, ?string $details): void
    {
        $this->db->prepare(
            'INSERT INTO audit_log (request_id, user_id, action, old_status, new_status, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$requestId, $userId, $action, $old, $new, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    }
}
