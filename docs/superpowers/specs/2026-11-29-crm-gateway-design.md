# CRM Gateway (Leads and Loan Applications) — Design

Date: 2026-11-29
Status: draft for approval
Source: "Proposal: Fundit Field Officer App & CRM Gateway" (Infovits), conversation with Misheck.

## 1. Intent and why

Today, website self-registrations write straight into `individual_customers` and
`corporate_customers` (`application/controllers/Api.php` `register_customer`,
`register_business`). Incomplete, duplicate, test and junk records sit beside real
customers, slow the system and pollute reports. The coming Field Officer Android app
would multiply this if it also wrote customers directly.

The CRM gateway is a holding area in front of the customer register. Every new
customer and loan application, whether from the website, the field app or staff,
lands in CRM staging tables. A reviewer approves, sends back, rejects or deletes.
Only approval writes to the customer and loan tables, after which the loan enters
Fundit's existing loan workflow unchanged.

This design covers the back-office CRM inside the Fundit CodeIgniter admin. It is the
foundation the website rerouting and the field-app sync API will both write into.

## 2. Goals, non-goals, anti-goals

Goals
- Staging tables for individual and business (corporate) applicants and their loan
  applications, normalised, using Fundit's current form fields.
- **Leads** page: records still being put together (draft, sent back). Save and
  continue later at any point.
- **Loan Applications** page: submitted records awaiting review, plus decided ones.
- One review screen with everything; four actions: Approve, Send back, Reject, Delete.
- Approval creates the customer (and its KYC, account, bank details, shareholders,
  documents) and the loan via the existing `Loan_model::add_loan`, in one transaction.
- Duplicate flagging against existing customers and other open leads.
- KYC completeness shown at a glance.
- Every action audited, every page and action behind the existing menu permissions.
- A single CRM service layer that the admin pages, the website API and the sync API
  all call, so the rules live in one place.
- Repeat borrowers go through the CRM too: a loan request from an existing customer
  creates an **existing-customer lead** that carries only the loan application. The
  CRM shows the customer as already converted (with a link to the live record) and the
  reviewer checks only the loan application.
- Field officers are the existing **Sales Agent** role and see only their own data.

Non-goals (this phase)
- Field app sync API and the mobile app itself (separate designs; they reuse this
  service layer).
- Rerouting `Api.php` website endpoints (phase 2, small; specified in §9 so the
  service is built for it).
- Officer performance report (phase 2; the data model records everything it needs).
- Groups (menu inactive, `groups` table empty).
- Linking collateral records at the staging stage (collateral rows belong to an
  existing customer; done in the existing loan workflow after approval).
- CRB checks, mobile money, migration or clean-up of existing customer records.
- Follow-ups / sales pipeline stages (Chumasoft has them; not asked for).

Anti-goals (would be a failure even if it "works")
- Anything written to `individual_customers`, `corporate_customers`, `loan`,
  `payement_schedules` or `account` before approval.
