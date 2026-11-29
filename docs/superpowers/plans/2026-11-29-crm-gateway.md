# CRM Gateway (Leads and Loan Applications) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a CRM staging layer to the Fundit admin: Leads (drafts, save and continue later) and Loan Applications (submitted, reviewed), where only an approved record becomes a customer and loan.

**Architecture:** New normalised `crm_*` tables mirror Fundit's current individual, corporate and loan forms. All rules live in five CRM models (lead, application, document, workflow, duplicates) plus one approval model that is the only path into `individual_customers` / `corporate_customers` / `Loan_model::add_loan`. Two admin controllers (`Crm_leads`, `Crm_applications`) render PHP views in the existing admin template behind `has_access()`.

**Tech Stack:** CodeIgniter 3, PHP 8.3 (WAMP `C:\wamp64\bin\php\php8.3.28\php.exe`), MySQL 8.4, client-side DataTables, plain-PHP regression tests in `tests/`.

**Spec:** `docs/superpowers/specs/2026-11-29-crm-gateway-design.md` — read it first; sections are cited as §N.

## Global Constraints

- Nothing is written to `individual_customers`, `corporate_customers`, `proofofidentity`, `account`, `bank_details`, `shareholders`, `corporate_shareholders`, `loan`, `payement_schedules` before approval, and only `Crm_approval_model::approve` writes them.
- Every actor column holds the employee id from `$this->session->userdata('user_id')`.
- Statuses exactly: lead and application `draft`, `submitted`, `sent_back`, `approved`, `rejected`, `deleted`. `applicant_kind` `new` | `existing`. `source` `website` | `field_app` | `staff`. `customer_type` `individual` | `business`.
- Only `draft` and `sent_back` are editable. Every transition is a guarded update (`WHERE status IN (...)`, then `affected_rows() === 1`).
- References: leads `LD-YYMM-#####`, applications `LA-YYMM-#####`, unique under concurrency.
- Every event is written to `crm_lead_events` and to `log_activity()` (category `crm_<action>`); never insert `activity_logger` directly. An audit failure rolls the action back.
- Sales Agents (`Sales_agent_customers_model::is_sales_agent()`) see and act only on leads where `officer_id` or `created_by` equals their user id. Nobody approves a lead they created or captured.
- Uploads: images (jpeg, png) and PDF only; max size from `config/crm.php` (`crm_upload_max_kb` = 5120); stored under `uploads/crm/<lead reference>/`; DB stores the path relative to `uploads/` (e.g. `crm/LD-2611-00001/id_front_ab12.jpg`), because existing views render `base_url('uploads/').$file`.
- Schema ships as idempotent SQL in `database/crm_gateway.sql`; no role is granted access automatically.
- Follow existing conventions: models `<Name>_model` extending `CI_Model`, controllers `Ucfirst_snake`, views under `application/views/crm/`, `admin/header` + view + `admin/footer`, `<table id="data-table">`, flashdata + redirect after POST, `$esc` escaping in views (see `application/views/loan/delete_loans.php`).
- Domain errors throw `Crm_rule_exception` (Task 2); controllers catch it and show its message via flashdata.

## Review Focus

1. **Double click / two reviewers acting at once** — the second approve/send back/reject must fail with a clear message and create nothing. Test in Task 5 and Task 7.
2. **Field-app or website retry with the same `client_ref`** — returns the existing lead/application/document; never a second row. Test in Task 2, 3, 4.
3. **A Sales Agent typing another agent's lead id into the URL** — denied on view, edit, upload and every action. Test in Task 2 and Task 9.
4. **Approval failing midway** (e.g. `add_loan` returns `"Invalid loan product."`, audit insert fails) — full rollback: no customer row, no loan, lead still `submitted`. Test in Task 7.
5. **The same person entered with different formatting** — phone `0977 123 456` vs `+260977123456` warns; ID `123456/10/1` vs `123456101` blocks. Test in Task 6.

---

### Task 1: Test database and schema SQL

**Files:**
- Create: `database/crm_gateway.sql`
- Create: `tests/crm-schema-regression.php`

