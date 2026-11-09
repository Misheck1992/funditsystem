# Sales Agent Customers

Implemented locally; not deployed to sandbox/live.

For the latest UI, registration feedback, detail-page approvals and document uploads, use `docs/customer-workflow-ui-deployment.md` for the additional upload list and verification notes.

## Deployment

1. Back up `individual_customers` and `corporate_customers`. Select the application database in phpMyAdmin and run the updated `database/sales_agent_customers.sql` before uploading PHP. It checks each column and index separately and skips anything already installed, including after a partial installation. The local `fundit_test` database has already been updated. The historical backfill still uses current employee roles; review it before rerunning after staff role changes.
   Also run `database/sales_agent_access.sql` to grant the requested existing customer/loan pages to the Sales Agent role. This script does not alter the tracking-report permission; manage that in `access/give_menu`.
2. Upload these files together:
   - `application/controllers/Admin.php`
   - `application/controllers/Sales_agent_customers.php` (new)
   - `application/controllers/Individual_customers.php`
   - `application/controllers/Corporate_customers.php`
   - `application/controllers/Files_controller.php`
   - `application/models/Sales_agent_customers_model.php` (new)
   - `application/models/Individual_customers_model.php`
   - `application/models/Corporate_customers_model.php`
   - `application/models/Loan_model.php`
   - `application/views/admin/header.php`
   - `application/views/admin/footer.php`
   - `application/views/admin/sales_agent_dashboard.php` (new)
   - `application/views/sales_agent_customers/index.php` (new)
   - `application/views/sales_agent_customers/report.php` (new PDF template)
3. In the existing role access screen (`access/give_menu`), grant **Sales Agent Customers** to the management roles that should compare all agents. The permission appears under **Loan Information** in the current database (the script attaches it to the first menu group). Users must log out and back in to refresh their cached access list.
4. The role name must be **Sales Agent** (case-insensitive) for own-customer scoping. Sales agents use `Individual_customers` (own registrations), `individual_customers/create`, `corporate_customers/index` (own registrations), `corporate_customers/create`, `loan/track` (loans belonging to their registered customers), and `Admin` (own customers' figures). Access to `Sales_agent_customers` and its PDF/Excel exports follows the permission assigned through `access/give_menu`, regardless of role name. Grant it only to roles that should see all sales-agent registrations. Customer approval rights are not granted by the access script.

Do not upload the local `application/config/database.php`.

## Behavior

- The tracking page and PDF/Excel exports show approved customers only. The server enforces this regardless of URL status parameters. Agent dashboards and existing customer lists still include pending registrations.
- Corporate clients and off-takers are included in registration tracking and dashboard totals.
- Filters: customer type, registering agent, branch, registration date range (inclusive), approval status, customer name/phone. Customer rows paginate at 50; totals and agent performance include all filtered matches.
- The table and statistics refresh every 30 seconds while the page is visible. Unsaved filter controls remain intact; displayed results correspond to the applied URL filters.
- The tracking sidebar entry, page and PDF/Excel exports all follow the `Sales_agent_customers/index` permission in `access/give_menu`. There is no hardcoded role exclusion.
- Dashboard customer counts include all customers registered by the agent, including newly created pending customers. Main individual and corporate lists include all approval statuses by default; explicit status filters still apply. Successful registrations return to the main list and show a green server-rendered success banner, independent of JavaScript toast initialization.
- Sales Agents do not see the File Library sidebar menu. File Library controller access and shared footer scripts retain their original behavior. If the earlier controller block or footer restrictions were uploaded, upload the current `Files_controller.php` and `admin/footer.php` to undo them.
- PDF and genuine XLSX exports include all matching customers and agent performance totals, preserving the applied filters across all result pages.
- Existing individual customer list queries, counts and exports are restricted to the logged-in Sales Agent's `added_by`. Corporate customer lists use the same creator restriction. Loan tracking queries and PDF exports match individual/corporate customer ownership, regardless of who registered the loan. Request parameters cannot expand this scope.
- New registrations snapshot whether the registering employee is a Sales Agent. `added_by`, `CreatedOn`, and the snapshot cannot be changed through the normal customer edit models. Role changes do not remove those historical registrations from the tracking report.
- The sales dashboard includes all loans for individuals/corporate customers whose original `added_by` is the logged-in agent, irrespective of the loan's creator, corporate category or the customer's current approval status. Group loans are excluded because their borrower is a group rather than an individual/corporate customer. Figures are separated by currency. Outstanding uses the existing dashboard formula for remaining principal plus accrued schedule interest.
- The sales dashboard links to the agent's existing customer lists and loan tracking page. Individual and corporate creation continue using the existing forms; registration ownership is recorded from the authenticated session. Other roles' existing customer and loan list scope is preserved.

## Historical records

The one-time backfill identifies existing customers using recorded `added_by` and the employee's **current** Sales Agent role. There is no historical role snapshot in older data. Review the backfill if employees previously changed roles, or a previous customer edit replaced `added_by`. Recover incorrect creators from audit records before correcting attribution; do not guess them from the loan officer. Future registration snapshots avoid this ambiguity.

## Validation

PHP lint passed for the changed application files. `tests/sales-agent-customers-regression.php` executes the real models and CodeIgniter database driver against temporary MySQL tables. It checks schema/backfill, combined filters, inclusive dates, escaped search, permission-based tracking access for every role, success-banner rendering, pending-customer visibility, existing own-customer lists/counts/exports, overlapping customer IDs, loan ownership independent of loan officer, outstanding totals, exports beyond 50 rows, role-change persistence, registration snapshots, and immutable attribution on edits. It does not modify real customer records. `tests/sales-agent-exports-regression.php` also executes the real controller's PDF and XLSX downloads, validates their file formats, and checks filtered Excel content.

Run locally with PHP and MySQL enabled, for example:

```powershell
& 'C:/wamp64/bin/php/php8.4.15/php.exe' -n -d extension_dir=C:/wamp64/bin/php/php8.4.15/ext -d extension=mysqli tests/sales-agent-customers-regression.php
& 'C:/wamp64/bin/php/php8.4.15/php.exe' -n -d extension_dir=C:/wamp64/bin/php/php8.4.15/ext -d extension=mysqli -d extension=mbstring -d extension=zip -d extension=gd tests/sales-agent-exports-regression.php
```

Before live sign-off, log in as two different Sales Agents and a senior officer: verify the agents' existing customer lists, loan tracking and dashboard show only their own customers; verify tracking/report/export access follows the assigned permission; verify senior report totals and filtered PDF/Excel; register one individual and one corporate client and confirm the green success message, pending-list visibility and dashboard counts. Browser and live verification remain outstanding.
