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

    public function findUser(int $userId): ?array
    {
        return $this->all('SELECT user_id, employee_code, role_id, is_active FROM users WHERE user_id = ?', [$userId])[0] ?? null;
    }

    /** True when another account already uses this email or employee code. */
    public function userValueTaken(string $column, string $value, ?int $exceptId = null): bool
    {
        if (!in_array($column, ['email', 'employee_code'], true)) {
            throw new InvalidArgumentException('Unknown column.');
        }
        $rows = $this->all("SELECT user_id FROM users WHERE $column = ? AND user_id <> ? LIMIT 1", [$value, (int)$exceptId]);
        return (bool)$rows;
    }

    public function roleExists(int $roleId): bool
    {
        return (bool)$this->all('SELECT role_id FROM roles WHERE role_id = ?', [$roleId]);
    }

    public function departmentExists(int $departmentId): bool
    {
        return (bool)$this->all('SELECT department_id FROM departments WHERE department_id = ?', [$departmentId]);
    }

    /** Create (no $userId) or update a user. Password is only used when creating. */
    public function saveUser(?int $userId, array $d): int
    {
        $parts = preg_split('/\s+/', trim($d['full_name'])) ?: [];
        $first = array_shift($parts) ?? '';
        $last  = $parts ? implode(' ', $parts) : '';
        if ($userId === null) {
            $st = $this->db->prepare(
                'INSERT INTO users (employee_code, full_name, first_name, last_name, email, password_hash, role_id, department_id, position, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([$d['employee_code'], $d['full_name'], $first, $last, $d['email'], password_hash($d['password'], PASSWORD_DEFAULT),
                          $d['role_id'], $d['department_id'], $d['position'] ?: null, $d['is_active']]);
            return (int)$this->db->lastInsertId();
        }
        $st = $this->db->prepare(
            'UPDATE users SET employee_code = ?, full_name = ?, first_name = ?, last_name = ?, email = ?, role_id = ?, department_id = ?, position = ?, is_active = ?
             WHERE user_id = ?'
        );
        $st->execute([$d['employee_code'], $d['full_name'], $first, $last, $d['email'], $d['role_id'], $d['department_id'], $d['position'] ?: null, $d['is_active'], $userId]);
        return $userId;
    }

    /** Next employee code in the PQ001, PQ002 ... series (one above the highest existing). */
    public function nextEmployeeCode(): string
    {
        $max = 0;
        foreach ($this->all("SELECT employee_code FROM users WHERE employee_code REGEXP '^PQ[0-9]+$'") as $row) {
            $max = max($max, (int)substr($row['employee_code'], 2));
        }
        return 'PQ' . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
    }

    public function setUserActive(int $userId, bool $active): void
    {
        $this->db->prepare('UPDATE users SET is_active = ? WHERE user_id = ?')->execute([$active ? 1 : 0, $userId]);
    }

    /** The single active Head of Operations, or null. */
    public function headOfOperations(): ?array
    {
        $rows = $this->all('SELECT user_id, full_name FROM users WHERE role_id = ? AND is_active = 1 ORDER BY user_id LIMIT 1', [ROLE_HEAD]);
        return $rows[0] ?? null;
    }

    /** The active Administrator, if any (only one is allowed). */
    public function administrator(): ?array
    {
        $rows = $this->all('SELECT user_id, full_name FROM users WHERE role_id = ? AND is_active = 1 ORDER BY user_id LIMIT 1', [ROLE_ADMIN]);
        return $rows[0] ?? null;
    }

    /**
     * Only one active Head of Operations and one active Administrator may exist.
     * Call before saving a user's role or active flag.
     */
    public function canAssignRole(int $roleId, bool $isActive, ?int $userId = null): bool
    {
        if (!in_array($roleId, [ROLE_HEAD, ROLE_ADMIN], true) || !$isActive) {
            return true;
        }
        $current = $userId !== null ? $this->findUser($userId) : null;
        if ($current && (int)$current['role_id'] === $roleId && (int)$current['is_active'] === 1) {
            return true; // already holds the role: keeping it is not a new assignment
        }
        return ($roleId === ROLE_HEAD ? $this->headOfOperations() : $this->administrator()) === null;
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

    /** Update a purchase category's name, yearly limit and availability. */
    public function saveCategory(int $categoryId, string $name, ?float $annualLimit, bool $active): void
    {
        $this->db->prepare('UPDATE purchase_categories SET category_name = ?, annual_limit = ?, is_active = ? WHERE category_id = ?')
                 ->execute([$name, $annualLimit, $active ? 1 : 0, $categoryId]);
    }

    public function categoryNameTaken(string $name, int $exceptId): bool
    {
        return (bool)$this->all('SELECT 1 FROM purchase_categories WHERE category_name = ? AND category_id <> ? LIMIT 1', [$name, $exceptId]);
    }

    public function categoryExists(int $categoryId): bool
    {
        return (bool)$this->all('SELECT 1 FROM purchase_categories WHERE category_id = ? LIMIT 1', [$categoryId]);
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