**Interfaces:**
- Produces: tables `crm_leads`, `crm_lead_individuals`, `crm_lead_businesses`, `crm_lead_shareholders`, `crm_lead_bank_details`, `crm_lead_documents`, `crm_loan_applications`, `crm_loan_application_statements`, `crm_lead_events`, `crm_sequences`; column `crm_lead_id INT NULL` on `individual_customers` and `corporate_customers`; menu group "CRM" with menuitems `Crm_leads/index` (Leads, show_menu Yes, sortt 1), `Crm_applications/index` (Loan Applications, Yes, 2), `Crm_leads/edit` (No), `Crm_applications/approve` (No), `Crm_applications/send_back` (No), `Crm_applications/reject` (No), `Crm_applications/delete` (No).

- [ ] **Step 1: Create the empty test database the existing tests expect**

Run: `C:\wamp64\bin\mysql\mysql8.4.*\bin\mysql.exe -uroot -e "CREATE DATABASE IF NOT EXISTS fundit_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`
Then: `C:\wamp64\bin\php\php8.3.28\php.exe tests/loan-delete-regression.php`
Expected: ends with `Undisbursed loan deletion, ... passed.`

- [ ] **Step 2: Write the failing test** `tests/crm-schema-regression.php`

Bootstrap like `tests/loan-delete-regression.php` (require `fixed-deposit-number-regression.php` inside `ob_start/ob_end_clean`). Using a random table prefix (as the menu test there does) and `finally` drop:
- create minimal `<p>_individual_customers (id INT PRIMARY KEY)`, `<p>_corporate_customers (id INT PRIMARY KEY)`, `<p>_menu (id INT AUTO_INCREMENT PRIMARY KEY,label VARCHAR(100),icon VARCHAR(50),parent INT,sort INT,active INT,roll INT NULL,type VARCHAR(20),link VARCHAR(100) NULL,menu_type_id INT)`, `<p>_menuitems (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,method VARCHAR(100),label VARCHAR(100),sortt INT,show_menu VARCHAR(10))`;
- rewrite table names in the SQL file with `preg_replace('/\b(crm_[a-z_]+|individual_customers|corporate_customers|menu|menuitems)\b/', $p.'_$1', $sql)`, split on `;\s*\n`, run every statement **twice**;
- assert: `check_sales(count($menuitems)===7, 'CRM menu items added once')`; `check_sales($leads_menu->show_menu==='Yes' && $edit_menu->show_menu==='No', ...)`; `check_sales(count(CRM menu rows)===1, ...)`; `check_sales(column crm_lead_id exists on both customer tables, ...)`; insert two `crm_leads` rows with the same `client_ref` → second throws (unique); insert a `crm_leads` row with `status='pending'` → throws (enum, run `SET SESSION sql_mode='STRICT_ALL_TABLES'` first).

- [ ] **Step 3: Run it, expect FAIL** (`file_get_contents` of missing SQL file)

Run: `C:\wamp64\bin\php\php8.3.28\php.exe tests/crm-schema-regression.php`

- [ ] **Step 4: Write `database/crm_gateway.sql`**

Columns exactly as spec §5 (use `CREATE TABLE IF NOT EXISTS`, InnoDB, utf8mb4). Additions the spec leaves to the builder, decided here:
- `crm_sequences (name VARCHAR(20) PRIMARY KEY, period CHAR(4), last_value INT)` — reference counters (Task 2).
- Unique keys: `crm_leads.reference`, `crm_leads.client_ref`, `crm_loan_applications.reference`, `crm_loan_applications.client_ref`, `crm_lead_documents.client_ref`, `crm_lead_individuals.lead_id`, `crm_lead_businesses.lead_id`.
- Indexes: `crm_leads (status, officer_id)`, `crm_leads (status, branch_id)`, `crm_lead_individuals (IDNumber)`, `crm_lead_individuals (PhoneNumber)`, `crm_lead_businesses (RegistrationNumber)`, `crm_loan_applications (lead_id, status)`, `crm_lead_events (lead_id)`.
- `crm_lead_id`: add with `ALTER TABLE ... ADD COLUMN` guarded by an `information_schema` check inside a prepared statement (MySQL 8.4 has no `ADD COLUMN IF NOT EXISTS`).
- Menu: `INSERT INTO menu (...) SELECT 'CRM','fas fa-user-check',0,45,1,NULL,'dropdown',NULL,1 WHERE NOT EXISTS (SELECT 1 FROM menu WHERE label='CRM' AND menu_type_id=1)`, then each menuitem with `WHERE NOT EXISTS (... LOWER(method)=...)` and `mid=(SELECT id FROM menu WHERE label='CRM' AND menu_type_id=1 LIMIT 1)`. Header comment: grant through Access/give_menu; no automatic grants.

