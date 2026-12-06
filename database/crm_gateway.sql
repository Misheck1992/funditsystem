-- CRM gateway (lead staging): staging tables, live-customer back reference, CRM menu.
-- Repeatable: safe to run more than once.
-- No role receives permission automatically. Grant the CRM menu items through Access/give_menu.

CREATE TABLE IF NOT EXISTS crm_sequences (
  name VARCHAR(20) NOT NULL PRIMARY KEY,
  period CHAR(4) NULL,
  `last_value` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reference VARCHAR(20) NOT NULL,
  client_ref VARCHAR(64) NULL,
  customer_type ENUM('individual','business') NOT NULL,
  applicant_kind ENUM('new','existing') NOT NULL DEFAULT 'new',
  existing_individual_id INT NULL,
  existing_corporate_id INT NULL,
  source ENUM('website','field_app','staff') NOT NULL,
  status ENUM('draft','submitted','sent_back','approved','rejected','deleted') NOT NULL DEFAULT 'draft',
  branch_id INT NULL,
  officer_id INT NULL,
  created_by INT NOT NULL DEFAULT 0,
  linked_lead_id INT NULL,
  linked_individual_id INT NULL,
  completeness TINYINT UNSIGNED NOT NULL DEFAULT 0,
  missing_fields JSON NULL,
  duplicate_flags JSON NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  captured_at DATETIME NULL,
  device_id VARCHAR(100) NULL,
  submitted_at DATETIME NULL,
  sent_back_at DATETIME NULL,
  sent_back_by INT NULL,
  sent_back_reason TEXT NULL,
  decided_at DATETIME NULL,
  decided_by INT NULL,
  reject_reason TEXT NULL,
  deleted_at DATETIME NULL,
  deleted_by INT NULL,
  delete_reason TEXT NULL,
  converted_individual_id INT NULL,
  converted_corporate_id INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_crm_leads_reference (reference),
  UNIQUE KEY uq_crm_leads_client_ref (client_ref),
  KEY idx_crm_leads_status_officer (status, officer_id),
  KEY idx_crm_leads_status_branch (status, branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_individuals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  Title VARCHAR(20) NULL,
  Firstname VARCHAR(100) NULL,
  Middlename VARCHAR(100) NULL,
  Lastname VARCHAR(100) NULL,
  Gender VARCHAR(20) NULL,
  DateOfBirth DATE NULL,
  EmailAddress VARCHAR(150) NULL,
  PhoneNumber VARCHAR(30) NULL,
  marital VARCHAR(30) NULL,
  kinFullname VARCHAR(150) NULL,
  kinPhonenumber VARCHAR(30) NULL,
  kinEmailaddress VARCHAR(150) NULL,
  AddressLine1 VARCHAR(255) NULL,
  AddressLine2 VARCHAR(255) NULL,
  AddressLine3 VARCHAR(255) NULL,
  Country VARCHAR(100) NULL,
  Province VARCHAR(100) NULL,
  City VARCHAR(100) NULL,
  district VARCHAR(100) NULL,
  chiefta VARCHAR(100) NULL,
  village VARCHAR(100) NULL,
  plot_number VARCHAR(50) NULL,
  ResidentialStatus VARCHAR(50) NULL,
  Profession VARCHAR(100) NULL,
  SourceOfIncome VARCHAR(100) NULL,
  GrossMonthlyIncome DECIMAL(18,2) NULL,
  IDType VARCHAR(50) NULL,
  IDNumber VARCHAR(50) NULL,
  IssueDate DATE NULL,
  ExpiryDate DATE NULL,
  UNIQUE KEY uq_crm_lead_individuals_lead (lead_id),
  KEY idx_crm_lead_individuals_idnumber (IDNumber),
  KEY idx_crm_lead_individuals_phone (PhoneNumber)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_businesses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  EntityName VARCHAR(200) NULL,
  DateOfIncorporation DATE NULL,
  RegistrationNumber VARCHAR(100) NULL,
  entity_type VARCHAR(100) NULL,
  category VARCHAR(100) NULL,
  nature_of_business VARCHAR(255) NULL,
  industry_sector VARCHAR(100) NULL,
  TaxIdentificationNumber VARCHAR(100) NULL,
  street VARCHAR(255) NULL,
  city_town VARCHAR(100) NULL,
  province VARCHAR(100) NULL,
  postal_code VARCHAR(30) NULL,
  Country VARCHAR(100) NULL,
  phone_number VARCHAR(30) NULL,
  contact_email VARCHAR(150) NULL,
  website VARCHAR(255) NULL,
  financial_year_end DATE NULL,
  casual_employees INT NULL,
  permanent_employees INT NULL,
  key_management_info TEXT NULL,
  business_info TEXT NULL,
  UNIQUE KEY uq_crm_lead_businesses_lead (lead_id),
  KEY idx_crm_lead_businesses_regno (RegistrationNumber)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_shareholders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  title VARCHAR(20) NULL,
  first_name VARCHAR(100) NULL,
  last_name VARCHAR(100) NULL,
  gender VARCHAR(20) NULL,
  nationality VARCHAR(100) NULL,
  phone_number VARCHAR(30) NULL,
  email_address VARCHAR(150) NULL,
  full_address VARCHAR(255) NULL,
  idtype VARCHAR(50) NULL,
  idnumber VARCHAR(50) NULL,
  percentage_value DECIMAL(5,2) NULL,
  KEY idx_crm_lead_shareholders_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_bank_details (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  account_name VARCHAR(50) NULL,
  account_number VARCHAR(50) NULL,
  bank_name VARCHAR(50) NULL,
  bank_branch VARCHAR(50) NULL,
  KEY idx_crm_lead_bank_details_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  application_id INT UNSIGNED NULL,
  shareholder_id INT UNSIGNED NULL,
  doc_type VARCHAR(40) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  original_name VARCHAR(255) NULL,
  mime VARCHAR(100) NULL,
  size INT UNSIGNED NULL,
  client_ref VARCHAR(64) NULL,
  uploaded_by INT NULL,
  created_at DATETIME NULL,
  UNIQUE KEY uq_crm_lead_documents_client_ref (client_ref),
  KEY idx_crm_lead_documents_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_loan_applications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  reference VARCHAR(20) NOT NULL,
  client_ref VARCHAR(64) NULL,
  loan_product_id INT NULL,
  amount DECIMAL(18,2) NULL,
  months INT NULL,
  interest DECIMAL(8,4) NULL,
  currency VARCHAR(10) NULL,  -- currencies.currency_id, as the admin loan form posts it
  loan_date DATE NULL,
  narration TEXT NULL,
  processing_fee DECIMAL(18,2) NULL,
  off_taker VARCHAR(150) NULL,
  -- An off-taker registered with the loan: its own business lead, approved first; at approval off_taker takes its customer id.
  off_taker_lead_id INT UNSIGNED NULL,
  crb_search VARCHAR(10) NULL,
  pacra_search VARCHAR(10) NULL,
  previous_facilities TEXT NULL,
  past_loans_comment TEXT NULL,
  security_notes TEXT NULL,
  bank_statement_notes TEXT NULL,
  about_transaction TEXT NULL,
  risk_analysis TEXT NULL,
  status ENUM('draft','submitted','sent_back','approved','rejected','deleted') NOT NULL DEFAULT 'draft',
  converted_loan_id INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_crm_loan_applications_reference (reference),
  UNIQUE KEY uq_crm_loan_applications_client_ref (client_ref),
  KEY idx_crm_loan_applications_lead_status (lead_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_loan_application_statements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  application_id INT UNSIGNED NOT NULL,
  month VARCHAR(20) NULL,
  year VARCHAR(4) NULL,
  credit DECIMAL(18,2) NULL,
  debit DECIMAL(18,2) NULL,
  KEY idx_crm_loan_application_statements_app (application_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_lead_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  application_id INT UNSIGNED NULL,
  action ENUM('created','saved','submitted','sent_back','resubmitted','approved','rejected','deleted','document_added') NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NULL,
  comment TEXT NULL,
  actor_type ENUM('staff','officer','website') NOT NULL,
  actor_id INT NULL,
  created_at DATETIME NULL,
  KEY idx_crm_lead_events_lead (lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Live customer back reference (guarded: MySQL has no ADD COLUMN IF NOT EXISTS).
SET @crm_sql = (SELECT IF(COUNT(*)=0,'ALTER TABLE individual_customers ADD COLUMN crm_lead_id INT NULL','DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='individual_customers' AND COLUMN_NAME='crm_lead_id');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

SET @crm_sql = (SELECT IF(COUNT(*)=0,'ALTER TABLE corporate_customers ADD COLUMN crm_lead_id INT NULL','DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='corporate_customers' AND COLUMN_NAME='crm_lead_id');
PREPARE crm_stmt FROM @crm_sql;
EXECUTE crm_stmt;
DEALLOCATE PREPARE crm_stmt;

-- CRM sidebar group and pages.
INSERT INTO menu (label,icon,parent,sort,active,roll,type,link,menu_type_id)
SELECT 'CRM','fas fa-user-check',0,45,1,NULL,'dropdown',NULL,1
WHERE NOT EXISTS (SELECT 1 FROM menu WHERE label='CRM' AND menu_type_id=1);

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_leads/index','Leads',1,'Yes'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_leads/index');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_applications/index','Loan Applications',2,'Yes'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_applications/index');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_leads/edit','New / Edit Lead',3,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_leads/edit');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_applications/approve','Approve',4,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_applications/approve');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_applications/send_back','Send Back',5,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_applications/send_back');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_applications/reject','Reject',6,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_applications/reject');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_applications/delete','Delete',7,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_applications/delete');
