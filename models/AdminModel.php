<?php
declare(strict_types=1);

/** Queries and saves for the Administrator and Head of Operations screens (users, roles, workflows, rules). */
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
        return $this->all('SELECT user_id, employee_code, full_name, email, role_id, department_id, position, is_active FROM users WHERE user_id = ?', [$userId])[0] ?? null;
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

    public function setPassword(int $userId, string $plain): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')->execute([password_hash($plain, PASSWORD_DEFAULT), $userId]);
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

    /**
     * Why this user cannot stop being an HR or Finance Officer (deactivated or given another role),
     * or null when it is safe. Requests must never wait at a step that nobody can review.
     */
    public function reviewerStillNeeded(int $userId, int $roleId): ?string
    {
        if (!in_array($roleId, [ROLE_HR, ROLE_FINANCE], true)) {
            return null;
        }
        $role = ROLE_NAMES[$roleId];
        $others = $this->all('SELECT user_id, full_name FROM users WHERE role_id = ? AND is_active = 1 AND user_id <> ?', [$roleId, $userId]);
        if (!$others) {
            return "This is the only active $role. Add another $role first, or requests would have nobody to review them.";
        }
        if (count($others) === 1) {
            // The one who is left cannot review their own request
            $waiting = $this->all(
                "SELECT r.reference_no FROM requests r JOIN workflow_steps ws ON ws.step_id = r.current_step_id
                 WHERE r.status = 'In Review' AND ws.approver_role_id = ? AND r.submitted_by = ? LIMIT 1",
                [$roleId, $others[0]['user_id']]
            );
            if ($waiting) {
                return "{$waiting[0]['reference_no']} was submitted by {$others[0]['full_name']} and is waiting for another $role. Decide that request first.";
            }
        }
        return null;
    }

    /**
     * Reference of this user's own request that would get stuck if they became the only active
     * person in $roleId (nobody may review their own request), or null when it is safe.
     */
    public function ownRequestStuckInRole(int $userId, int $roleId): ?string
    {
        if ($this->all('SELECT 1 FROM users WHERE role_id = ? AND is_active = 1 AND user_id <> ? LIMIT 1', [$roleId, $userId])) {
            return null; // someone else can review it
        }
        return $this->all(
            "SELECT r.reference_no FROM requests r JOIN workflow_steps ws ON ws.step_id = r.current_step_id
             WHERE r.status = 'In Review' AND ws.approver_role_id = ? AND r.submitted_by = ? LIMIT 1",
            [$roleId, $userId]
        )[0]['reference_no'] ?? null;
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
             JOIN request_types rt ON rt.request_type_id = wd.request_type_id
             WHERE wd.is_active = 1 ORDER BY wd.workflow_id'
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

    /**
     * The yearly budget is fixed: once it is set and the category has a request (submitted or
     * approved) this year, it cannot be changed until the next year. (1 = locked, 0 = can be changed)
     */
    private const BUDGET_LOCKED =
        '(pc.annual_limit IS NOT NULL AND EXISTS (
             SELECT 1 FROM purchase_requests p JOIN requests r ON r.request_id = p.request_id
             WHERE p.category_id = pc.category_id
               AND (YEAR(r.created_at) = YEAR(CURDATE())
                    OR (r.status = \'Approved\' AND YEAR(COALESCE(r.completed_at, r.created_at)) = YEAR(CURDATE()))))) AS budget_locked';

    public function categories(): array
    {
        return $this->all(
            'SELECT pc.*, ' . self::BUDGET_LOCKED . ', (SELECT COUNT(*) FROM purchase_requests pr WHERE pr.category_id = pc.category_id) AS request_count
             FROM purchase_categories pc ORDER BY pc.category_id'
        );
    }

    /** Update a purchase category's name, yearly limit and availability. */
    public function saveCategory(int $categoryId, string $name, ?float $annualLimit, bool $active, ?float $quotationAbove = null): void
    {
        $this->db->prepare('UPDATE purchase_categories SET category_name = ?, annual_limit = ?, quotation_required_above = ?, is_active = ? WHERE category_id = ?')
                 ->execute([$name, $annualLimit, $quotationAbove, $active ? 1 : 0, $categoryId]);
    }

    /** Add a purchase category. Returns its id. */
    public function addCategory(string $name, ?float $annualLimit, bool $active, ?float $quotationAbove = null): int
    {
        $this->db->prepare('INSERT INTO purchase_categories (category_name, annual_limit, quotation_required_above, is_active) VALUES (?, ?, ?, ?)')
                 ->execute([$name, $annualLimit, $quotationAbove, $active ? 1 : 0]);
        return (int)$this->db->lastInsertId();
    }

    public function findCategory(int $categoryId): ?array
    {
        return $this->all('SELECT pc.*, ' . self::BUDGET_LOCKED . ' FROM purchase_categories pc WHERE pc.category_id = ?', [$categoryId])[0] ?? null;
    }

    public function categoryNameTaken(string $name, int $exceptId): bool
    {
        return (bool)$this->all('SELECT 1 FROM purchase_categories WHERE category_name = ? AND category_id <> ? LIMIT 1', [$name, $exceptId]);
    }

    public function categoryExists(int $categoryId): bool
    {
        return (bool)$this->all('SELECT 1 FROM purchase_categories WHERE category_id = ? LIMIT 1', [$categoryId]);
    }

    /** Benefit rules, newest first. limits_locked = 1 when the rule is in use and has claims this year. */
    public function benefitRules(): array
    {
        return $this->all(
            'SELECT br.*, (br.effective_from <= CURDATE() AND EXISTS (
                 SELECT 1 FROM medical_claims mc JOIN requests r ON r.request_id = mc.request_id
                 WHERE YEAR(r.created_at) = YEAR(CURDATE()))) AS limits_locked
             FROM medical_benefit_rules br ORDER BY br.effective_from DESC'
        );
    }

    public function findBenefitRule(int $ruleId): ?array
    {
        $key = $this->benefitRuleKey();
        foreach ($this->benefitRules() as $rule) {
            if ((int)$rule[$key] === $ruleId) {
                return $rule;
            }
        }
        return null;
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

    /** Primary key column of medical_benefit_rules, read from the table itself. */
    public function benefitRuleKey(): string
    {
        static $key = null;
        if ($key === null) {
            $row = $this->db->query("SHOW KEYS FROM medical_benefit_rules WHERE Key_name = 'PRIMARY'")->fetch(PDO::FETCH_ASSOC);
            $key = (string)($row['Column_name'] ?? 'rule_id');
            if (!preg_match('/^[A-Za-z0-9_]+$/', $key)) {
                throw new RuntimeException('Unexpected key column.');
            }
        }
        return $key;
    }

    /** Update a medical benefit rule version (yearly limits per sub type and claim age). */
    public function saveBenefitRule(int $ruleId, float $hospital, float $opd, int $maxAgeDays, string $effectiveFrom): void
    {
        $key = $this->benefitRuleKey();
        $this->db->prepare(
            "UPDATE medical_benefit_rules SET hospital_annual_limit = ?, opd_annual_limit = ?, max_claim_age_days = ?, effective_from = ?
             WHERE `$key` = ?"
        )->execute([$hospital, $opd, $maxAgeDays, $effectiveFrom, $ruleId]);
    }

    /** True when another rule version already starts on this date. */
    public function ruleDateTaken(string $effectiveFrom, int $exceptRuleId): bool
    {
        $key = $this->benefitRuleKey();
        return (bool)$this->all("SELECT 1 FROM medical_benefit_rules WHERE effective_from = ? AND `$key` <> ? LIMIT 1", [$effectiveFrom, $exceptRuleId]);
    }
}
