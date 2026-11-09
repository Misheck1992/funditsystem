-- Select the application database in phpMyAdmin before running this script.
-- Existing columns/indexes are preserved, so a partial installation can be resumed.
SET @sales_schema_sql = IF(EXISTS (
 SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
 AND table_name='individual_customers' AND column_name='registered_as_sales_agent'
), 'DO 0', 'ALTER TABLE individual_customers ADD COLUMN registered_as_sales_agent TINYINT(1) NOT NULL DEFAULT 0');
PREPARE sales_schema_stmt FROM @sales_schema_sql;
EXECUTE sales_schema_stmt;
DEALLOCATE PREPARE sales_schema_stmt;

SET @sales_schema_sql = IF(EXISTS (
 SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
 AND table_name='individual_customers' AND index_name='idx_sales_registration'
), 'DO 0', 'ALTER TABLE individual_customers ADD INDEX idx_sales_registration (registered_as_sales_agent, added_by, CreatedOn)');
PREPARE sales_schema_stmt FROM @sales_schema_sql;
EXECUTE sales_schema_stmt;
DEALLOCATE PREPARE sales_schema_stmt;

SET @sales_schema_sql = IF(EXISTS (
 SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
 AND table_name='corporate_customers' AND column_name='registered_as_sales_agent'
), 'DO 0', 'ALTER TABLE corporate_customers ADD COLUMN registered_as_sales_agent TINYINT(1) NOT NULL DEFAULT 0');
PREPARE sales_schema_stmt FROM @sales_schema_sql;
EXECUTE sales_schema_stmt;
DEALLOCATE PREPARE sales_schema_stmt;

SET @sales_schema_sql = IF(EXISTS (
 SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
 AND table_name='corporate_customers' AND index_name='idx_sales_registration'
), 'DO 0', 'ALTER TABLE corporate_customers ADD INDEX idx_sales_registration (registered_as_sales_agent, added_by, CreatedOn)');
PREPARE sales_schema_stmt FROM @sales_schema_sql;
EXECUTE sales_schema_stmt;
DEALLOCATE PREPARE sales_schema_stmt;

-- Historical attribution uses the recorded creator's CURRENT role. Review before running
-- if staff changed roles or previous edits overwrote added_by. Future registrations
-- snapshot the role, and edits preserve the creator and registration date.
UPDATE individual_customers c JOIN employees e ON e.id=c.added_by JOIN roles r ON r.id=e.Role
 SET c.registered_as_sales_agent=1 WHERE LOWER(TRIM(r.RoleName))='sales agent';
UPDATE corporate_customers c JOIN employees e ON e.id=c.added_by JOIN roles r ON r.id=e.Role
 SET c.registered_as_sales_agent=1 WHERE LOWER(TRIM(r.RoleName))='sales agent';

-- Hidden permission entry: navigation is rendered by header.php. Grant this permission
-- through access/give_menu. Page, sidebar and PDF/Excel use this permission,
-- with no hardcoded role-name restrictions.
INSERT INTO menuitems (mid, method, label, sortt, show_menu)
 SELECT (SELECT MIN(id) FROM menu), 'Sales_agent_customers/index', 'Sales Agent Customers', 99, 'No'
 WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='sales_agent_customers/index');
