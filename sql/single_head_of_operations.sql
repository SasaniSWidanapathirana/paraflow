-- Optional: let the database itself refuse a second active Head of Operations (role_id 3).
-- Run once in phpMyAdmin. Needs MySQL 5.7+ / MariaDB 10.2+.
ALTER TABLE users
  ADD COLUMN head_slot TINYINT AS (CASE WHEN role_id = 3 AND is_active = 1 THEN 1 ELSE NULL END) STORED,
  ADD UNIQUE KEY uq_single_active_head (head_slot);
