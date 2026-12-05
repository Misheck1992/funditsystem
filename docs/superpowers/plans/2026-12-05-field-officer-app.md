# Fundit Field Officer App and Field API Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Field officers capture new customers, KYC and loan applications, plus repeat loans for their own customers, on an Android tablet. They work online, or offline when there's no signal, and everything lands in the CRM gateway for review.

**Architecture:**
- **Server:** a new CodeIgniter 3 controller, `Field_api`, authenticates tablets with bearer tokens stored as hashes in `crm_field_devices`. For each request it puts a request-scoped stand-in session (`Field_session`) where the admin session normally is, so the existing CRM models apply their scoping, permissions and audit unchanged.
- **App:** an Expo app in `mobile/`, copied from the `newseychelles/mobile` boilerplate. Every save goes into the tablet's encrypted SQLite store and an ordered queue. The queue sends at once when online, or later when not (approach A).

**Tech Stack:**
- Server: PHP 8.3, CodeIgniter 3, MySQL 8.4.
- App: Expo SDK 58 / React Native 0.88 / TypeScript, expo-router, expo-sqlite (SQLCipher), expo-secure-store, expo-crypto, expo-image-picker, expo-image-manipulator, expo-location, and jest-expo for unit tests.

**Spec:** `docs/superpowers/specs/2026-12-05-field-officer-app-design.md`. Builds on `docs/superpowers/specs/2026-11-29-crm-gateway-design.md`.

## Global Constraints