- [ ] **Step 5: Run the test, expect PASS**; then apply to the local DB: `mysql -uroot live_fundit < database/crm_gateway.sql` and confirm the CRM group appears for a granted role after re-login.

- [ ] **Step 6: Commit** — `feat(crm): staging schema and CRM menu`

---

### Task 2: Config, rule exception, lead model (create, save, scope, completeness)

**Files:**
- Create: `application/config/crm.php`
- Create: `application/libraries/Crm_rule_exception.php`
- Create: `application/models/Crm_lead_model.php`
- Test: `tests/crm-leads-regression.php`

**Interfaces:**
- Produces:
  - `class Crm_rule_exception extends RuntimeException { public array $details; __construct(string $message, array $details = []) }`
  - `config/crm.php`: `$config['crm_required']['individual']`, `['business']`, `['application']` (field key => label, per spec §10; documents as `doc:id_front`, `doc:photograph`, `doc:company_certificate`; business also `shareholders:1`); `$config['crm_upload_max_kb'] = 5120`; `$config['crm_upload_types'] = ['image/jpeg','image/png','application/pdf']`.
  - `Crm_lead_model::create_lead(array $lead, array $details, int $actor_id): int` — `$lead` keys: `customer_type`, `applicant_kind` (default `new`), `source`, `branch_id`, `officer_id` (default `$actor_id`), optional `client_ref`, `existing_individual_id`, `existing_corporate_id`, `linked_lead_id`, `latitude`, `longitude`, `captured_at`, `device_id`. Same `client_ref` already stored → returns that id, writes nothing. `existing` kind requires the matching `existing_*_id` to be an existing customer the actor may see. Writes the detail row (none for `existing`), event `created`, completeness.
  - `Crm_lead_model::save_details(int $lead_id, array $details, int $actor_id): void` — only listed columns of the type's detail table are accepted; event `saved`.
  - `Crm_lead_model::save_shareholders(int $lead_id, array $rows, int $actor_id): void` and `save_bank_details(int $lead_id, array $rows, int $actor_id): void` — replace all rows.
  - `Crm_lead_model::get(int $lead_id): ?object` — the lead with `->details`, `->shareholders`, `->bank_details`, `->documents`, `->applications` (each with `->statements`), `->events`, and for `existing` leads `->customer` (the live row). Returns null when not visible to the current user.
  - `Crm_lead_model::list_leads(array $filters): array` — statuses `draft`,`sent_back`; filters `customer_type`, `source`, `branch_id`, `officer_id`, `status`, `date_from`, `date_to`; scope applied.
  - `Crm_lead_model::can_access(object $lead): bool`, `assert_editable(object $lead): void` (throws `Crm_rule_exception('This lead can no longer be edited.')`).
  - `Crm_lead_model::refresh_completeness(int $lead_id): array` → `['completeness'=>int,'missing'=>[key=>label]]`, stored on the lead.
  - `Crm_lead_model::next_reference(string $prefix): string` — `LD`/`LA`, increments `crm_sequences` with `SELECT ... FOR UPDATE` in a transaction; period resets monthly.
- Consumes: `Sales_agent_customers_model::is_sales_agent()`; `log_activity()`.

- [ ] **Step 1: Write the failing test** `tests/crm-leads-regression.php`

