-- Lets audit_log hold sign-in / sign-out rows (no request attached).
-- Run in phpMyAdmin on database paraqum_approval.

-- 1) Look at the table first:
SHOW CREATE TABLE audit_log;

-- 2) Only if request_id is NOT NULL: repeat its exact type from step 1 (INT, BIGINT UNSIGNED ...) and just allow NULL, e.g.
-- ALTER TABLE audit_log MODIFY request_id INT NULL;

-- 3) Only if `action` is an ENUM: change it to text so LOGIN / LOGOUT are accepted, e.g.
-- ALTER TABLE audit_log MODIFY action VARCHAR(40) NOT NULL;
