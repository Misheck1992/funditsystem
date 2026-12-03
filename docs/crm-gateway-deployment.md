# CRM gateway deployment

The CRM gateway stages leads, documents and loan applications before they become live customers. Approved leads create customers in the existing `individual_customers` or `corporate_customers` tables, and their loans enter the existing loan workflow at INITIATED.

Implemented and tested locally. Sandbox/live has not been changed.

## 1. Apply the database script

Apply `database/crm_gateway.sql` to the live database. The script is idempotent and does the following:

- Creates the `crm_*` tables.
- Adds a nullable `crm_lead_id` column to `individual_customers` and `corporate_customers`.
- Adds the CRM menu group and its 7 menu items.
- Grants nobody any CRM permission. Grants are made in step 2.

If `crm_lead_bank_details` was created from an earlier version of the script, run this additional statement:

```sql
ALTER TABLE crm_lead_bank_details MODIFY bank_branch VARCHAR(50) NULL;
```

## 2. Grant CRM menu items

Grant the CRM items through Access / give_menu. No role receives them automatically.

| Role | Menu items |
|------|-----------|
| Reviewers | `Crm_leads/index`, `Crm_leads/edit`, `Crm_applications/index`, `Crm_applications/approve`, `Crm_applications/send_back`, `Crm_applications/reject`, `Crm_applications/delete` |
| Sales Agents | `Crm_leads/index`, `Crm_leads/edit`, `Crm_applications/index` |

Users must log out and log back in before new grants apply.

## 3. Upload folders

The web-server account must be able to write to:

- `uploads/crm/`
- `uploads/customer_documents/individual/`

The application creates customer subfolders as needed.

## 4. Approval rules

- Approved customers are created with status Approved.
- Their loans enter the existing workflow at INITIATED.
- Nobody can approve a lead they created or captured.
- Bank provinces are stored as follows: the live `bank_details.bank_branch` column is INT, while the customer forms post province names, so existing rows store 0. CRM approval writes NULL for non-numeric provinces and keeps the province name in `crm_lead_bank_details`.

This bank branch mismatch is a known pre-existing issue. It is not introduced by the CRM gateway.

## 5. Not in this release

- Website self-registration still writes the customer tables directly. Phase 2 reroutes it through the CRM.
- The field-app sync API is phase 3.
- The officer performance report is not included.

## 6. Manual browser checks

Run these in a browser on the server after deployment:

1. As a Sales Agent, create an individual lead.
2. Save two steps of the lead, then leave and resume it from Leads.
3. Upload an ID and a photo.
4. Add a loan application and submit it.
5. As a different user with reviewer rights, approve the application. Confirm the customer appears as Approved and the loan is at INITIATED.
6. Send back another application. Confirm it reappears on Leads with the reviewer's comment.
7. Reject one application and delete one. Confirm both actions.

## 7. Automated tests

The CRM tests live in `tests/crm-*.php`. Each one needs an empty MySQL database named `fundit_test`. Run a test from `C:\wamp64\www\fundit` with:

```text
C:\wamp64\bin\php\php8.3.28\php.exe tests/<file>
```

| File | Covers |
|------|--------|
| `tests/crm-schema-regression.php` | CRM tables, the menu group being added once, the customer back reference, and unique and enum constraints. |
| `tests/crm-leads-regression.php` | Lead model: creating leads, saving steps, completeness flags and sales-agent scoping. |
| `tests/crm-documents-regression.php` | Lead document uploads: type and size checks, idempotent `client_ref`, and document events and audit. |
| `tests/crm-applications-regression.php` | Loan application model: saving, amount and interest limits, product validation and idempotent retries. |
| `tests/crm-workflow-regression.php` | Workflow rules: submission blockers, completeness gating and status transitions. |
| `tests/crm-duplicates-regression.php` | Duplicate detection when leads are created or saved. |
| `tests/crm-approval-regression.php` | Approval path from a CRM lead into the live customer and loan tables, using temporary tables. |
| `tests/crm-leads-pages-regression.php` | Leads list and edit pages, including permission checks and redirects. |
| `tests/crm-applications-pages-regression.php` | Loan Applications list, review screen and the approve, send back, reject and delete actions. |
| `tests/crm-footer-flash-regression.php` | Flash messages printed into JavaScript in the footer are escaped and cannot break out of the script tag. |

## 8. Before release

Run every test file listed above, plus the non-CRM tests in `tests/`, and confirm each one passes before deploying.