Bootstrap as Task 1, create the `crm_*` tables from `database/crm_gateway.sql` as TEMPORARY (rewrite `CREATE TABLE IF NOT EXISTS` → `CREATE TEMPORARY TABLE`, skip ALTER/menu statements), plus temporary `individual_customers (id, Firstname, Lastname, PhoneNumber, approval_status, added_by)`, `activity_logger`. Stub `log_activity` as Task 1's reference test does, session `userdata('user_id')` from `$GLOBALS['uid']`, and `Sales_agent_customers_model` with `is_sales_agent()` returning `$GLOBALS['agent']`. Assertions:
- `next_reference('LD')` twice → `LD-<yymm>-00001`, `LD-<yymm>-00002`.
- create individual lead with `client_ref='abc'` → status `draft`, reference matches `/^LD-\d{4}-\d{5}$/`, one event `created`, one `activity_logger` row category `crm_created`.
- create again with `client_ref='abc'` → same id, `crm_leads` count 1.
- completeness for a lead with only Firstname → `< 100`, `missing` contains `Lastname` and `doc:id_front`.
- `save_details` with key `approval_status` → ignored (not a detail column), no error.
- agent 5 creates a lead; `$uid=6, $agent=true` → `get()` returns null, `list_leads([])` excludes it; `$uid=6, $agent=false` → visible.
- `existing` lead for customer id 1 → no `crm_lead_individuals` row, `get()->customer->Firstname` set; for missing customer id 99 → throws `Crm_rule_exception`.
- `assert_editable` on a lead manually set to `submitted` → throws.
- audit failure (`$audit_fail=true`) on `create_lead` → throws and `crm_leads` count unchanged.

- [ ] **Step 2: Run, expect FAIL** — `php tests/crm-leads-regression.php` (model file missing).
- [ ] **Step 3: Implement** the files above. Writes for one call happen inside `trans_begin`/`trans_commit`, rolled back when `log_activity` returns false.
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): lead model with scoping, completeness and references`

---

### Task 3: Documents

**Files:**
- Create: `application/models/Crm_document_model.php`
- Test: `tests/crm-documents-regression.php`

**Interfaces:**
- Consumes: `Crm_lead_model::get`, `assert_editable`, `refresh_completeness`.
- Produces: `Crm_document_model::add(int $lead_id, string $doc_type, array $file, array $opts, int $actor_id): int` — `$file` is one `$_FILES` entry (`name`, `type`, `tmp_name`, `size`, `error`); `$opts` keys `application_id`, `shareholder_id`, `client_ref` (all optional). Allowed `doc_type` values exactly as spec §5. MIME checked with `finfo` on the file, not the client `type`. Same `client_ref` → returns existing id. Writes event `document_added`, refreshes completeness. `protected function move_file(string $tmp, string $dest): bool` wraps `move_uploaded_file` (tests override it with `rename`/`copy`).
- `Crm_document_model::for_lead(int $lead_id): array`.

- [ ] **Step 1: Failing test** — fixture JPEG written to a temp file; anonymous subclass overrides `move_file`. Assert: valid jpeg `id_front` stored, `file_path` starts with `crm/LD-` and the file exists under `uploads/crm/<ref>/`; completeness loses `doc:id_front`; a `.php` file renamed `.jpg` → throws `Crm_rule_exception`; size over 5120 KB → throws; `doc_type='selfie'` → throws; same `client_ref` twice → one row; upload to a `submitted` lead → throws. Clean up created files in `finally`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** File name: `<doc_type>_<random hex 8>.<ext from mime>`; create the folder with `0755`.
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): lead documents with type and size checks`

---

### Task 4: Loan applications

**Files:**
- Create: `application/models/Crm_application_model.php`
- Test: `tests/crm-applications-regression.php`

