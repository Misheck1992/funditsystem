-- Field Officer app: tablet sign-ins for the Field API, and the admin "Field tablets" page.
-- Idempotent: safe to run more than once. Grants nobody; give the menu items to roles in Access.
-- Apply after database/crm_gateway.sql (the CRM menu group must exist).

-- One row per tablet sign-in. Only the sha256 of the token is stored.
CREATE TABLE IF NOT EXISTS crm_field_devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  device_id VARCHAR(100) NOT NULL,
  device_name VARCHAR(100) NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  last_seen_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  revoked_by INT NULL,
  UNIQUE KEY uq_crm_field_devices_token (token_hash),
  UNIQUE KEY uq_crm_field_devices_user_device (user_id, device_id),
  KEY idx_crm_field_devices_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_field_devices/index','Field Tablets',8,'Yes'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_field_devices/index');

INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT (SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1),'Crm_field_devices/revoke','Sign Out Tablets',9,'No'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='crm_field_devices/revoke');
