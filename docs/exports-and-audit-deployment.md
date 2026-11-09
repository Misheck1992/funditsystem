# Sales customer exports and audit trail

Upload these files, preserving their paths. No SQL migration is required.

## Export compatibility fixes

- `application/third_party/Spout/Common/Helper/GlobalFunctionsHelper.php`
- `application/libraries/dompdf/lib/php-font-lib/src/FontLib/Font.php`
- `application/libraries/dompdf/lib/php-font-lib/src/FontLib/BinaryStream.php`
- `application/libraries/dompdf/lib/php-font-lib/src/FontLib/Glyph/Outline.php`
- `application/libraries/dompdf/src/Css/Style.php`

PHP deprecation output was prepended to binary downloads. The Excel file supplied for diagnosis contained HTML before its ZIP header. The fixes normalize nullable library arguments and replace deprecated `strftime`. They do not change report permissions or approved-only filtering. Download fresh copies after uploading these fixes; previously corrupted downloads remain corrupted.

## Audit trail

- `application/helpers/audit_display_helper.php` (new)
- `application/helpers/logger_helper.php`
- `application/controllers/Activity_logger.php`
- `application/controllers/Access.php`
- `application/controllers/Individual_customers.php`
- `application/controllers/Corporate_customers.php`
- `application/models/Activity_logger_model.php`
- `application/views/activity_logger/activity_logger_list.php`

New events retain actor name/role, request route/method, IP and a timestamp with its actual PHP timezone in the existing JSON column. Password/token/secret fields are redacted recursively. The list shows readable categories, field changes and one primary timestamp, with the application timestamp separately when different. Historical server timestamps have no assumed timezone. Login filters include old uncategorized login records. Deletion uses its correct category. Role access changes record the role and actual before/after permission routes. Customer registration events include names and IDs and are emitted after successful insertion.

Older events can only show what was recorded; missing snapshots, role names and descriptions cannot be reconstructed reliably. Historical employee names still fall back to the employee record when an actor snapshot is absent. No historical rows are rewritten. Other existing callers keep their descriptions and explicitly supplied snapshots; the logger does not infer a successful business operation from request data.

## Local verification

- `tests/sales-agent-exports-regression.php`: real controller PDF/XLSX output, ZIP consistency, XML parsing, approved-only and agent/type filters, reported PHP deprecations treated as failures.
- `tests/audit-trail-regression.php`: real logger persistence and model queries using connection-local temporary tables; actor/context, redaction, field changes, legacy login filtering, escaped view rendering.
- `tests/customer-workflows-regression.php`: registration success, validation/failure feedback, detail-page approval behavior.

Database fixtures use temporary tables and do not alter production customers. Production deployment is manual; local tests do not establish that sandbox files have been uploaded.
