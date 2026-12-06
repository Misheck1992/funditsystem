-- CRM / field app parity with the admin's own forms (run after crm_gateway.sql; safe to run again).
-- 1. The admin corporate form offers "Government Entity" and "Non Government Entity"; the live enum refused them,
--    so they were saved blank. The enum now accepts them (existing values unchanged).
ALTER TABLE corporate_customers MODIFY entity_type ENUM('Sole Proprietorship','Partnership','Limited Company','Government Entity','Non Government Entity') NULL;

-- 2. Databases that ran an earlier crm_gateway.sql: CRB / PACRA search on applications, year end as a date,
--    currencies by id and statement months by full name, as the admin loan form stores them.
--    Each step is skipped when its table or column is already in the new shape (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @crm_sql = (SELECT IF(COUNT(*)=1 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_applications' AND COLUMN_NAME='crb_search')=0,
  'ALTER TABLE crm_loan_applications ADD COLUMN crb_search VARCHAR(10) NULL AFTER off_taker, ADD COLUMN pacra_search VARCHAR(10) NULL AFTER crb_search','DO 0')
  FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_applications');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

SET @crm_sql = (SELECT IF(COUNT(*)=1,
  'UPDATE crm_lead_businesses SET financial_year_end = NULL WHERE financial_year_end IS NOT NULL AND financial_year_end NOT REGEXP ''^[0-9]{4}-[0-9]{2}-[0-9]{2}$''','DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_lead_businesses' AND COLUMN_NAME='financial_year_end' AND DATA_TYPE<>'date');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

SET @crm_sql = (SELECT IF(COUNT(*)=1,'ALTER TABLE crm_lead_businesses MODIFY financial_year_end DATE NULL','DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_lead_businesses' AND COLUMN_NAME='financial_year_end' AND DATA_TYPE<>'date');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

SET @crm_sql = (SELECT IF(COUNT(*)=1,
  'UPDATE crm_loan_applications a JOIN currencies c ON CONVERT(c.currency_code USING utf8mb4) COLLATE utf8mb4_unicode_ci = a.currency SET a.currency = c.currency_id','DO 0')
  FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_applications');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

SET @crm_sql = (SELECT IF(COUNT(*)=1,
  'UPDATE crm_loan_application_statements SET month = ELT(FIELD(LEFT(LOWER(month),3),''jan'',''feb'',''mar'',''apr'',''may'',''jun'',''jul'',''aug'',''sep'',''oct'',''nov'',''dec''),''January'',''February'',''March'',''April'',''May'',''June'',''July'',''August'',''September'',''October'',''November'',''December'') WHERE month IS NOT NULL AND FIELD(LEFT(LOWER(month),3),''jan'',''feb'',''mar'',''apr'',''may'',''jun'',''jul'',''aug'',''sep'',''oct'',''nov'',''dec'') > 0','DO 0')
  FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_application_statements');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

-- 3. An off-taker registered together with the loan (its own business lead, linked to the application).
SET @crm_sql = (SELECT IF(COUNT(*)=1 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_applications' AND COLUMN_NAME='off_taker_lead_id')=0,
  'ALTER TABLE crm_loan_applications ADD COLUMN off_taker_lead_id INT UNSIGNED NULL AFTER off_taker','DO 0')
  FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='crm_loan_applications');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;
