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

    public function workflowExists(int $workflowId): bool
    {
        return (bool)$this->all('SELECT 1 FROM workflow_definitions WHERE workflow_id = ? AND is_active = 1 LIMIT 1', [$workflowId]);
    }

    public function findStep(int $stepId): ?array
    {
        return $this->all('SELECT * FROM workflow_steps WHERE step_id = ?', [$stepId])[0] ?? null;
    }

    /** True when another step of the same workflow already uses this order number. */
    public function stepOrderTaken(int $workflowId, int $order, int $exceptStepId = 0): bool
    {
        return (bool)$this->all('SELECT 1 FROM workflow_steps WHERE workflow_id = ? AND step_order = ? AND step_id <> ? LIMIT 1',
                                [$workflowId, $order, $exceptStepId]);
    }

    /** Active steps a workflow would keep if $exceptStepId were switched off. */
    public function otherActiveSteps(int $workflowId, int $exceptStepId): int
    {
        return (int)($this->all('SELECT COUNT(*) AS n FROM workflow_steps WHERE workflow_id = ? AND is_active = 1 AND step_id <> ?',
                                [$workflowId, $exceptStepId])[0]['n'] ?? 0);
    }

    /** True when the workflow has another active Finance step that always applies (no amount condition). */
    public function hasOtherFinanceStep(int $workflowId, int $exceptStepId): bool
    {
        return (bool)$this->all(
            'SELECT 1 FROM workflow_steps WHERE workflow_id = ? AND approver_role_id = ? AND is_active = 1 AND condition_field IS NULL AND step_id <> ? LIMIT 1',
            [$workflowId, ROLE_FINANCE, $exceptStepId]
        );
    }

    /** Requests still moving through this workflow (being reviewed, or returned for correction). */
    public function openRequests(int $workflowId): int
    {
        return (int)$this->all("SELECT COUNT(*) AS n FROM requests WHERE workflow_id = ? AND status IN ('In Review', 'Returned')", [$workflowId])[0]['n'];
    }

    /**
     * Copy a workflow and its steps to a new active version and retire the old one.
     * Open requests stay on the old version, so they keep the route they started with.
     * Must run inside the caller's transaction. Returns [new workflow id, [old step id => new step id]].
     */
    public function newWorkflowVersion(int $workflowId): array
    {
        $flow = $this->all('SELECT * FROM workflow_definitions WHERE workflow_id = ? FOR UPDATE', [$workflowId])[0];
        $this->db->prepare('UPDATE workflow_definitions SET is_active = 0 WHERE workflow_id = ?')->execute([$workflowId]);
        $flow['is_active'] = 1;
        foreach (['version', 'version_no'] as $column) {
            if (isset($flow[$column]) && is_numeric($flow[$column])) {
                $flow[$column] = (int)$flow[$column] + 1;
            }
        }
        $newId = $this->copyRow('workflow_definitions', $flow);
        $stepMap = [];
        foreach ($this->all('SELECT * FROM workflow_steps WHERE workflow_id = ? ORDER BY step_order', [$workflowId]) as $step) {
            $oldStepId = (int)$step['step_id'];
            $step['workflow_id'] = $newId;
            $stepMap[$oldStepId] = $this->copyRow('workflow_steps', $step);
        }
        return [$newId, $stepMap];
    }

    /** Insert a copy of a row, leaving out columns the database fills in itself. */
    private function copyRow(string $table, array $row): int
    {
        foreach ($this->all("SHOW COLUMNS FROM `$table`") as $column) {
            if (preg_match('/auto_increment|(VIRTUAL|STORED) GENERATED/i', $column['Extra']) || in_array($column['Field'], ['created_at', 'updated_at'], true)) {
                unset($row[$column['Field']]);
            }
        }
        $columns = implode(', ', array_map(fn($c) => "`$c`", array_keys($row)));
        $this->db->prepare("INSERT INTO `$table` ($columns) VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ')')
                 ->execute(array_values($row));
        return (int)$this->db->lastInsertId();
    }

    /** Add (no $stepId) or update a workflow step. Returns the step id. */
    public function saveStep(?int $stepId, int $workflowId, array $d): int
    {
        if ($stepId === null) {
            $this->db->prepare(
                'INSERT INTO workflow_steps (workflow_id, step_order, step_name, approver_role_id, condition_field, condition_operator, condition_value, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$workflowId, $d['step_order'], $d['step_name'], $d['approver_role_id'], $d['condition_field'],
                        $d['condition_operator'], $d['condition_value'], $d['is_active']]);
            return (int)$this->db->lastInsertId();
        }
        $this->db->prepare(
            'UPDATE workflow_steps SET step_order = ?, step_name = ?, approver_role_id = ?, condition_field = ?, condition_operator = ?,
                    condition_value = ?, is_active = ? WHERE step_id = ?'
        )->execute([$d['step_order'], $d['step_name'], $d['approver_role_id'], $d['condition_field'], $d['condition_operator'],
                    $d['condition_value'], $d['is_active'], $stepId]);
        return $stepId;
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

    public function benefitRuleExists(int $ruleId): bool
    {
        $key = $this->benefitRuleKey();
        return (bool)$this->all("SELECT 1 FROM medical_benefit_rules WHERE `$key` = ? LIMIT 1", [$ruleId]);
    }

    /** True when another rule version already starts on this date. */
    public function ruleDateTaken(string $effectiveFrom, int $exceptRuleId): bool
    {
        $key = $this->benefitRuleKey();
        return (bool)$this->all("SELECT 1 FROM medical_benefit_rules WHERE effective_from = ? AND `$key` <> ? LIMIT 1", [$effectiveFrom, $exceptRuleId]);
    }
}
