-- ParaFlow: attachments and purchase_items must use InnoDB so a failed submission is fully undone.
-- MyISAM tables ignore transactions. Safe to run more than once. Run in phpMyAdmin (database: paraqum_approval).

USE paraqum_approval;

ALTER TABLE attachments    ENGINE = InnoDB;
ALTER TABLE purchase_items ENGINE = InnoDB;

-- Check: every table should now say InnoDB (views show NULL)
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'paraqum_approval';
