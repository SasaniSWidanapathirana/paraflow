-- Run once in phpMyAdmin (database used by ParaFlow). Renames any "Department Head" labels.
-- 1) See what exists first:
SELECT role_id, role_name FROM roles WHERE role_name LIKE '%Department Head%' OR role_id = 3;
SELECT step_id, step_name FROM workflow_steps WHERE step_name LIKE '%Department Head%';

-- 2) Rename:
UPDATE roles SET role_name = 'Head of Operations' WHERE role_id = 3;
UPDATE workflow_steps SET step_name = REPLACE(step_name, 'Department Head', 'Head of Operations')
 WHERE step_name LIKE '%Department Head%';
