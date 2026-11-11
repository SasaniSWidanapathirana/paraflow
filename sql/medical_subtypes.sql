-- ParaFlow: medical claim sub types (OPD / Hospital charges) with separate yearly limits.
-- Run once in phpMyAdmin (database: paraqum_approval) BEFORE using the updated pages.

USE paraqum_approval;

-- 1. Sub type on every medical claim. Existing claims are set to 'OPD'; change them with an UPDATE if needed.
ALTER TABLE medical_claims
  ADD COLUMN claim_subtype ENUM('OPD','Hospital') NOT NULL DEFAULT 'OPD' AFTER request_id;

-- 2. Separate yearly limits per sub type on the benefit rules.
ALTER TABLE medical_benefit_rules
  ADD COLUMN hospital_annual_limit DECIMAL(12,2) NULL AFTER annual_limit,
  ADD COLUMN opd_annual_limit      DECIMAL(12,2) NULL AFTER hospital_annual_limit;

-- 3. Paraqum Technologies policy: Rs. 150,000 hospital charges, Rs. 20,000 OPD per year.
UPDATE medical_benefit_rules
   SET hospital_annual_limit = 150000.00,
       opd_annual_limit      = 20000.00;