- Approval creating a second customer for someone who already exists.
- Several different "convert" code paths with different rules (Chumasoft's mistake).
- Statuses that exist but nothing sets; links kept as text in notes.
- CRM actions missing from `activity_logger`, or reachable without `has_access()`.

## 3. Constraints

- CodeIgniter 3, existing conventions: controllers `Ucfirst_snake`, models
  `<Table>_model`, views under `application/views/<area>/`, pages rendered in PHP with
  `admin/header` + view + `admin/footer`, client-side DataTables (`<table
  id="data-table">`), flashdata + redirect after POST. Reference page:
  `application/controllers/Delete_loans.php`.
- Permissions: `has_access('<Controller>/<method>')` checked in each controller method;
  menu rows in `menu` / `menuitems`, granted to roles via `access`. Grants take effect
  at next login.
- Audit: `log_activity()` helper (`helpers/logger_helper.php`), never direct inserts.
- Schema changes ship as idempotent SQL in `database/` (pattern:
  `database/add_fixed_deposits_menu.sql`, `INSERT ... WHERE NOT EXISTS`), plus a
  deployment note in `docs/`.
- MySQL 8.4, InnoDB, utf8mb4. New tables snake_case, `id` primary keys, snake_case
  columns. Staging columns that mirror a live table keep the live column names
  (e.g. `Firstname`, `IDNumber`) so copying on approval is a direct mapping.
- CSRF is off globally; do not depend on it.
- Data quirks to respect:
  - Individuals store branch as `branches.Code`; corporates store `branches.id`.
    Staging stores `branch_id`; approval converts.
  - `corporate_customers.approval_status` allows only Approved / Not Approved /
    Rejected. The current API writes `'pending'` (saved as `''`). Approval must write
    a valid value.
  - `proofofidentity.IDType` enum differs from `get_form_options` id types. Staging
    uses the `proofofidentity` enum values.

## 4. Approaches considered

| | Approach | Trade-off | Decision |
|---|---|---|---|
| A | Normalised staging tables mirroring Fundit's forms | More tables; form changes touch two places. Clean data, easy duplicate checks and reports | **Chosen** |
| B | One flat lead table with the form as JSON | Fastest to build; duplicate checks, search, reports and validation get awkward | Rejected: undermines the clean-data promise |
| C | Keep live tables with a status flag | Cheapest | Rejected: is the problem the proposal describes |

Misheck chose A, noting some data (shareholders, documents, multiple applications)
is naturally one-to-many.

## 5. Data model

All new tables prefixed `crm_`.

**`crm_leads`** — one per applicant.
- `id`, `reference` (unique, `LD-YYMM-#####`), `client_ref` (unique, nullable; UUID
  made by the field app or website so retries never duplicate)
- `customer_type` enum(`individual`,`business`)
- `applicant_kind` enum(`new`,`existing`) — `existing` = repeat borrower; the lead
  points at the live customer and has no detail rows of its own
- `existing_individual_id` / `existing_corporate_id` — the live customer for an
  `existing` lead
- `source` enum(`website`,`field_app`,`staff`)
- `status` enum(`draft`,`submitted`,`sent_back`,`approved`,`rejected`,`deleted`)
- `branch_id` → `branches.id`, `officer_id` (field officer / owner),
  `created_by` (0 for website). All actor columns in this design (`officer_id`,
  `created_by`, `sent_back_by`, `decided_by`, `deleted_by`, `uploaded_by`,
  `actor_id`) hold the **employee id** that the session stores as `user_id`
  (`Auth.php` sets it from `users.Employee`), matching `loan.loan_added_by`.
- `linked_lead_id` / `linked_individual_id` — business registered by an individual
  (current API requires one)
- `completeness` tinyint (0-100), `missing_fields` JSON (keys, recomputed on every save)
- `duplicate_flags` JSON (recomputed on save and on review open)
- `latitude`, `longitude`, `captured_at` (field app), `device_id`
- `submitted_at`, `sent_back_at`, `sent_back_by`, `sent_back_reason`,
  `decided_at`, `decided_by`, `reject_reason`, `deleted_at`, `deleted_by`,
  `delete_reason`
- `converted_individual_id`, `converted_corporate_id`
- `created_at`, `updated_at`

**Live customer reference back to the CRM.** Add nullable `crm_lead_id` to
`individual_customers` and `corporate_customers`, set on approval. Any later request
from that customer (website, app or staff) is recognised as an existing customer, and
the CRM shows "Already a customer" with links both ways.

**`crm_lead_individuals`** — 1:1 with an individual lead. Columns mirror
`individual_customers` (Title, Firstname, Middlename, Lastname, Gender, DateOfBirth,
EmailAddress, PhoneNumber, marital, kinFullname, kinPhonenumber, kinEmailaddress,
AddressLine1-3, Country, Province, City, district, chiefta, village, plot_number,
ResidentialStatus, Profession, SourceOfIncome, GrossMonthlyIncome) plus
`proofofidentity` fields (IDType, IDNumber, IssueDate, ExpiryDate).

**`crm_lead_businesses`** — 1:1 with a business lead. Columns mirror
`corporate_customers` (EntityName, DateOfIncorporation, RegistrationNumber,
entity_type, category, nature_of_business, industry_sector, TaxIdentificationNumber,
street, city_town, province, postal_code, Country, phone_number, contact_email,
website, financial_year_end, casual_employees, permanent_employees,
key_management_info, business_info).

**`crm_lead_shareholders`** — many per business lead. Mirrors `shareholders`
(title, first_name, last_name, gender, nationality, phone_number, email_address,
full_address, idtype, idnumber) plus `percentage_value`.

**`crm_lead_bank_details`** — many per lead. Mirrors `bank_details`.

**`crm_lead_documents`** — many per lead (and optionally per application or
shareholder).
- `lead_id`, `application_id` (nullable), `shareholder_id` (nullable)
- `doc_type`: individual KYC (`id_front`, `id_back`, `photograph`, `signature`);
  business (`company_certificate`, `proof_physical_address`, `financial_statement`,
  `tax_id_doc`, `director_nrc_copies`, `articles_of_association`, `business_profile`,
  `pacra_printout`); shareholder `id_file`; loan support (`payslip`,
  `bank_statement`, `business_record`, `collateral_photo`, `other`)
- `file_path` (under `uploads/crm/<lead reference>/`), `original_name`, `mime`,
  `size`, `client_ref` (unique nullable, for resumable app uploads), `uploaded_by`,
  `created_at`
- Uploads restricted to images and PDF, size-capped.

**`crm_loan_applications`** — many per lead (normally one).
- `id`, `lead_id`, `reference` (`LA-YYMM-#####`), `client_ref` (unique nullable)
- Loan fields mirroring what `Loan/create_act` and `Api::apply_loan` take:
  `loan_product_id`, `amount`, `months`, `interest`, `currency`, `loan_date`,
  `narration` (purpose), `processing_fee`, `off_taker`, and appraisal text fields
  (`previous_facilities`, `past_loans_comment`, `security_notes`,
  `bank_statement_notes`, `about_transaction`, `risk_analysis`)
- `status` enum(`draft`,`submitted`,`sent_back`,`approved`,`rejected`,`deleted`) —
  follows the lead (see §6)
- `converted_loan_id` → `loan.loan_id`
- `created_at`, `updated_at`

**`crm_loan_application_statements`** — monthly bank statement lines (`month`,
`year`, `credit`, `debit`), mirroring `bank_statements`.

**`crm_lead_events`** — the lead's own history, shown on the review screen and
returned to the field app.
- `lead_id`, `application_id` (nullable), `action` (`created`, `saved`, `submitted`,
  `sent_back`, `resubmitted`, `approved`, `rejected`, `deleted`, `document_added`),
  `from_status`, `to_status`, `comment`, `actor_type` (`staff`,`officer`,`website`),
  `actor_id`, `created_at`
- Every event is also written with `log_activity()` under category `crm_<action>`.

## 6. Lifecycle

```
draft ──submit──▶ submitted ──approve──▶ approved
  ▲                  │ ├────reject────▶ rejected
  │                  │ └────delete────▶ deleted   (also allowed from draft)
  └────send back─────┘
     (sent_back; edit, then resubmit → submitted)
```

- **Draft**: created on first save. Any section can be saved at any time. Completeness
  recalculated on each save. Shown on **Leads**.
- **Existing-customer leads** follow the same lifecycle. Completeness covers only the
  loan application (the live record is the customer data). A new loan request for a
  customer who already has an open (draft/submitted/sent back) CRM application is
  added to that same lead rather than creating another.
- **Submit**: allowed only when completeness is 100% and the lead has at least one
  loan application. The lead and its draft application(s) become `submitted` together.
  Moves to **Loan Applications**.
- **Sent back**: reviewer comment required. Lead and its applications return to
  editable; shown on **Leads** with the comment as a banner. The field app receives
  the comment on next sync. Resubmit returns to `submitted`.
- **Reject**: reason required. Final. Counted as rejected for the officer.
- **Delete**: reason required. Soft delete (`deleted`), hidden from all lists, kept
  for audit (consistent with the recent audited soft deletion of loans). Allowed on
  draft and submitted.
- **Approve**: see §7. Final.
- Only `draft` and `sent_back` are editable. Every transition is a guarded update
  (`WHERE status = <expected>`), so two reviewers cannot both act.

## 7. Approval (the one conversion path)

`Crm_service::approve($lead_id, $reviewer_id, $options)` — used by every caller.

1. Lock the lead (`SELECT ... FOR UPDATE`); require `status = submitted`.
   - **Existing-customer lead**: skip steps 2 and the customer inserts in 3; go
     straight to creating the loan(s) against `existing_*_id`.
   - **Business lead with `linked_lead_id`**: blocked until that individual lead is
     approved (the business needs a real `linked_individual_id`). The linked
     individual lead cannot be deleted or rejected while the business lead is open
     without the reviewer confirming the business lead is unlinked.
2. Duplicate check:
   - **Blocking**: `proofofidentity.IDNumber` (normalised) for individuals;
     `RegistrationNumber` or `TaxIdentificationNumber` for businesses.
   - **Warning only**: matching phone number or email (families share phones).
   - On a blocking match the reviewer chooses **use existing customer** or
     **override — not the same person** (reason required, logged) or rejects. On a
     warning they may proceed. Approval never silently creates a second customer.
   - **Use existing customer**: the live record is never overwritten; only fields
     that are empty on the live record are filled from the lead, and each filled field
     is logged. If the live customer is `Not Approved`, CRM approval approves it (the
     CRM review *is* the approval). A `Rejected` live customer blocks and the reviewer
     must reject the lead.
3. In one DB transaction:
   - Individual: insert `individual_customers` (`approval_status='Approved'`,
     `added_by` = the lead's `officer_id` (0 for website leads),
     `registered_as_sales_agent` set when the officer is a Sales Agent, `crm_lead_id`,
     branch converted to `Code`), `proofofidentity`
     (documents copied), `account` (Active), `bank_details`.
   - Business: insert `corporate_customers` (`approval_status='Approved'`),
     `shareholders` + `corporate_shareholders`, document columns and `file_library`
     entries as `Corporate_customers::create_act` does today.
   - Copy remaining documents into `file_library` against the new customer.
   - For each submitted application: call `Loan_model::add_loan` (customer_type
     `individual` / `institution`, `loan_added_by` = the lead's `officer_id`, so
     existing officer and sales-agent reports credit the capturing officer), status
     `INITIATED`, so it enters the existing
     recommend → approve → sign → disburse workflow. Copy statements into
     `bank_statements`, loan documents into the loan's files.
   - Set lead `approved`, application(s) `approved` with `converted_loan_id`, lead
     `converted_*_id`, `decided_at/by`; write events and `log_activity`.
4. Notifications to the applicant after commit: email when there is one, otherwise
   SMS/WhatsApp through the existing messaging integration.

The existing per-customer approval (`individual_customers/approve`) is bypassed for
CRM-approved customers: the CRM review *is* the approval.

## 8. Back-office pages

A new sidebar group **CRM** (`menu` row) with items (`menuitems`):

| Item | Method (permission key) | Shown in menu |
|---|---|---|
| Leads | `Crm_leads/index` | yes |
| Loan Applications | `Crm_applications/index` | yes |
| New / edit lead | `Crm_leads/edit` | no |
| Approve | `Crm_applications/approve` | no |
| Send back | `Crm_applications/send_back` | no |
| Reject | `Crm_applications/reject` | no |
| Delete | `Crm_applications/delete` | no |

**Leads** (`Crm_leads/index`): draft and sent-back leads.
- Filters: type, source, branch, officer, date range, status.
- Columns: Reference, Name (person or entity), Type, Source, Officer, Branch,
  Completeness (bar + missing count), Status (Sent back shown with comment tooltip),
  Last updated.
- Buttons: **New individual lead**, **New business lead**, **Loan for existing
  customer** (search the live customers the user may see, then capture only the loan
  application).
- Existing-customer leads show an "Already a customer" badge linking to the live
  record.
- Lead form (`Crm_leads/edit/<id>`): Fundit's existing individual or corporate form
  sections, laid out as steps (Personal / Contacts & address / Employment / Next of
  kin / Bank / KYC & documents — or for business: Entity / Address & contacts /
  Shareholders / Documents), then **Loan application**, then **Review & submit**.
  Every step has **Save draft**; the lead can be closed and resumed. Missing required
  fields are listed on the review step; Submit is disabled until complete.

**Loan Applications** (`Crm_applications/index`): tabs with counts — Pending review
(submitted), Approved, Rejected, Sent back, All.
- Filters: type, source, branch, officer, product, date range.
- Columns: Application ref, Applicant, Type, Product, Amount, Months, Source,
  Officer, Submitted, Duplicate flag, Completeness.

**Review screen** (`Crm_applications/view/<id>`): one page with
- applicant details, KYC documents and photos (thumbnails, open full), GPS location
  (map link), next of kin, bank details, shareholders
- loan application(s) with statements and supporting documents
- duplicate panel (matching customers and open leads, with links)
- history (`crm_lead_events`)
- action buttons per permission: Approve (with duplicate choice when flagged),
  Send back (comment), Reject (reason), Delete (reason).

For an existing-customer lead the review screen shows the live customer read-only
with an "Already a customer" banner, and the reviewer works only on the loan
application.

**Who sees what.** Field officers are the existing **Sales Agent** role. A Sales Agent
sees and edits only leads where `officer_id` or `created_by` is themselves, and can
only start an existing-customer lead for customers they already track (reuse
`Sales_agent_customers_model::can_track` / `restrict_customers`). The same scoping
applies to both lists, the edit and review screens, every action, and later the
sync API. Other staff with the menu permissions see all leads, as they see all
customers today. Nobody can approve a lead they created or captured (same "no
self-approval" spirit as the loan workflow).

Staff-created leads have `source = staff` and go through the same lifecycle.

## 9. Service layer and intake (built now, used by phases 2-3)

`application/libraries/Crm_service.php` (or `Crm_model` with service methods) owns
all rules: `save_lead`, `save_application`, `add_document`, `submit`, `send_back`,
`reject`, `delete`, `approve`, `completeness`, `duplicates`. Admin controllers call
it; later:

- **Phase 2 — website**: `Api::register_customer` and `register_business` create
  website leads (`source=website`) via the service instead of writing customer
  tables; `apply_loan` / `apply_corporate_loan` for not-yet-approved applicants
  attach applications to the lead and submit. Response shapes kept compatible with
  the React site where possible.
- **Phase 3 — field app sync API**: authenticated (officer token, revocable per
  device) endpoints for leads, applications, documents and pulling sent-back records
  with comments. Separate design.

## 10. Completeness rules

Required fields come from Fundit's current admin rules, kept in one config array
(`application/config/crm.php`) so they are easy to change:
- Individual: Title, Firstname, Lastname, Gender, DateOfBirth, PhoneNumber, Province,
  City, Profession, SourceOfIncome, GrossMonthlyIncome, Branch, IDType, IDNumber,
  documents `id_front`, `photograph`. Email is optional in the CRM (many field
  applicants have none), although the admin form requires it today; the builder
  confirms that the existing customer edit and notification code tolerates a blank
  `EmailAddress`.
- Business: EntityName, DateOfIncorporation, TaxIdentificationNumber, Country, Branch,
  contact_email, phone_number, at least one shareholder, document
  `company_certificate`.
- Loan application: product, amount, months, interest within product limits,
  currency, loan_date.

`completeness` = satisfied / total; `missing_fields` lists the rest with labels.

## 11. Deliverables for this phase

1. `database/crm_gateway.sql` — tables, CRM menu group and items (idempotent).
2. `Crm_service` + models.
3. `Crm_leads` and `Crm_applications` controllers and views.
4. `application/config/crm.php` — completeness rules, reference formats, upload limits.
5. `docs/crm-gateway-deployment.md`.

## 12. Left to the builder

- Exact view markup and step navigation, following existing admin styling.
- Reference number generation mechanics (must be unique under concurrency).
- File naming within `uploads/crm/<ref>/`.
- Whether the service is a library or model methods.
- Index choices.

## 13. Decisions log

Decided by Misheck
- Approach A (normalised staging tables).
- Repeat borrowers go through the CRM as existing-customer leads; converted customers
  carry a reference back to the CRM; the CRM shows them as already converted and only
  the loan application is reviewed.
- Field officers are Sales Agents and see only their own data.

Designer's calls (check while reading)
- Actor columns store employee id (session `user_id`); the capturing officer is
  credited as `added_by` / `loan_added_by`.
- ID / registration number blocks; phone and email only warn; override with reason.
- "Use existing customer" fills only empty live fields; a Not Approved live customer
  is approved by CRM approval; a Rejected one blocks.
- A business lead waits for its linked individual lead to be approved.
- Email optional; notify by SMS/WhatsApp when there is no email.
- Approved loans enter the workflow at `INITIATED`.
- Soft delete, not hard delete.
- Submission requires at least one loan application.
- Non-Sales-Agent staff see all leads.