**Interfaces:**
- Consumes: Task 2 model.
- Produces:
  - `Crm_application_model::save_application(int $lead_id, array $data, ?int $application_id, int $actor_id): int` — fields per spec §5; new applications get `LA-` reference and status `draft`; `client_ref` retry → existing id; validates `amount` and `interest` within the product's limits using the same columns `Api::apply_loan` checks (`Api.php` ~1332-1430). Refreshes lead completeness.
  - `Crm_application_model::save_statements(int $application_id, array $rows, int $actor_id): void` — replace; rows `month`, `year`, `credit`, `debit`.
  - `Crm_application_model::list_applications(array $filters): array` — joins lead (name from details or live customer), filters `status` (default `submitted`), `customer_type`, `source`, `branch_id`, `officer_id`, `loan_product_id`, `date_from`, `date_to`; scope applied; each row has `duplicate_flag` (bool from `crm_leads.duplicate_flags`).
  - `Crm_application_model::counts_by_status(array $filters): array` — `['submitted'=>n,'approved'=>n,'rejected'=>n,'sent_back'=>n,'all'=>n]`.
  - `Crm_application_model::attach_for_existing_customer(string $customer_type, int $customer_id, array $data, array $lead, int $actor_id): int` — returns the lead id: reuses the customer's open (`draft`/`submitted`/`sent_back`) existing-kind lead if one exists, otherwise creates an `existing` lead; then saves the application.
- [ ] **Step 1: Failing test** — temporary `loan_products` with min/max columns as the real table. Assert: reference format `LA-`; amount above product max → throws; retry `client_ref` → one row; `attach_for_existing_customer` twice for customer 1 → same lead id, two applications; `counts_by_status` correct after setting one application `submitted`; Sales Agent scope hides another agent's applications; saving an application on a `submitted` lead → throws.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): loan applications on leads`

---

### Task 5: Workflow transitions (submit, send back, reject, delete)

**Files:**
- Create: `application/models/Crm_workflow_model.php`
- Test: `tests/crm-workflow-regression.php`

**Interfaces:**
- Consumes: Tasks 2 and 4.
- Produces:
  - `Crm_workflow_model::submit(int $lead_id, int $actor_id, string $actor_type = 'staff'): void` — requires completeness 100 and ≥1 non-deleted application; otherwise `Crm_rule_exception('Complete the missing items before submitting.', ['missing'=>...])`. Lead and its `draft`/`sent_back` applications → `submitted`; sets `submitted_at`; event `submitted` (or `resubmitted` when coming from `sent_back`).
  - `send_back(int $lead_id, string $comment, int $actor_id): void` — from `submitted`; comment required (trimmed, non-empty); applications back to `sent_back`; sets `sent_back_*`.
  - `reject(int $lead_id, string $reason, int $actor_id): void` — from `submitted`; reason required; applications `rejected`; `decided_*`, `reject_reason`. Blocked when an open business lead has `linked_lead_id` = this lead (message names that lead's reference) unless `$unlink_confirmed` — signature: `reject(int $lead_id, string $reason, int $actor_id, bool $unlink_confirmed = false)`. Same rule and parameter on `delete`.
  - `delete(int $lead_id, string $reason, int $actor_id, bool $unlink_confirmed = false): void` — from `draft`, `sent_back` or `submitted`; soft; `deleted_*`.
  - `record_event(int $lead_id, string $action, ?string $from, ?string $to, ?string $comment, string $actor_type, int $actor_id, ?int $application_id = null): void` — `crm_lead_events` + `log_activity(['user_id'=>$actor_id,'activity'=>..., 'activity_cate'=>'crm_'.$action,'old_data'=>json,'new_data'=>json])`; returns false/throws so callers roll back.
  - Move `Crm_lead_model`'s event writing onto `record_event` (refactor in this task; Task 2 tests must still pass).
- [ ] **Step 1: Failing test.** Assert: submit incomplete → throws with `missing` details, status still `draft`; complete lead submit → lead and application `submitted`; second `submit` → throws "already"; `send_back` with blank comment → throws; `send_back` → `sent_back`, comment stored, event row; resubmit → event `resubmitted`; `reject` twice → second throws and only one `rejected` event (**Review Focus 1**: simulate the race by calling `reject` after setting status to `approved` directly → throws, nothing changed); delete hides the lead from `list_leads` and `list_applications` but row remains; reject an individual lead linked by an open business lead → throws without confirmation, succeeds with `true` and clears the business `linked_lead_id`; audit failure rolls back a send back.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run Tasks 2–5 tests, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): submit, send back, reject and delete`

---

### Task 6: Duplicate detection

**Files:**
- Create: `application/models/Crm_duplicates_model.php`
- Test: `tests/crm-duplicates-regression.php`

**Interfaces:**
- Produces:
  - `Crm_duplicates_model::normalise_phone(string $phone): string` — digits only; drop leading `260`; drop one leading `0`; result is the last 9 digits.
  - `Crm_duplicates_model::normalise_id(string $id): string` — uppercase, strip everything not A–Z/0–9.
  - `Crm_duplicates_model::find(int $lead_id): array` → `['blocking'=>[...], 'warnings'=>[...], 'open_leads'=>[...]]`; each item `(object)['customer_type','customer_id','name','match_on','approval_status']` (open leads: `lead_id`, `reference`, `name`, `match_on`). Blocking: individual `proofofidentity.IDNumber`; business `RegistrationNumber` or `TaxIdentificationNumber`. Warnings: phone or email on live customers. Open leads: other non-deleted, non-final leads matching any of these. Compares normalised values (normalise in PHP over a candidate query narrowed by the last 6 digits / `LIKE`, since the live columns are not normalised).
  - `Crm_duplicates_model::refresh(int $lead_id): array` — runs `find`, stores JSON in `crm_leads.duplicate_flags`, returns it.
  - Called from `Crm_lead_model::save_details` (via `refresh`) — wire it in this task.
- [ ] **Step 1: Failing test** (**Review Focus 5**). Temporary `individual_customers`, `proofofidentity (ClientId, IDNumber)`, `corporate_customers`. Assert: `normalise_phone('0977 123 456')===normalise_phone('+260977123456')==='977123456'`; lead ID `123456/10/1` vs customer `123456101` → one blocking; same phone only → zero blocking, one warning; business with matching TIN → blocking; another draft lead with the same ID → listed in `open_leads`; an `existing` lead → all empty.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): duplicate detection on ID, registration and phone`

