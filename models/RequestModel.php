<?php
declare(strict_types=1);

/**
 * Read-only queries for requests, approvals, attachments, notifications and audit
 * history. Used by dashboards, lists, queues and the request detail page.
 */
final class RequestModel
{
    public function __construct(private PDO $db) {}

    private function all(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function one(string $sql, array $params = []): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private const BASE_SELECT =
        'SELECT r.*, rt.type_name, u.full_name AS submitter_name, u.employee_code, u.department_id AS submitter_department_id,
                d.department_name, ws.step_name AS current_step_name, ro.role_name AS current_approver_role
         FROM requests r
         JOIN request_types rt ON rt.request_type_id = r.request_type_id
         JOIN users u ON u.user_id = r.submitted_by
         JOIN departments d ON d.department_id = u.department_id
         LEFT JOIN workflow_steps ws ON ws.step_id = r.current_step_id
         LEFT JOIN roles ro ON ro.role_id = ws.approver_role_id';

    /* ---------- single request ---------- */

    public function find(int $requestId): ?array
    {
        return $this->one(self::BASE_SELECT . ' WHERE r.request_id = ?', [$requestId]);
    }

    public function medicalDetails(int $requestId): ?array
    {
        return $this->one('SELECT * FROM medical_claims WHERE request_id = ?', [$requestId]);
    }

    public function purchaseDetails(int $requestId): ?array
    {
        return $this->one(
            'SELECT pr.*, pc.category_name, pc.quotation_required_above
             FROM purchase_requests pr JOIN purchase_categories pc ON pc.category_id = pr.category_id
             WHERE pr.request_id = ?',
            [$requestId]
        );
    }

    public function items(int $requestId): array
    {
        return $this->all('SELECT * FROM purchase_items WHERE request_id = ? ORDER BY item_id', [$requestId]);
    }

    public function attachments(int $requestId): array
    {
        return $this->all(
            'SELECT a.*, u.full_name AS uploaded_by_name
             FROM attachments a JOIN users u ON u.user_id = a.uploaded_by
             WHERE a.request_id = ? ORDER BY a.document_group, a.revision_no DESC',
            [$requestId]
        );
    }

    public function approvals(int $requestId): array
    {
        return $this->all(
            'SELECT ra.*, ws.step_name, ws.step_order, ws.approver_role_id, ro.role_name, u.full_name AS acted_by_name
             FROM request_approvals ra
             JOIN workflow_steps ws ON ws.step_id = ra.step_id
             JOIN roles ro ON ro.role_id = ws.approver_role_id
             LEFT JOIN users u ON u.user_id = ra.acted_by
             WHERE ra.request_id = ?
             ORDER BY ra.cycle_no, ws.step_order, ra.approval_id',
            [$requestId]
        );
    }

    public function timeline(int $requestId): array
    {
        return $this->all(
            'SELECT al.*, u.full_name, ro.role_name
             FROM audit_log al
             LEFT JOIN users u ON u.user_id = al.user_id
             LEFT JOIN roles ro ON ro.role_id = u.role_id
             WHERE al.request_id = ? ORDER BY al.created_at, al.audit_id',
            [$requestId]
        );
    }

    /* ---------- access rules ---------- */

    /** Who may open a request: owner, admin, or a reviewer role used by its workflow. */
    public function canView(array $user, array $request): bool
    {
        if ((int)$request['submitted_by'] === $user['user_id'] || $user['role_id'] === ROLE_ADMIN) {
            return true;
        }
        $roles = array_map('intval', array_column(
            $this->all('SELECT approver_role_id FROM workflow_steps WHERE workflow_id = ?', [$request['workflow_id']]),
            'approver_role_id'
        ));
        if (!in_array($user['role_id'], $roles, true)) {
            return false;
        }
        // There is a single Head of Operations, who reviews requests from every department
        return true;
    }

    /** Sensitive (medical) files: owner, HR and Finance only. Others: any viewer. */
    public static function canOpenAttachment(array $user, array $request, array $attachment): bool
    {
        if ((int)$request['submitted_by'] === $user['user_id']) {
            return true;
        }
        if ((int)$attachment['is_sensitive'] === 1) {
            return in_array($user['role_id'], [ROLE_HR, ROLE_FINANCE], true);
        }
        return $user['role_id'] !== ROLE_EMPLOYEE;
    }

    /** Pending approval this user may act on, if any. Submitters never review their own requests. */
    public function pendingApprovalFor(array $user, array $request): ?array
    {
        if ((int)$request['submitted_by'] === $user['user_id'] || $request['status'] !== 'In Review') {
            return null;
        }
        $row = $this->one(
            "SELECT ra.*, ws.step_name, ws.approver_role_id
             FROM request_approvals ra JOIN workflow_steps ws ON ws.step_id = ra.step_id
             WHERE ra.request_id = ? AND ra.status = 'Pending' AND ra.step_id = ?
             ORDER BY ra.approval_id DESC LIMIT 1",
            [$request['request_id'], $request['current_step_id']]
        );
        if (!$row || (int)$row['approver_role_id'] !== $user['role_id']) {
            return null;
        }
        return $row;
    }

    /** Owner may cancel until the final decision: while In Review, or Returned for correction. */
    public function canCancel(array $user, array $request): bool
    {
        return (int)$request['submitted_by'] === $user['user_id'] && in_array($request['status'], ['In Review', 'Returned'], true);
    }

    /* ---------- lists ---------- */

    public function listForUser(int $userId, ?int $typeId = null, int $limit = 500): array
    {
        $sql = self::BASE_SELECT . ' WHERE r.submitted_by = ?';
        $params = [$userId];
        if ($typeId) {
            $sql .= ' AND r.request_type_id = ?';
            $params[] = $typeId;
        }
        return $this->all($sql . ' ORDER BY r.created_at DESC, r.request_id DESC LIMIT ' . $limit, $params);
    }

    public function medicalListForUser(int $userId): array
    {
        return $this->all(
            "SELECT r.request_id, r.reference_no, r.title, r.total_amount, r.status, r.created_at, r.submission_cycle,
                    mc.claim_subtype, mc.treatment_date, mc.eligible_amount, ws.step_name AS current_step_name
             FROM requests r
             JOIN medical_claims mc ON mc.request_id = r.request_id
             LEFT JOIN workflow_steps ws ON ws.step_id = r.current_step_id
             WHERE r.submitted_by = ? AND r.request_type_id = ?
             ORDER BY r.created_at DESC, r.request_id DESC",
            [$userId, TYPE_MEDICAL]
        );
    }

    public function purchaseListForUser(int $userId): array
    {
        return $this->all(
            "SELECT r.request_id, r.reference_no, r.title, r.total_amount, r.status, r.created_at,
                    pr.needed_by_date, pc.category_name, ws.step_name AS current_step_name,
                    (SELECT COALESCE(SUM(quantity),0) FROM purchase_items pi WHERE pi.request_id = r.request_id) AS total_qty,
                    (SELECT COUNT(*) FROM purchase_items pi WHERE pi.request_id = r.request_id) AS item_count
             FROM requests r
             JOIN purchase_requests pr ON pr.request_id = r.request_id
             JOIN purchase_categories pc ON pc.category_id = pr.category_id
             LEFT JOIN workflow_steps ws ON ws.step_id = r.current_step_id
             WHERE r.submitted_by = ? AND r.request_type_id = ?
             ORDER BY r.created_at DESC, r.request_id DESC",
            [$userId, TYPE_PURCHASE]
        );
    }

    /** Every request (admin view). */
    public function allRequests(): array
    {
        return $this->all(self::BASE_SELECT . ' ORDER BY r.created_at DESC, r.request_id DESC');
    }

    /** Pending items waiting for this reviewer's role (from the v_pending_queue view). */
    public function queueFor(array $user): array
    {
        $sql = 'SELECT q.*, r.created_at, r.submission_cycle, r.request_type_id,
                       DATEDIFF(CURDATE(), DATE(q.updated_at)) AS waiting_days
                FROM v_pending_queue q JOIN requests r ON r.request_id = q.request_id
                WHERE q.approver_role_id = ? AND r.submitted_by <> ?';
        $params = [$user['role_id'], $user['user_id']];
        return $this->all($sql . ' ORDER BY q.updated_at ASC', $params);
    }

    /** Decisions this reviewer has recorded. */
    public function decisionsBy(int $userId, int $limit = 200): array
    {
        return $this->all(
            "SELECT ra.*, ws.step_name, r.reference_no, r.title, r.total_amount, r.status AS request_status,
                    r.request_type_id, u.full_name AS submitter_name
             FROM request_approvals ra
             JOIN workflow_steps ws ON ws.step_id = ra.step_id
             JOIN requests r ON r.request_id = ra.request_id
             JOIN users u ON u.user_id = r.submitted_by
             WHERE ra.acted_by = ? AND ra.status <> 'Pending'
             ORDER BY ra.acted_at DESC LIMIT " . $limit,
            [$userId]
        );
    }

    /* ---------- dashboards ---------- */

    public function statusCounts(?int $userId = null): array
    {
        $sql = 'SELECT status, COUNT(*) AS n FROM requests';
        $params = [];
        if ($userId) {
            $sql .= ' WHERE submitted_by = ?';
            $params[] = $userId;
        }
        $counts = ['In Review' => 0, 'Returned' => 0, 'Approved' => 0, 'Rejected' => 0, 'Cancelled' => 0];
        foreach ($this->all($sql . ' GROUP BY status', $params) as $row) {
            $counts[$row['status']] = (int)$row['n'];
        }
        return $counts;
    }

    /** Monthly totals (LKR) for the year, split by request type. */
    public function monthlyTotals(int $year, ?int $userId = null): array
    {
        $sql = "SELECT MONTH(created_at) AS m, request_type_id, SUM(total_amount) AS total
                FROM requests WHERE YEAR(created_at) = ? AND status <> 'Cancelled'";
        $params = [$year];
        if ($userId) {
            $sql .= ' AND submitted_by = ?';
            $params[] = $userId;
        }
        $out = [TYPE_MEDICAL => array_fill(0, 12, 0), TYPE_PURCHASE => array_fill(0, 12, 0)];
        foreach ($this->all($sql . ' GROUP BY m, request_type_id', $params) as $row) {
            $out[(int)$row['request_type_id']][(int)$row['m'] - 1] = (float)$row['total'];
        }
        return $out;
    }

    public function activeBenefitRule(): ?array
    {
        return $this->one('SELECT * FROM medical_benefit_rules WHERE is_active = 1 AND effective_from <= CURDATE() ORDER BY effective_from DESC LIMIT 1');
    }

    /** Other live claims by the same employee with the same treatment date and amount (possible duplicates). */
    public function similarClaims(int $requestId, int $userId, string $treatmentDate, mixed $amount): array
    {
        return array_column($this->all(
            "SELECT r.reference_no FROM requests r JOIN medical_claims mc ON mc.request_id = r.request_id
             WHERE r.submitted_by = ? AND r.request_id <> ? AND mc.treatment_date = ? AND mc.claim_amount = ?
               AND r.status IN ('In Review', 'Returned', 'Approved') ORDER BY r.request_id",
            [$userId, $requestId, $treatmentDate, $amount]
        ), 'reference_no');
    }

    /** Medical benefit use this year: approved (eligible amount) and still pending. Optionally for one sub type. */
    public function benefitUsage(int $userId, int $year, ?string $subtype = null): array
    {
        $row = $this->one(
            "SELECT
                COALESCE(SUM(CASE WHEN r.status = 'Approved' THEN COALESCE(mc.eligible_amount, mc.claim_amount) END), 0) AS approved,
                COALESCE(SUM(CASE WHEN r.status IN ('In Review','Returned') THEN mc.claim_amount END), 0) AS pending
             FROM requests r JOIN medical_claims mc ON mc.request_id = r.request_id
             WHERE r.submitted_by = ? AND YEAR(mc.treatment_date) = ? AND (? IS NULL OR mc.claim_subtype = ?)",
            [$userId, $year, $subtype, $subtype]
        );
        return ['approved' => (float)$row['approved'], 'pending' => (float)$row['pending']];
    }

    /** Most that can still be approved for this claim: the yearly limit less the employee's approved claims of that type. */
    public function approvableBenefit(int $userId, array $claim): float
    {
        $use = $this->benefitUsage($userId, (int)substr((string)$claim['treatment_date'], 0, 4), $claim['claim_subtype']);
        return max(0.0, round(subtype_annual_limit($this->activeBenefitRule(), $claim['claim_subtype']) - $use['approved'], 2));
    }

    /** Per sub type: yearly limit, approved, pending and remaining benefit. */
    public function benefitSummary(int $userId, int $year, ?array $rule): array
    {
        $out = [];
        foreach (array_keys(MEDICAL_SUBTYPES) as $subtype) {
            $use = $this->benefitUsage($userId, $year, $subtype);
            $limit = subtype_annual_limit($rule, $subtype);
            $out[$subtype] = [
                'limit'     => $limit,
                'approved'  => $use['approved'],
                'pending'   => $use['pending'],
                'remaining' => max(0, $limit - $use['approved'] - $use['pending']),
            ];
        }
        return $out;
    }

    /* ---------- notifications ---------- */

    public function notifications(int $userId, int $limit = 100): array
    {
        return $this->all(
            'SELECT n.*, r.reference_no FROM notifications n
             LEFT JOIN requests r ON r.request_id = n.request_id
             WHERE n.user_id = ? ORDER BY n.created_at DESC, n.notification_id DESC LIMIT ' . $limit,
            [$userId]
        );
    }

    public function unreadCount(int $userId): int
    {
        return (int)$this->one('SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND is_read = 0', [$userId])['n'];
    }

    /** Mark one of the user's notifications (or all of them when $notificationId is null) as read. Returns rows changed. */
    public function markNotificationsRead(int $userId, ?int $notificationId = null): int
    {
        $sql = 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0';
        $params = [$userId];
        if ($notificationId !== null) {
            $sql .= ' AND notification_id = ?';
            $params[] = $notificationId;
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    /** Opening a request clears the user's unread alerts about it. */
    public function markRequestNotificationsRead(int $userId, int $requestId): void
    {
        $this->db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND request_id = ? AND is_read = 0')
                 ->execute([$userId, $requestId]);
    }

    /* ---------- audit ---------- */

    /** Admin sees everything; others see their own requests and requests they acted on. */
    public function auditFor(array $user, int $limit = 500): array
    {
        $sql = 'SELECT al.*, u.full_name, ro.role_name, r.reference_no, r.request_type_id
                FROM audit_log al
                LEFT JOIN users u ON u.user_id = al.user_id
                LEFT JOIN roles ro ON ro.role_id = u.role_id
                LEFT JOIN requests r ON r.request_id = al.request_id';
        $params = [];
        if ($user['role_id'] !== ROLE_ADMIN) {
            $sql .= ' WHERE r.submitted_by = ? OR al.user_id = ?
                      OR al.request_id IN (SELECT request_id FROM request_approvals WHERE acted_by = ?)';
            $params = [$user['user_id'], $user['user_id'], $user['user_id']];
        }
        return $this->all($sql . ' ORDER BY al.created_at DESC, al.audit_id DESC LIMIT ' . $limit, $params);
    }
}
