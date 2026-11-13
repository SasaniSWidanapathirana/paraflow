-- ParaFlow: annual limit per purchase category.
-- Run once in phpMyAdmin (database: paraqum_approval) BEFORE using the updated Categories & Rules page.

USE paraqum_approval;

ALTER TABLE purchase_categories
  ADD COLUMN annual_limit DECIMAL(12,2) NULL AFTER quotation_required_above;

-- Set the yearly limit for each category (edit the amounts, or set them from the Categories & Rules page afterwards):
-- UPDATE purchase_categories SET annual_limit = 500000.00 WHERE category_id = 1;
-- UPDATE purchase_categories SET annual_limit = 250000.00 WHERE category_id = 2;
-- UPDATE purchase_categories SET annual_limit = 100000.00 WHERE category_id = 3;
