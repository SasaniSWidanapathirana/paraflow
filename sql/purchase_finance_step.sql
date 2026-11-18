-- ParaFlow: purchase requests need Finance Officer approval after the Head of Operations.
-- Run once in phpMyAdmin (database: paraqum_approval). You can also do this from
-- Operations > Workflows > "+ Add step" while signed in as the Head of Operations.

USE paraqum_approval;

-- 1) See the purchase workflow's current steps (role 3 = Head of Operations, 4 = Finance Officer):
SELECT ws.step_id, ws.workflow_id, ws.step_order, ws.step_name, ws.approver_role_id, ws.condition_field, ws.is_active
FROM workflow_steps ws JOIN workflow_definitions wd ON wd.workflow_id = ws.workflow_id
WHERE wd.request_type_id = 2 ORDER BY ws.workflow_id, ws.step_order;

-- 2) Add an always-on Finance Officer step after the last step (skipped if one already exists):
INSERT INTO workflow_steps (workflow_id, step_order, step_name, approver_role_id, condition_field, condition_operator, condition_value, is_active)
SELECT wd.workflow_id,
       (SELECT COALESCE(MAX(s.step_order), 0) + 1 FROM workflow_steps s WHERE s.workflow_id = wd.workflow_id),
       'Finance Officer Approval', 4, NULL, NULL, NULL, 1
FROM workflow_definitions wd
WHERE wd.request_type_id = 2 AND wd.is_active = 1
  AND NOT EXISTS (SELECT 1 FROM workflow_steps x WHERE x.workflow_id = wd.workflow_id AND x.approver_role_id = 4 AND x.is_active = 1);

-- 3) Purchase requests no longer carry amounts, so an old "only if amount > ..." condition on the
--    Finance step would never apply. Make any existing Finance step unconditional:
UPDATE workflow_steps ws JOIN workflow_definitions wd ON wd.workflow_id = ws.workflow_id
   SET ws.condition_field = NULL, ws.condition_operator = NULL, ws.condition_value = NULL, ws.is_active = 1
 WHERE wd.request_type_id = 2 AND ws.approver_role_id = 4;