---

### Task 7: Approval — the one conversion path

**Files:**
- Create: `application/models/Crm_approval_model.php`
- Test: `tests/crm-approval-regression.php`

**Interfaces:**
- Consumes: Tasks 2–6; `Loan_model::add_loan($loan_number, $lamount, $lmonths, $interest, $product_id, $ldate, $loan_customer, $customer_type, $worthness_file, $narration, $added_by, $method, $fee_amount, $currency, $offtaker, $processing_fee, $appraisal_data = array())` (`Loan_model.php:644`), which returns `['loan_id'=>…,'loan_number'=>…]` or the string `"Invalid loan product."`.
- Produces: `Crm_approval_model::approve(int $lead_id, int $reviewer_id, array $options = []): array` → `['customer_type'=>'individual'|'corporate','customer_id'=>int,'loan_ids'=>int[]]`. `$options`: `use_existing_customer_id` (?int), `override_reason` (?string). Throws `Crm_rule_exception` for every refusal below; on any exception the transaction is rolled back.

Rules, in order (spec §7):
1. `SELECT ... FOR UPDATE` the lead; status must be `submitted`.
2. Reviewer may not be `created_by` or `officer_id` → "You cannot approve a lead you captured."
3. Business with `linked_lead_id` whose lead is not `approved` → refuse, naming it. Approved → `linked_individual_id` = that lead's `converted_individual_id`.
4. `new` kind: `Crm_duplicates_model::find`. Blocking matches require `use_existing_customer_id` (must be one of the blocking ids) or non-empty `override_reason`; otherwise refuse with `details['duplicates']`. A matched customer with `approval_status='Rejected'` → refuse.
5. Customer:
   - `existing` kind → use `existing_*_id`.
   - `use_existing_customer_id` → fill only empty columns on the live row from the lead (log each filled field in the event's `new_data`); `Not Approved` → `Approved` (also set its `account` to `Active` as `Individual_customers::approval_action` does).
   - otherwise insert, mirroring `Individual_customers::create_action` (`Individual_customers.php:796`) / `Corporate_customers::create_act` (`Corporate_customers.php:915`) for which rows and columns, with: `approval_status='Approved'`, `added_by=$lead->officer_id` (0 for website), `registered_as_sales_agent` per officer role, `crm_lead_id`, individual `Branch` = `branches.Code` of `branch_id`, corporate `Branch` = `branch_id`; `proofofidentity` with document paths for `id_front`, `Id_back`, `photograph`, `signature`; `account` Active; `bank_details`; shareholders + `corporate_shareholders`; corporate document columns from matching `doc_type`s; all other documents into `file_library` against the customer (columns as `Customer_documents_model` writes them).
6. For each `submitted` application: `add_loan(...)` with `$added_by=$lead->officer_id`, `customer_type` `individual` / `institution`, appraisal fields as `Loan::create_act` builds `$appraisal_data` (`Loan.php` ~800-826); a non-array result → refuse with that message; set `loan.loan_status='INITIATED'` explicitly; copy statements to `bank_statements` and application documents to the loan's files as `Loan::create_act` does.
7. Lead → `approved`, `decided_*`, `converted_*_id`; applications → `approved`, `converted_loan_id`; event `approved` with `{customer_id, loan_ids, used_existing, override_reason}`.
8. After commit: notify — email if `EmailAddress`/`contact_email` present, else `send_sms()` (`helpers/sms_helper.php`); a notification failure never undoes approval.

- [ ] **Step 1: Failing test** with temporary versions of every table touched (columns only as needed) and a stub `Loan_model` whose `add_loan` returns `['loan_id'=>500,'loan_number'=>'TL0001/26']` or, when `$GLOBALS['loan_fail']`, `"Invalid loan product."`. Assert:
  - complete new individual lead approved → one `individual_customers` row `Approved`, `added_by` = officer, `crm_lead_id` set, `proofofidentity.photograph` starts `crm/`; lead `approved`; application `converted_loan_id=500`.
  - reviewer = officer → throws, nothing written.
  - blocking duplicate without option → throws with `details['duplicates']`; with `use_existing_customer_id` → no new customer, a blank live `Profession` filled, a non-blank live `PhoneNumber` unchanged, `Not Approved` became `Approved`; with `override_reason` → new customer created and reason in the event.
  - matched customer `Rejected` → throws.
  - `existing` lead → no customer insert, loan for the existing id.
  - business lead with unapproved linked lead → throws.
  - **Review Focus 4**: `$loan_fail=true` → throws, `individual_customers` count unchanged, lead still `submitted`; audit failure → same.
  - **Review Focus 1**: approve twice → second throws, one customer.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run all `tests/crm-*.php`, expect PASS.**
- [ ] **Step 5: Commit** — `feat(crm): single approval path into customers and loans`

---

### Task 8: Leads pages

**Files:**
- Create: `application/controllers/Crm_leads.php`
- Create: `application/views/crm/leads_list.php`, `application/views/crm/lead_form.php` (step wrapper), `application/views/crm/partials/individual_steps.php`, `business_steps.php`, `application_step.php`, `review_submit_step.php`, `existing_customer_search.php`
- Test: `tests/crm-leads-pages-regression.php`

**Interfaces:**
- Consumes: Tasks 2–6 models.
- Produces routes (all POSTs redirect with flashdata):
  - `Crm_leads/index` — GET filters per spec §8; permission `Crm_leads/index`.
  - `Crm_leads/create/<individual|business>` — creates a `staff` draft and redirects to edit; permission `Crm_leads/edit`.
  - `Crm_leads/edit/<id>/<step>` — GET renders the step; POST saves the step's fields (`save_details` / `save_shareholders` / `save_bank_details` / `save_application` / `save_statements`), stays on the step with "Draft saved"; permission `Crm_leads/edit` + `can_access`.
  - `Crm_leads/upload/<id>` — POST `doc_type` + `file` (+ optional `application_id`, `shareholder_id`).
  - `Crm_leads/submit/<id>` — POST; on `Crm_rule_exception` show the missing list on the review step.
  - `Crm_leads/existing/<individual|corporate>` — GET search (name, phone, ID; Sales Agents only their own customers via `restrict_customers`), POST `customer_id` → `attach_for_existing_customer` and redirect to the application step.
  - `$menu_toggle['toggles']` = the CRM menu id (look it up by label).
- Steps reuse the field names and option lists of `views/individual_customers/individual_customers_form.php` and `views/corporate_customers/corporate_customers_form.php` (copy the markup of each section, retarget the form action); individual steps: personal, contacts-address, employment, next-of-kin, bank, kyc-documents; business steps: entity, address-contacts, shareholders, documents; then `application`, `review`.
- List shows completeness bar + missing count, a "Sent back" badge with the comment as tooltip, and "Already a customer" badge linking to the live customer view for `existing` leads.
- [ ] **Step 1: Failing test** in the style of the `Delete_loans` block in `tests/loan-delete-regression.php`: `has_access` stub false → constructing/indexing throws a permission RuntimeException; Sales Agent requesting `edit/<other agent's lead>` → denied (**Review Focus 3**); render `leads_list.php` with a sent-back lead and an existing lead under `set_error_handler` for warnings → HTML contains the reference, "Sent back", "Already a customer", and escapes a lead name containing `<script>`.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run, expect PASS.**
- [ ] **Step 5: Manual check** in the browser (WAMP, granted role, re-login): create an individual lead, save two steps, leave, come back via Leads, upload ID and photo, add an application, submit; it disappears from Leads.
- [ ] **Step 6: Commit** — `feat(crm): leads pages with save and continue`

---

### Task 9: Loan Applications pages and review screen

**Files:**
- Create: `application/controllers/Crm_applications.php`
- Create: `application/views/crm/applications_list.php`, `application/views/crm/review.php`
- Test: `tests/crm-applications-pages-regression.php`

**Interfaces:**
- Consumes: Tasks 4–7.
- Produces routes:
  - `Crm_applications/index?tab=submitted|approved|rejected|sent_back|all` + filters; tabs show `counts_by_status`; permission `Crm_applications/index`.
  - `Crm_applications/view/<lead_id>` — review screen per spec §8 (applicant or live customer read-only with "Already a customer" banner, documents as thumbnails → full view, GPS as `https://maps.google.com/?q=<lat>,<lng>` link, next of kin, bank, shareholders, applications with statements and documents, duplicates panel from `Crm_duplicates_model::refresh`, history); buttons only for granted actions.
  - POST `Crm_applications/approve/<lead_id>` (`use_existing_customer_id`, `override_reason`), `send_back/<id>` (`comment`), `reject/<id>` (`reason`, `unlink_confirmed`), `delete/<id>` (`reason`, `unlink_confirmed`) — each checks its own `has_access('Crm_applications/<action>')` and `can_access`; on success redirect to the list with a message naming the new customer and loan number(s) for approve.
- [ ] **Step 1: Failing test.** Each action without its permission → denied and the model not called (stub models record calls); Sales Agent viewing another agent's lead → denied (**Review Focus 3**); `approve` posting when the model throws `Crm_rule_exception` with duplicates → redirects back to `view/<id>` with the message; render `review.php` for a flagged lead → contains "Use existing customer" and the override reason field; for an `existing` lead → contains "Already a customer" and no customer-creation duplicate panel.
- [ ] **Step 2: Run, expect FAIL.** **Step 3: Implement.** **Step 4: Run, expect PASS.**
- [ ] **Step 5: Manual check:** with a second user (not the capturer) approve the lead from Task 8 → customer appears Approved in Personal customers, loan appears in the loan workflow at INITIATED; send back another → it reappears on Leads with the comment; reject and delete one each.
- [ ] **Step 6: Commit** — `feat(crm): loan applications review and actions`

---

### Task 10: Deployment note and full run

**Files:**
- Create: `docs/crm-gateway-deployment.md`

- [ ] **Step 1:** Write the note in the style of `docs/customer-workflow-ui-deployment.md`: apply `database/crm_gateway.sql`; grant the CRM items via Access/give_menu (reviewers: all; Sales Agents: `Crm_leads/index`, `Crm_leads/edit`, `Crm_applications/index`); users re-login; `uploads/crm/` writable; list of tests.
- [ ] **Step 2:** Run every test: `for f in tests/*.php; do php "$f" || echo "FAILED $f"; done` (PowerShell equivalent). Expected: no `FAILED` lines.
- [ ] **Step 3: Commit** — `docs(crm): deployment note`
