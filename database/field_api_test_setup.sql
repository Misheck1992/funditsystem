-- Seed for fundit_fieldtest, the schema-only database the Field API smoke test runs against
-- (mobile/scripts/api-smoke.ts). Load AFTER the schema, crm_gateway.sql and crm_field_api.sql.
-- NEVER run this on a real database: it creates a test login (smoke_agent / smoke-pass).
INSERT INTO roles (id, RoleName) VALUES (3, 'Sales Agent');

INSERT INTO branches (id, Code, BranchName, AddressLine1, AddressLine2, City)
VALUES (1, 'LSK01', 'Lusaka Main', 'Cairo Road', '', 'Lusaka');

INSERT INTO employees (id, Firstname, Lastname, Gender, DateOfBirth, EmailAddress, PhoneNumber, Province, City, Country, Role, BranchCode, Branch)
VALUES (1, 'Smoke', 'Agent', 'OTHER', '1990-01-01', 'smoke@example.invalid', '0970000000', 'Lusaka', 'Lusaka', 'ZM', 3, 'LSK01', 1);

-- Same password scheme as the admin login: sha1.
INSERT INTO user_access (AccessCode, Password, Employee, Status) VALUES ('smoke_agent', SHA1('smoke-pass'), 1, 'AUTHORIZED');

INSERT INTO loan_products (loan_product_id, product_name, penalty_charge_type_below, processing_charge_type_above, processing_charge_type_below,
    grace_period, added_by, minimum_principal, maximum_principal, interest_min, interest_max)
VALUES (1, 'Salary Advance', 'Fixed', 'Fixed', 'Fixed', 0, 'seed', 100, 50000, 0, 40);

INSERT INTO currencies (currency_code, currency_name, country_name, zmk, fx) VALUES ('ZMW', 'Zambian Kwacha', 'Zambia', 1, 1);
INSERT INTO geo_countries (name, id, code, slug) VALUES ('Zambia', 'ZM', '894', 'zambia');

-- The field app's permission: Sales Agents may create and edit CRM leads.
INSERT INTO access (roleid, controllerid) SELECT 3, id FROM menuitems WHERE LOWER(method) = 'crm_leads/edit';
