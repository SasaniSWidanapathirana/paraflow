<?php
declare(strict_types=1);

/** Read-only queries for the Administrator screens (users, roles, workflows, rules). */
final class AdminModel
{
    public function __construct(private PDO $db) {}

    private function all(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function users(): array
    {
        return $this->all(
            'SELECT u.user_id, u.employee_code, u.full_name, u.email, u.position, u.is_active, u.created_at,
                    u.role_id, r.role_name, u.department_id, d.department_name, u.photo
             FROM users u JOIN roles r ON r.role_id = u.role_id JOIN departments d ON d.department_id = u.department_id
             ORDER BY u.user_id'
        );
    }

    public function roles(): array
    {
        return $this->all(
            'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.role_id) AS user_count
             FROM roles r ORDER BY r.role_id'
        );
    }

    public function departments(): array
    {
        return $this->all(
            'SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.department_id) AS user_count
             FROM departments d ORDER BY d.department_name'
        );
    }

    public function workflows(): array
    {
        $flows = $this->all(
            'SELECT wd.*, rt.type_name, rt.type_code FROM workflow_definitions wd
             JOIN request_types rt ON rt.request_type_id = wd.request_type_id ORDER BY wd.workflow_id'
        );
        $steps = $this->all(
            'SELECT ws.*, r.role_name,
                    (SELECT COUNT(*) FROM request_approvals ra WHERE ra.step_id = ws.step_id AND ra.status = "Pending") AS pending_count
             FROM workflow_steps ws JOIN roles r ON r.role_id = ws.approver_role_id ORDER BY ws.workflow_id, ws.step_order'
        );
        foreach ($flows as &$flow) {
            $flow['steps'] = array_values(array_filter($steps, fn($s) => (int)$s['workflow_id'] === (int)$flow['workflow_id']));
        }
        return $flows;
    }

    public function categories(): array
    {
        return $this->all(
            'SELECT pc.*, (SELECT COUNT(*) FROM purchase_requests pr WHERE pr.category_id = pc.category_id) AS request_count
             FROM purchase_categories pc ORDER BY pc.category_id'
        );
    }

    public function benefitRules(): array
    {
        return $this->all('SELECT * FROM medical_benefit_rules ORDER BY effective_from DESC');
    }

    public function requestTypes(): array
    {
        return $this->all('SELECT * FROM request_types ORDER BY request_type_id');
    }

    public function counts(): array
    {
        $one = fn(string $sql) => (int)$this->db->query($sql)->fetchColumn();
        return [
            'users'        => $one('SELECT COUNT(*) FROM users'),
            'active_users' => $one('SELECT COUNT(*) FROM users WHERE is_active = 1'),
            'requests'     => $one('SELECT COUNT(*) FROM requests'),
            'pending'      => $one("SELECT COUNT(*) FROM request_approvals WHERE status = 'Pending'"),
            'audit'        => $one('SELECT COUNT(*) FROM audit_log'),
            'workflows'    => $one('SELECT COUNT(*) FROM workflow_definitions WHERE is_active = 1'),
        ];
    }
}