- **Branch and staging:**
  - Work on `feature/field-app` in `C:\wamp64\www\fundit`.
  - Never stage `application/config/database.php`, `application.zip` or `uploads/`. Stage explicit paths only.
  - Commit messages end with a blank line, then `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- **Databases:**
  - Never apply SQL to `live_fundit`, and never write to it.
  - PHP tests run with `C:\wamp64\bin\php\php8.3.28\php.exe tests/<file>.php` against the empty `fundit_test` database, using TEMPORARY tables, in the style of `tests/crm-*-regression.php`.
- **Who writes live tables:** nothing in the Field API writes `individual_customers`, `corporate_customers`, `loan` or other live tables. Only `Crm_approval_model` does, and the API never calls it.
- **CRM rules are the only authority:**
  - Every Field API save calls the existing CRM model methods. No validation of its own may accept what the admin would refuse.
  - `Crm_rule_exception` → HTTP 422.
- **Sign-in check:** identical to `User_access_model::login_user`:
  - `user_access.AccessCode` = username;
  - `Password = sha1(password)`;
  - `status = 'AUTHORIZED'`.

  Plus `Sales_agent_customers_model::is_sales_agent()` and `has_access('Crm_leads/edit')`, re-checked on **every** request. A tablet sign-in never touches the web session or `user_access.is_logged_in`.
- **Tokens:**
  - 32 random bytes, hex; only `hash('sha256', token)` is stored.
  - Sliding expiry: `expires_at = now + 7 days` on sign-in and on every authenticated request.
- **Error body:** always `{"error":{"code":..., "message":..., "details":...}}`. Codes and statuses:
  - `invalid_credentials` 401, `not_allowed` 403, `expired` 401, `revoked` 401
  - `rule` 422, `conflict` 409, `not_found` 404, `server_error` 500 (the detail is logged, never returned)
- **Events:** written through the API carry `actor_type = 'officer'`. New leads carry `source = 'field_app'` and the `device_id`.
- **App rules:**
  - Follow `mobile/AGENTS.md`: Expo SDK 58 versioned docs, not memory; `npx expo install` for dependencies; no EAS or Expo cloud services.
  - `npx tsc --noEmit`, `npx expo lint` and `npm test` must be clean before every app commit.
- **Android SDK:** not installed on this machine. Android device and emulator builds are the user's step, from the README checklist (Task 10).
- **Uploads:** at most `crm_upload_max_kb` = 5120 KB; types `image/jpeg`, `image/png`, `application/pdf`. Photos are compressed to about 1600 px JPEG on the tablet.

### The Field API contract (every task uses these exact names)

The base URL is `<site>/index.php/field_api`. All bodies are JSON except `document_upload`.

| Method | Route | Body | 200 response |
| --- | --- | --- | --- |
| POST | `sign_in` | `{username,password,device_id,device_name}` | `{token,expires_at,officer:{id,name,branch_id}}` |
| POST | `sign_out` | – | `{ok:true}` |
| GET | `bootstrap` | – | `{server_time,lookups,leads:[Lead],customers:[Customer],dashboard}` |
| GET | `refresh?since=<server_time>` | – | `{server_time,leads:[Lead],customers:[Customer],dashboard}`: leads changed since; deleted ones as `{id,client_ref,status:'deleted'}` |
| POST | `lead_create` | `{client_ref,customer_type,branch_id?,details}` | `{lead}` |
| POST | `lead_details/<id>` | `{base_updated_at,details}` | `{lead}` |
| POST | `lead_shareholders/<id>` | `{base_updated_at,rows}` | `{lead}` (rows carry their ids) |
| POST | `lead_bank/<id>` | `{base_updated_at,rows}` | `{lead}` |
| POST | `lead_branch/<id>` | `{base_updated_at,branch_id}` | `{lead}` |
| POST | `lead_location/<id>` | `{latitude,longitude}` | `{lead}` |
| POST | `application_save/<lead_id>` | `{client_ref,application_id?,base_updated_at?,data}` | `{lead}` |
| POST | `application_delete/<application_id>` | – | `{lead}` |
| POST | `application_statements/<application_id>` | `{rows}` | `{lead}` |
| POST | `document_upload/<lead_id>` | multipart: `file,doc_type,client_ref,application_id?,shareholder_id?` | `{lead}` |
| POST | `lead_submit/<id>` | – | `{lead}` |
| POST | `repeat_loan` | `{client_ref,customer_type,customer_id}` | `{lead}` |
| GET | `document/<document_id>` | – | the file bytes |

**`Lead`** fields:
- `id, client_ref, reference, customer_type, applicant_kind, status, branch_id, latitude, longitude, updated_at`
- `details{}`, `shareholders[]`, `bank_details[]`
- `applications[]`: each `{id, client_ref, status, updated_at, ...application columns, statements[]}`
- `documents[]`: each `{id, client_ref, doc_type, application_id, shareholder_id, file_name}`
- `missing{key: label}`, `comment` (the latest send-back reason or null), `events[]`: each `{action, comment, at, actor_name}`
- `existing_customer`: `{type, id, name}` or null

**`Customer`**: `{id, type: 'individual'|'business', name, id_number, phone, branch, approval_status}`. Only rows whose `added_by` is the officer.

**`dashboard`**: `{submitted_total, submitted_month, approved_month, rejected, sent_back}`, defined in spec §9.

**`lookups`**:
- `branches[{id,code,name}]`, `provinces[]`, `countries[{code,name}]` (from `geo_countries`)
- `loan_products[{id,name,minimum_principal,maximum_principal,interest_min,interest_max}]`, `currencies[]`
- `enums` (`crm_enums`), `required` (`crm_required`), `doc_types[]` (`Crm_document_model::DOC_TYPES`), `upload_max_kb`

## Review Focus

1. **A retry after the response was lost.** The same `client_ref` is sent again for a lead, application or document, even after the lead was submitted. Expected: the same record comes back, never a duplicate and never an error. Pinned in Task 3 (`client_ref retry after submit`).
2. **An officer reaching another officer's data by changing an id in the URL.** Lead, application, document or customer ids belonging to someone else. Expected: 404 `not_found`, with nothing changed and nothing revealed. Pinned in Task 2 (read) and Task 3 (write and download).
3. **A Sales Agent's access is removed, or they are suspended, while their tablet is signed in.** Expected: the next request gets 403 `not_allowed`, and the tablet stops sending. Pinned in Task 1 (`authenticate re-checks access`).
4. **A save the server refuses (422) partway through the queue.** Expected: that record stops with the message shown on it. Later items for the same lead wait behind it, and other leads keep sending. Pinned in Task 7 (`422 parks only its lead`).
5. **Sign-out or a revoked token while unsent work exists.** Expected: sign-out is refused while the queue is not empty. A revoke wipes the database, files, PIN and key, and the officer cannot get past the sign-in screen with old data. Pinned in Task 6 (`wipe clears everything`, `sign-out blocked with queue`).

---

### Task 1: Tablet sign-in, tokens and the request-scoped session

**Files:**
- Create: `database/crm_field_api.sql`, `application/libraries/Field_session.php`, `application/libraries/Field_auth_exception.php`, `application/models/Field_auth_model.php`
- Modify: `application/models/Crm_lead_model.php`, in `record_event` and the private actor-type logic
- Test: `tests/field-auth-regression.php`

**Interfaces:**
- Consumes:
  - `User_access_model` table `user_access` (AccessCode, Password, status, Employee), joined to `employees` and `roles`
  - `Access_model::get_all_acces($role)`, which returns the rows `has_access()` reads from session `access`
  - `Sales_agent_customers_model::is_sales_agent()` and `has_access($route)`, both reading the session
- Produces:
  - **`Field_session`** (`new Field_session(array $data)`): `userdata($key)` returns `$data[$key] ?? null`; `set_userdata($k,$v)` stores it in memory; `flashdata($k)` returns null; `set_flashdata()` is a no-op; `sess_destroy()` is a no-op. Keys set by the model: `user_id, role, access, username, Firstname, Lastname, RoleName, actor_type` (= `'officer'`), `device_id`.
  - **`Field_auth_exception extends RuntimeException`**: `__construct(string $code, string $message)`, `public string $error_code`. Codes: `invalid_credentials`, `not_allowed`, `expired`, `revoked`.
  - **`Field_auth_model`**:
    - `sign_in(string $username, string $password, string $device_id, string $device_name): array`. Returns `['token','expires_at','officer'=>['id','name','branch_id']]`.
    - `authenticate(string $bearer): array`. Returns `['user'=>row, 'device'=>row, 'session'=>Field_session]` and slides the expiry.
    - `revoke(int $device_row_id, int $by): void` and `revoke_all(int $user_id, int $by): void`.
    - `sign_out(string $bearer): void`.
    - `devices(array $filters): array` (each row has the officer name).
    - `session_for(int $employee_id, string $device_id): Field_session`.
  - **Table `crm_field_devices`**: `id, user_id, device_id VARCHAR(100), device_name VARCHAR(100), token_hash CHAR(64) UNIQUE, created_at, last_seen_at, expires_at, revoked_at NULL, revoked_by NULL`. Unique on `(user_id, device_id)`.
  - **`database/crm_field_api.sql`**: idempotent (`CREATE TABLE IF NOT EXISTS`). It adds the menu item "Field tablets" (`Crm_field_devices/index`, plus `Crm_field_devices/revoke` as a hidden permission item) to the CRM menu group with NOT EXISTS guards, the same way `database/crm_gateway.sql` adds its items. It grants nothing.

- [ ] **Step 1: Write the failing tests** in `tests/field-auth-regression.php`. Bootstrap like `tests/crm-leads-regression.php`, with TEMPORARY `user_access`, `employees`, `roles`, `crm_field_devices` and access rows. Seed officer 7: AccessCode `agent7`, password sha1 of `pw`, AUTHORIZED. Stub the Sales Agent check and `Access_model` so they are driven by `$GLOBALS`. Assertions:
  - `sign in ok`: `sign_in('agent7','pw','dev-A','Tab A')` returns a 64-character hex token; the stored `token_hash === hash('sha256',$token)`; `expires_at` is about now+7d.
  - `wrong password` and `status SUSPENDED` both throw `invalid_credentials`. An account that is not a Sales Agent throws `not_allowed`. One without `Crm_leads/edit` throws `not_allowed`.
  - `same device re-sign-in replaces token`: the old token then gets `revoked` or `invalid_credentials`, and there is still only one row for `(7,'dev-A')`.
  - `authenticate slides expiry`: set `expires_at` to now+1h, authenticate, and it is now+7d.
  - `expired`: set `expires_at` in the past → `expired`.
  - `revoke` and `revoke_all` → `revoked`.
  - `authenticate re-checks access`: after a successful sign-in, set the status to SUSPENDED → `not_allowed`; remove the `Crm_leads/edit` access → `not_allowed`.
  - The session returned by `authenticate` has `userdata('user_id') === 7` and `userdata('actor_type') === 'officer'`.
  - `record_event uses the officer actor type`: with `$test_ci->session` = that Field_session, an event written by `Crm_lead_model::record_event` has `actor_type = 'officer'`. With the admin stub session, the existing behaviour is unchanged.
  - `sign-in leaves web login alone`: `user_access.is_logged_in` is unchanged.
- [ ] **Step 2: Run** `php tests/field-auth-regression.php`. Expected: FAIL (the classes don't exist).
- [ ] **Step 3: Write `database/crm_field_api.sql`**, `Field_session`, `Field_auth_exception` and `Field_auth_model` to the Interfaces above.
  - **Token comparison:** look up by `token_hash` (a fixed-length hash, so no timing concern).
  - **`session_for`:** builds `access` via `Access_model::get_all_acces(role)`.
  - **Order of checks in `authenticate`:** load the device row by hash (none → `invalid_credentials`; `revoked_at` → `revoked`; past `expires_at` → `expired`). Then build the session, swap it into `get_instance()->session` for the checks, and re-check AUTHORIZED, Sales Agent and `Crm_leads/edit` (any failure → `not_allowed`). Then update `last_seen_at` and `expires_at`.
- [ ] **Step 4: Change `Crm_lead_model`'s event actor type:** when `$this->session->userdata('actor_type')` is set, use it. Otherwise keep the current derivation.
- [ ] **Step 5: Run** `php tests/field-auth-regression.php` (expected: PASS). Then run every `tests/crm-*.php`, each as its own command (expected: all PASS).
- [ ] **Step 6: Commit** the SQL file, the three libraries and models, `Crm_lead_model.php` and the test, with message `feat(field-api): tablet sign-in, tokens and request session`.

### Task 2: Field API controller: sign-in, bootstrap and refresh

**Files:**
- Create: `application/controllers/Field_api.php`, `application/models/Field_sync_model.php`
- Test: `tests/field-api-read-regression.php`

**Interfaces:**
- Consumes: Task 1's `Field_auth_model` and `Field_session`; `Crm_lead_model::get`, `list_leads`, `apply_scope`; `Crm_application_model`; `Crm_document_model::for_lead`; `config/crm.php`.
- Produces:
  - **`Field_api`** (extends `CI_Controller`):
    - Private helpers: `json($data, $status=200)`, `fail($code,$message,$status,$details=null)`, `body(): array`, `officer()`. `officer()` authenticates the bearer token and sets `$this->session` to the returned `Field_session`, so loaded models see it. It is called by every method except `sign_in`.
    - Error mapping as in Global Constraints, done once in a wrapper `run(callable $fn)` that every public method uses.
    - Public methods: `sign_in`, `sign_out`, `bootstrap`, `refresh`. Task 3 adds the rest.
  - **`Field_sync_model`**:
    - `lookups(): array`, `leads(?string $since): array`, `customers(): array`, `dashboard(): array`.
    - `lead_json(int $lead_id): ?array`, the `Lead` shape from the contract; null when not visible.
    - `server_time(): string`, a MySQL `NOW()` string.

- [ ] **Step 1: Write the failing tests.** Drive the controller like `tests/crm-leads-pages-regression.php`: real models, TEMPORARY tables, `$_SERVER['HTTP_AUTHORIZATION']` set per call, and output captured from `json()`. Officers 7 and 8 are both agents; 8 owns a lead and a customer. Assertions:
  - `sign_in` returns 200 with the token and officer. A wrong password returns 401 `invalid_credentials` in the error-body shape.
  - `bootstrap` without a token → 401 `invalid_credentials`. With 7's token it returns:
    - `lookups` with every key in the contract, and `upload_max_kb === 5120`;
    - only 7's leads; officer 8's lead is absent;
    - only customers whose `added_by` is 7;
    - a `dashboard` with all five keys.
  - `dashboard definitions`, using fixtures with events:
    - lead A first submitted last month and resubmitted this month: counts in `submitted_total`, not in `submitted_month`;
    - lead B submitted this month and approved this month: counts in `submitted_month` and `approved_month`;
    - lead C rejected: `rejected` 1;
    - lead D sent back: `sent_back` 1.
  - `refresh?since=` returns only leads whose `updated_at` is at or after `since`. A lead deleted since then comes back as `{id,client_ref,status:'deleted'}`.
  - `lead_json` of officer 8's lead with 7's session → null.
  - Errors don't leak: a forced internal exception returns 500 `server_error`, the generic message, and `log_message` is called.
- [ ] **Step 2: Run** `php tests/field-api-read-regression.php`. Expected: FAIL.
- [ ] **Step 3: Implement `Field_api`** (sign_in, sign_out, bootstrap, refresh, the helpers and `run`) **and `Field_sync_model`.** Customers come from `individual_customers` and `corporate_customers` where `added_by` = the officer: `id`; name (Firstname + Lastname, or `EntityName`); ID number from `proofofidentity` (`ClientId`) for individuals and `RegistrationNumber` for businesses; phone; branch; `approval_status`. Send `Content-Type: application/json`.
- [ ] **Step 4: Run** the test (expected: PASS) and every `tests/crm-*.php` (expected: PASS).
- [ ] **Step 5: Commit** with message `feat(field-api): sign-in, bootstrap and refresh`.

### Task 3: Field API writes, documents and idempotency

**Files:**
- Modify: `application/controllers/Field_api.php`, `application/models/Crm_lead_model.php` (`create_lead`'s client_ref dedupe; new `set_location`), `application/models/Crm_application_model.php` (client_ref retry after submit)
- Test: `tests/field-api-write-regression.php`

**Interfaces:**
- Consumes: `Crm_lead_model::create_lead`, `save_details`, `save_shareholders`, `save_bank_details`, `set_branch`, `atomic`; `Crm_application_model::save_application`, `delete_application`, `save_statements`, `existing_customer_lead`; `Crm_document_model::add`; `Crm_workflow_model::submit($lead_id, $actor_id, 'officer')`; Task 2's helpers and `lead_json`.
- Produces:
  - `Field_api` methods: `lead_create`, `lead_details`, `lead_shareholders`, `lead_bank`, `lead_branch`, `lead_location`, `application_save`, `application_delete`, `application_statements`, `document_upload`, `lead_submit`, `repeat_loan`, `document`.
  - `Crm_lead_model::set_location(int $lead_id, float $lat, float $lng, int $actor_id): void`. It validates −90..90 and −180..180 (otherwise `Crm_rule_exception`), sets `captured_at` on first capture, and records a `location` event.

- [ ] **Step 1: Write the failing tests.** Assertions:
  - `lead_create` with `client_ref` `r1` → 200. The lead has `source='field_app'`, `device_id` = the token's device, `officer_id` = 7, and an `actor_type='officer'` event.
  - `client_ref retry`: the same `lead_create` again returns the same `id`. Its client_ref belonging to officer 8's lead → 404 `not_found` (closes the T2 ledger item about dedupe ignoring `can_access`).
  - `client_ref retry after submit`: submit, then repeat `application_save` and `document_upload` with their original client_refs → 200 with the same ids, not 422.
  - **Stale edit:** `lead_details` with a stale `base_updated_at` → 409 `conflict`, with `details.server` = the current Lead, and nothing changed. With the current value → 200.
  - `lead_shareholders` returns rows with ids, so `document_upload` can pass a `shareholder_id`.
  - `lead_location(7.5, 200)` → 422. `(-15.4, 28.3)` → 200, and `captured_at` is set.
  - `document_upload` (multipart via `$_FILES['file']`, using a temp file under a throwaway root) → the document is listed. Doc type `x` → 422.
  - `lead_submit` with missing items → 422, with `details.missing`. When complete → status `submitted` and an `actor_type` of `officer`.
  - **Scope:** officer 7 on officer 8's lead id, for every write route and for `document/<id>` → 404 `not_found`, and 8's lead is unchanged.
  - **The full lifecycle through the API:**
    1. 7 creates an individual lead, then saves details, branch, location, `id_front` and `photograph`, and an application.
    2. 7 submits.
    3. Reviewer 9's admin stub session sends it back via `Crm_workflow_model::send_back`.
    4. 7's `refresh` shows `status:'sent_back'` and the `comment`.
    5. 7 edits and resubmits.
    6. Reviewer 9 approves via `Crm_approval_model::approve`, with `add_loan` stubbed as in `tests/crm-end-to-end-regression.php`.
    7. 7's `refresh` shows `approved`, and `dashboard.approved_month === 1`.
  - `repeat_loan` for 7's own approved customer → an `existing` lead. For 8's customer → 404. For a Rejected customer → 422 with the existing message.
  - `document/<id>` streams the bytes with the stored mime type, for 7's own document only.
- [ ] **Step 2: Run** `php tests/field-api-write-regression.php`. Expected: FAIL.
- [ ] **Step 3: Implement.**
  - **Stale-edit check:** each edit route that carries `base_updated_at` runs inside `Crm_lead_model::atomic`. It reads `SELECT updated_at FROM crm_leads WHERE id=? FOR UPDATE` (applications: `crm_loan_applications`). A mismatch throws a private `Field_conflict` that `run()` maps to 409 with `details.server = lead_json(id)`.
  - **Not visible:** a lead the officer cannot see → `not_found`.
  - **`create_lead` dedupe:** an existing `client_ref` returns the id only when `can_access` passes; otherwise it throws `Crm_rule_exception('Lead not found.')`, which the API maps to 404.
  - **`save_application`:** an existing `client_ref` on the same lead returns its id before any editable check.
  - **`document`:** streams via `readfile` from the stored path, after `can_access` on the document's lead. It never redirects to `uploads/`.
- [ ] **Step 4: Run** the test (expected: PASS). Then run `tests/field-auth-regression.php`, `tests/field-api-read-regression.php` and every `tests/crm-*.php`, each as its own command (expected: all PASS).
- [ ] **Step 5: Commit** with message `feat(field-api): lead, application and document writes`.

### Task 4: Admin "Field tablets" page

**Files:**
- Create: `application/controllers/Crm_field_devices.php`, `application/views/crm/field_devices.php`
- Test: `tests/field-devices-page-regression.php`

**Interfaces:**
- Consumes: `Field_auth_model::devices`, `revoke` and `revoke_all`; `has_access`; the `crm_flash_text` helper; the controller and view patterns in `Crm_applications.php`.
- Produces:
  - `Crm_field_devices::index()` lists each signed-in tablet: officer, device name, last seen, expires, and status (active / expired / revoked).
  - `Crm_field_devices::revoke()`, POST only, `has_access('Crm_field_devices/revoke')`. It takes `device_id` (one tablet) or `user_id` (all of an officer's tablets).

- [ ] **Step 1: Write the failing tests:**
  - `index` without `Crm_field_devices/index` → refused.
  - With it, the list shows rows, and the output is escaped (a device name of `<b>x</b>` renders escaped).
  - `revoke` by GET → no change.
  - A POST revoke of one tablet → that row's `revoked_at` is set, and `authenticate` with its token → `revoked`.
  - A POST revoke of all → every row for that user is revoked.
  - Without `Crm_field_devices/revoke` → refused, with no change.
- [ ] **Step 2: Run** `php tests/field-devices-page-regression.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the controller and view in the CRM pages' style (`$esc`, flash via `crm_flash_text`, CSRF token when enabled).
- [ ] **Step 4: Run** the test and every `tests/crm-*.php` and `tests/field-*.php` (expected: PASS).
- [ ] **Step 5: Commit** with message `feat(crm): field tablets page with remote sign-out`.

