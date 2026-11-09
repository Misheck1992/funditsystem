-- Safe to rerun. Run after sales_agent_customers.sql and after creating the Sales Agent role.
-- Grant existing navigation entries for the requested customer/loan pages.
-- Sales Agent Customers permissions are managed exclusively in access/give_menu.
INSERT INTO access (roleid, controllerid)
SELECT r.id, mi.id FROM roles r CROSS JOIN menuitems mi
WHERE LOWER(TRIM(r.RoleName))='sales agent'
AND LOWER(TRIM(mi.method)) IN (
 'individual_customers', 'individual_customers/index', 'individual_customers/create',
 'corporate_customers', 'corporate_customers/index', 'corporate_customers/create',
 'loan/track', 'admin', 'admin/index'
)
AND NOT EXISTS (SELECT 1 FROM access a WHERE a.roleid=r.id AND a.controllerid=mi.id);

