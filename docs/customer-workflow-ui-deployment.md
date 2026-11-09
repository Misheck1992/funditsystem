# Customer workflow and sales UI update

Implemented and tested locally. Sandbox/live has not been changed.

Latest report rule: `Sales_agent_customers/index` and its PDF/Excel exports show approved customers only. Dashboard counts still include pending customers. Upload `application/controllers/Sales_agent_customers.php` with `application/views/sales_agent_customers/index.php` for this report-only change. No SQL changes are needed.

## Upload files

Upload these together, including the new CSS and view folders:

```text
admin_assets/css/sales-workspace.css
application/controllers/Corporate_customers.php
application/controllers/Individual_customers.php
application/controllers/Customer_documents.php
application/models/Corporate_customers_model.php
application/models/Individual_customers_model.php
application/models/Sales_agent_customers_model.php
application/models/Customer_documents_model.php
application/views/admin/header.php
application/views/admin/sales_agent_dashboard.php
application/views/sales_agent_customers/index.php
application/views/corporate_customers/corporate_customers_form.php
application/views/corporate_customers/corporate_customers_read.php
application/views/corporate_customers/approve.php
application/views/corporate_customers/corporate_customers_list.php
application/views/individual_customers/individual_customers_form.php
application/views/individual_customers/view.php
application/views/individual_customers/documents.php
application/views/customers/approval_actions.php
```

No additional SQL is required if the earlier Sales Agent migration is installed. Documents use the existing `file_library` table. Do not upload the local `config.php` or `database.php`.

## Resulting behavior

- The sales tracking report and dashboard share a scoped visual style: new header panels, clearer filters, registration metrics, loan progress cards, and readable portfolio tables. Dashboard customer totals include pending customers and show approval counts separately. Scope and tracking permissions remain as previously configured.
- The compact screens remove introductory paragraphs and unnecessary empty loan cards. Agent performance is expandable. Upload `admin_assets/css/sales-workspace.css` as well as the views; the stylesheet URL is versioned to refresh browser caches.
- All corporate registrations, including off-takers such as Limbe Leaf, count toward corporate and pending totals. Customer lists display approval status rather than the separate ACTIVE account/relationship status. No customer status data is rewritten.
- Failed validation shows a red error summary on each creation form. A successful save redirects to the customer list and shows the green success banner. Failed customer inserts return an error message instead of claiming success; database details are logged on the server.
- Corporate registration sends a blank optional financial year-end as NULL rather than an invalid empty date. The no-shareholder branch now redirects to the customer list instead of returning to the creation form. The corporate phone field is preserved separately from shareholder phone arrays on a validation failure. Newly created customers explicitly start at Not Approved.
- The individual registration flow tolerates omitted optional bank details without a foreach warning.
- Individual and corporate detail views display Approve customer for Not Approved customers when the user has the respective existing `individual_customers/approve` or `corporate_customers/approve` permission. The action checks the permission and status on the server, preserves the existing approval workflow, and returns to that customer's detail view.
- Individual detail pages include Loan application documents: identity, address, bank statement, proof of income, employment letter, and other supporting documents. Users can upload PDF, JPG/JPEG/PNG, Word, and Excel files up to 10 MB each. Files are saved with generated names, linked to the customer, marked private, and listed with download actions.
- Upload permissions use customer ownership or the existing individual create/edit/approve permissions. Sales Agents remain restricted to customers they registered. Download endpoints require login and check customer scope and the file's stored path. The document section is separate from the File Library menu.

The web-server account must be able to write `uploads/customer_documents/individual/`. The application creates customer subfolders as needed.

## Verification

- PHP syntax checks for changed application files.
- `tests/customer-workflows-regression.php`: executes the real individual/corporate registration controllers with real CodeIgniter validation and isolated persistence fixtures. Covers valid/invalid submission, missing optional shareholder/bank input, blank financial date, failed insert feedback, approval permissions, and approval return destinations.
- `tests/customer-documents-regression.php`: executes the real document controller with a simulated uploaded file and temporary MySQL records. Checks private metadata, customer ownership and document types. Browser multipart upload needs verification on the server.
- `tests/sales-agent-header-regression.php`: real CI view-loader rendering of permission-based navigation and the success banner.
- `tests/sales-agent-exports-regression.php`: real controller PDF/XLSX exports.
- `tests/sales-ui-render-regression.php`: renders both sales views against test fixtures. Browser screenshots of those fixture renders are in `tests/artifacts/sales-dashboard.png` and `tests/artifacts/sales-report.png`; these are previews, not live screenshots.

After deployment, hard-refresh the sales screens. Register one individual and one corporate customer, confirm the displayed outcome and pending customer records, approve them from their detail pages with an authorized user, and upload/download one customer document. This final sandbox check is still required because the server's schema, upload limits and permissions may differ from local fixtures.