### Task 5: App scaffold: copy, rebrand, encrypted store, test runner

**Files:**
- Create: `mobile/**`, copied from `C:\Users\LENOVO\Documents\IT projects\Software projects\newseychelles\mobile`
- Modify: `.gitignore` (root)
- Test: `mobile/src/lib/__tests__/config.test.ts`

**Interfaces:**
- Produces:
  - `mobile/` builds and type-checks with no DIMS content left.
  - `src/lib/config.ts` exports `API_URL: string`, read from `EXPO_PUBLIC_API_URL` with any trailing slash removed.
  - `src/lib/db.ts` exports `db(): Promise<SQLiteDatabase>`, opened encrypted, with a `PRAGMA key` from SecureStore key `db.key` (a 32-byte random hex made once). It also exports `wipeDatabase(): Promise<void>`, which closes the database, deletes the file, and deletes `db.key`.
  - Migrations: Task 7 owns the schema; this task leaves only `meta`.
  - `npm test` runs jest-expo.

- [ ] **Step 1: Copy** the boilerplate into `mobile/`, excluding `node_modules/`, `android/`, `.expo/`, `.env`, `dist/`, `*.zip`, `*.exe`, `*.avif`, the screenshots and every Seychelles or DRDM image under `assets/brand/` and `assets/illustrations/`. Add `mobile/node_modules/`, `mobile/android/`, `mobile/ios/`, `mobile/.expo/` and `mobile/.env` to the root `.gitignore`.
- [ ] **Step 2: Rebrand:**
  - `app.json`: name "Fundit Field", slug `fundit-field`, scheme `funditfield`, Android package `com.fundit.field`, versionCode 1, version `0.1.0`.
  - Icon and splash: `admin_assets/images/logo/logo.png`, copied to `mobile/assets/brand/fundit-logo.png`.
  - Permission strings mention loan visits.
  - Add `expo-sqlite` with `useSQLCipher: true` (confirm the option name in the SDK 58 docs). If SDK 58 has no SQLCipher support, **stop and report BLOCKED**.
  - Remove DIMS-only screens and libs: report screens, hazards, map picker, the emailed-code sign-in, and DIMS lookups. Keep `Screen`, `ui`, `Toast`, `Dialog`, `ConnectionStrip`, `LocationPrompt`, `theme.ts` (switched to Fundit blue, taken from the admin's primary colour), `connectivity.ts` and `events.ts`.
  - `.env.example`: `EXPO_PUBLIC_API_URL=http://10.0.2.2/fundit/index.php/field_api`, with a comment about the LAN address for a real tablet.
  - Allow cleartext HTTP in development builds only (spec §8.4). Use the SDK 58 documented way: a config plugin or `expo-build-properties` driven by an env flag. Release builds must refuse plain HTTP.
- [ ] **Step 3: Write the failing test** `config.test.ts`: `API_URL` drops a trailing slash.
- [ ] **Step 4: Install and set up tests.** Run `npm install`, then `npx expo install jest-expo jest @types/jest` (and the SQLCipher-related config if the docs require any). Add `"test": "jest"` and the `jest-expo` preset. Run `npm test`; expected: FAIL, then implement `config.ts` → PASS.
- [ ] **Step 5: Run** `npx tsc --noEmit` and `npx expo lint`. Expected: both clean.
- [ ] **Step 6: Commit** `mobile/` (never `node_modules`, `android` or `.env`) and `.gitignore`, with message `feat(field-app): app scaffold from boilerplate, Fundit brand, encrypted store`.

### Task 6: App sign-in, PIN, wipe

**Files:**
- Create or modify: `mobile/src/lib/api.ts`, `mobile/src/lib/auth.tsx`, `mobile/src/lib/pin.ts`, `mobile/src/lib/device.ts`, `mobile/src/app/sign-in.tsx`, `mobile/src/app/set-pin.tsx`, `mobile/src/app/unlock.tsx`, `mobile/src/app/_layout.tsx`
- Test: `mobile/src/lib/__tests__/api.test.ts`, `mobile/src/lib/__tests__/pin.test.ts`, `mobile/src/lib/__tests__/auth.test.ts`

**Interfaces:**
- Consumes: the Field API contract (`sign_in`, `sign_out`, error body and codes); Task 5's `db()`, `wipeDatabase()` and `API_URL`.
- Produces:
  - **`api.ts`:**
    - `class ApiError extends Error { status: number; code: string; details?: unknown }` and `class OfflineError`.
    - `request<T>(method, path, body?, {auth?})`: Bearer token from SecureStore `auth.token`; FormData passed through. A 401 with code `revoked` calls `onRevoked()`; a 401 with code `expired` sets meta `auth.expired`.
    - `api.get`, `api.post`, `api.upload(path, form: FormData)`.
  - **`device.ts`:** `deviceId(): Promise<string>` (a UUID kept in SecureStore `device.id`) and `deviceName(): string`.
  - **`pin.ts`:**
    - `setPin(pin: string): Promise<void>`: 4–6 digits only, otherwise throws; stores a salted sha256 in SecureStore.
    - `verifyPin(pin): Promise<'ok'|'wrong'|'locked'>`: `locked` after 5 wrong tries, and the PIN is then cleared.
    - `hasPin()` and `clearPin()`.
  - **`auth.tsx`:**
    - `useAuth(): {ready, officer, locked, expired, signIn(username, password), unlock(pin), signOut(): Promise<'ok'|'queue-not-empty'>}`.
    - `wipeAll(): Promise<void>` clears the database, documents folder, token, PIN and officer.
    - `onRevoked` → `wipeAll()`, then the sign-in screen.
  - **Routing:** no token → `sign-in`; token but no PIN → `set-pin`; locked → `unlock`; otherwise `(app)`.

- [ ] **Step 1: Write the failing tests** (jest, with `fetch` and SecureStore mocked):
  - `api maps error body`: a 422 `{error:{code:'rule',message:'X',details:{missing:{a:'A'}}}}` → `ApiError` with status 422, code `rule` and the details.
  - A network failure → `OfflineError`.
  - `401 revoked triggers wipe`: `onRevoked` is called once.
  - `pin` rejects `123` and `1234567`; accepts `1234`; `verifyPin('1234')` → `ok`.
  - Five wrong tries → `locked`, and `hasPin()` is then false.
  - `sign-out blocked with queue`: with `waitingCount` mocked to 2, `signOut()` → `'queue-not-empty'` and nothing is wiped.
  - `wipe clears everything`: `wipeAll()` calls `wipeDatabase`, deletes the documents folder, and clears `auth.token`, the PIN and `officer`.
- [ ] **Step 2: Run** `npm test`. Expected: FAIL.
- [ ] **Step 3: Implement the modules and the three screens.** Sign-in takes a username and password and sends `sign_in` with `deviceId()` and `deviceName()`. Its errors show a plain message for each code: wrong username or password; not a field officer / no access; no signal. Set-pin asks for the PIN twice.
- [ ] **Step 4: Run** `npm test`, `npx tsc --noEmit` and `npx expo lint`. Expected: all PASS and clean.
- [ ] **Step 5: Commit** with message `feat(field-app): sign-in, PIN unlock and wipe`.

### Task 7: App store and sync

**Files:**
- Create or modify: `mobile/src/lib/db.ts` (migrations), `mobile/src/lib/store.ts`, `mobile/src/lib/sync.ts`, `mobile/src/lib/queue.ts`
- Test: `mobile/src/lib/__tests__/queue.test.ts`, `mobile/src/lib/__tests__/sync.test.ts`

**Interfaces:**
- Consumes: Task 6's `api` and `ApiError`; the contract's `bootstrap`, `refresh` and every write route; the `Lead` and `Customer` shapes.
- Produces:
  - **Tables:**
    - `leads(client_ref PK, server_id, status, data JSON, base_updated_at, server_data JSON NULL, conflict INT, parked_error TEXT NULL, comment, updated_at)`
    - `applications(client_ref PK, lead_ref, server_id, status, data JSON, base_updated_at)`
    - `documents(client_ref PK, lead_ref, application_ref NULL, shareholder_index NULL, doc_type, uri, bytes, server_id NULL)`
    - `queue(id PK autoinc, kind, lead_ref, item_ref NULL, attempts, next_at, last_error)`
    - `customers(id, type, data JSON, PK(type,id))`
    - `lookups(key PK, data JSON)`, `meta(key, value)`
  - **Queue kinds**, each mapped to one contract route: `lead_create`, `lead_details`, `lead_shareholders`, `lead_bank`, `lead_branch`, `lead_location`, `application_save`, `application_delete`, `application_statements`, `document_upload`, `lead_submit`, `repeat_loan`.
  - **`queue.ts`** (pure, no RN imports): `nextSendable(items: QueueItem[], parkedLeads: Set<string>, now: number): QueueItem | null`. It returns the oldest item whose `next_at <= now` and whose lead is not parked. Items of the same lead go strictly in id order.
  - **`store.ts`:**
    - `saveLeadDraft(clientRef, patch, step)`: writes locally and queues the matching kind; a new lead queues `lead_create` first.
    - `saveApplication(...)`, `addDocument(...)`, `submitLead(clientRef)`, `startRepeatLoan(customer)`.
    - `leadsByState(): Promise<Record<'draft'|'waiting'|'sent_back'|'submitted'|'approved'|'rejected', LocalLead[]>>`.
  - **`sync.ts`:**
    - `syncNow(): Promise<'done'|'offline'|'signed-out'|'busy'|'error'>`: sends the queue, then calls `refresh`, or `bootstrap` when `meta.last_sync` is empty.
    - `waitingCount()` and `resolveConflict(clientRef, 'mine'|'server')`.
    - **Response handling:** 200 stores the returned Lead (server ids, `base_updated_at`) and deletes uploaded photo files. 422 parks the lead with `parked_error`. 409 marks a conflict with `server_data`. `OfflineError` → back-off. 401 → stop.

- [ ] **Step 1: Write the failing tests:**
  - `nextSendable keeps lead order`: lead A items 1 and 3, lead B item 2 → returns 1, then 2, then 3.
  - `422 parks only its lead`: with lead A parked, `nextSendable` skips A's items and returns B's.
  - `back-off respected`: an item whose `next_at` is in the future is skipped.
  - `sync` (with `api` mocked and an in-memory sqlite mock or a fake store):
    - `lead_create` 200 stores `server_id`, and later items use it in their route;
    - a 409 on `lead_details` sets `conflict=1` and `server_data`, and does not retry it;
    - a retry after an `OfflineError` sends the same `client_ref`;
    - `refresh` with a deleted lead removes it locally;
    - `bootstrap` fills `lookups`, `customers` and `meta.dashboard`.
- [ ] **Step 2: Run** `npm test`. Expected: FAIL.
- [ ] **Step 3: Implement**, reusing the boilerplate's `sync.ts` structure: single flight, connectivity triggers, and background send.
- [ ] **Step 4: Run** `npm test`, `npx tsc --noEmit` and `npx expo lint`. Expected: PASS and clean.
- [ ] **Step 5: Commit** with message `feat(field-app): local store and sync queue`.

### Task 8: App lead capture: individual and business forms, documents, signature, GPS

**Files:**
- Create: `mobile/src/app/(app)/lead/new.tsx`, `mobile/src/app/(app)/lead/[ref]/edit.tsx`, `mobile/src/components/LeadForm.tsx`, `mobile/src/components/fields.tsx`, `mobile/src/components/DocumentCapture.tsx`, `mobile/src/components/SignaturePad.tsx`, `mobile/src/lib/forms.ts`
- Test: `mobile/src/lib/__tests__/forms.test.ts`

**Interfaces:**
- Consumes: Task 7's `store.saveLeadDraft`, `addDocument` and lookups (`enums`, `required`, `doc_types`, `branches`, `provinces`, `countries`, `upload_max_kb`).
- Produces:
  - **`forms.ts`** (pure):
    - `INDIVIDUAL_STEPS` and `BUSINESS_STEPS`: arrays of `{key, title, fields: FieldSpec[]}`. Their field names match the admin form's posted names in `application/views/crm/partials/individual_steps.php` and `business_steps.php` exactly.
    - `missingItems(type, data, docs, shareholders, required): Record<string,string>` mirrors the server's completeness rules, as a guide only.
    - `enumOptions(lookups, field)`.
  - **`DocumentCapture`** takes a photo or picks a file, then compresses images with expo-image-manipulator so the width is at most 1600 px, JPEG quality 0.7, and the size is under `upload_max_kb`. Files are stored in the app documents folder.
  - **`SignaturePad`** draws a signature and saves a PNG as doc type `signature`.
  - **GPS:** captured on opening a new lead, with a consent prompt (the boilerplate's `LocationPrompt`), and can be retaken. It queues `lead_location`.

- [ ] **Step 1: Write the failing tests** in `forms.test.ts`:
  - Every key in the server's `crm_required.individual` that isn't a `doc:` key has a field in `INDIVIDUAL_STEPS`; the same for business. Embed the required lists from `application/config/crm.php` in the test as fixtures.
  - The field names match the `name` attributes in the two admin step partials; list them in the test.
  - `missingItems` reports `doc:id_front` until an `id_front` document exists.
  - `enumOptions(lookups,'Gender')` returns exactly `['MALE','FEMALE','OTHER']`.
- [ ] **Step 2: Run** `npm test`. Expected: FAIL.
- [ ] **Step 3: Implement** the forms and screens. Each step saves through `saveLeadDraft` when the officer moves on, so drafts survive closing the app.
- [ ] **Step 4: Run** `npm test`, `npx tsc --noEmit` and `npx expo lint`. Expected: PASS and clean.
- [ ] **Step 5: Commit** with message `feat(field-app): lead capture forms, documents, signature and GPS`.

### Task 9: App loan application, submit, repeat loan, home and dashboard

**Files:**
- Create or modify: `mobile/src/app/(app)/index.tsx`, `mobile/src/app/(app)/lead/[ref]/index.tsx`, `mobile/src/app/(app)/lead/[ref]/application.tsx`, `mobile/src/app/(app)/lead/[ref]/review.tsx`, `mobile/src/app/(app)/repeat-loan.tsx`, `mobile/src/app/(app)/sync.tsx`, `mobile/src/app/(app)/settings.tsx`, `mobile/src/components/ApplicationForm.tsx`, `mobile/src/lib/applications.ts`
- Test: `mobile/src/lib/__tests__/applications.test.ts`

**Interfaces:**
- Consumes: Tasks 7–8's store and forms; lookups `loan_products` and `currencies`; customers; `meta.dashboard`.
- Produces:
  - **`applications.ts`** (pure):
    - `checkAgainstProduct(product, {amount, months, interest}): string[]`. It mirrors the server: amount > 0; months is a positive integer; interest ≥ 0; within the product limits only where a limit is not null.
    - `searchCustomers(customers, query): Customer[]`, matching name, ID number or phone, case-insensitive.
  - **Screens:**
    - **Home:** dashboard tiles for the five counts (labelled "Submissions to date", "Submissions this month", "Approved this month", "Rejected", "Sent back"), then lists by state. Sent-back leads show the reviewer comment.
    - **Lead detail:** status, comment, history, and edit when editable.
    - **Application:** product, amount, months, interest, currency, loan date, purpose, statements and supporting documents.
    - **Review:** the missing list, and Submit enabled only when nothing is missing.
    - **Repeat loan:** search the cached customers, then pick one → `startRepeatLoan`.
    - **Sync** and **Settings:** sign out, blocked with the message "Send your waiting work first" when the queue is not empty.

- [ ] **Step 1: Write the failing tests:**
  - `checkAgainstProduct`: months 0 → an error; amount −1 → an error; a product with null limits accepts 1,000,000; with `maximum_principal` 5000, 6000 → an error.
  - `searchCustomers` finds by a partial ID number and by phone.
- [ ] **Step 2: Run** `npm test`. Expected: FAIL.
- [ ] **Step 3: Implement** the screens and `applications.ts`.
- [ ] **Step 4: Run** `npm test`, `npx tsc --noEmit` and `npx expo lint`. Expected: PASS and clean.
- [ ] **Step 5: Commit** with message `feat(field-app): applications, submit, repeat loans and dashboard`.

### Task 10: Test the app's client against the real API; docs

**Files:**
- Create: `application/config/testing/database.php` (points at the `fundit_fieldtest` database on localhost, root, no password), `database/field_api_test_setup.sql`, `mobile/scripts/api-smoke.ts`, `docs/field-app-deployment.md`
- Modify: `mobile/README.md`, `mobile/package.json` (script `smoke`)

**Interfaces:**
- Consumes: the whole contract; Task 6's `api.ts` client, run under Node 26 with `fetch`.
- Produces:
  - `npm run smoke` runs `api-smoke.ts` against `FIELD_API_URL` (default `http://localhost:8091/index.php/field_api`).
  - `fundit_fieldtest` is a **schema-only** copy of the local database, with no rows from `live_fundit`. Seed it with one branch, one loan product, roles, menu rows, a Sales Agent `smoke_agent` (password `smoke-pass`, AUTHORIZED, holding `Crm_leads/edit`) and that agent's access rows. Then apply `database/crm_gateway.sql` and `database/crm_field_api.sql`.

- [ ] **Step 1: Create the test database.**
  - Run `mysqldump --no-data -uroot live_fundit > <scratch>/schema.sql`. This reads structure only.
  - `CREATE DATABASE fundit_fieldtest`, then load `schema.sql`, `database/crm_gateway.sql`, `database/crm_field_api.sql` and `database/field_api_test_setup.sql` (the seed).
  - Confirm `SELECT COUNT(*) FROM fundit_fieldtest.individual_customers` = 0.
- [ ] **Step 2: Write `mobile/scripts/api-smoke.ts`.** It uses the app's request and error code, with SecureStore replaced by an in-memory map, and fails on the first unexpected result. It runs:
  1. sign in;
  2. bootstrap, with the lookups present;
  3. `lead_create` (individual) with full details and branch;
  4. `lead_location`;
  5. `document_upload` of `id_front` and `photograph` (small fixture JPEGs) and `signature`;
  6. `application_save` (product 1, amount 1000, months 6, interest 10, currency, loan date);
  7. `lead_submit` → `submitted`;
  8. `lead_create` again with the same `client_ref` → the same id;
  9. `refresh`, where the lead shows `submitted` and `dashboard.submitted_month === 1`;
  10. `sign_out`, after which `bootstrap` → 401 `revoked`.
- [ ] **Step 3: Run the smoke test.**
  - In one shell: `CI_ENV=testing C:\wamp64\bin\php\php8.3.28\php.exe -S localhost:8091 index.php` from the repo root. The built-in server with `CI_ENV=testing` uses `application/config/testing/database.php`, which leaves WAMP and the user's `database.php` alone.
  - In another: `npm run smoke` in `mobile/`. Expected: every step prints OK, exit code 0.
- [ ] **Step 4: Write the docs.**
  - **`docs/field-app-deployment.md`:**
    - apply `database/crm_field_api.sql`;
    - grant "Field tablets" to administrators;
    - Sales Agents need `Crm_leads/edit` and an AUTHORIZED login;
    - HTTPS on the server;
    - set `EXPO_PUBLIC_API_URL`;
    - build a release APK locally (Android Studio / JDK 17 / Gradle; the Android SDK isn't installed on the dev machine yet);
    - sign with Fundit's own keystore;
    - the existing bcrypt-reset login bug.
  - **`mobile/README.md`:** setup, running against local WAMP, the smoke test, and a device checklist covering the proposal's acceptance points:
    1. capture offline, then sync;
    2. a sent-back record comes down with its comment, then is resubmitted;
    3. a repeat loan;
    4. the dashboard counts;
    5. a remote sign-out wipes the tablet.
- [ ] **Step 5: Run** every `tests/crm-*.php` and `tests/field-*.php`, plus `npm test`, `npx tsc --noEmit` and `npx expo lint`. Expected: all PASS and clean.
- [ ] **Step 6: Commit** the testing database config, the setup SQL, the smoke script, `package.json`, the README and the deployment doc, with message `test(field-app): smoke test of the app client against the API; deployment docs`.
