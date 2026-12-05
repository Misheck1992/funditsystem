# Fundit Field Officer App and Field API: design

Status: draft for approval · 2026-12-05
Builds on: `docs/superpowers/specs/2026-11-29-crm-gateway-design.md` (CRM gateway, merged to local main).
Source: the proposal *Fundit Field Officer App & CRM Gateway* (Infovits), sections "Field Officer app", "Sync", "Security".

## 1. Intent

Field officers capture new customers (individual or business), full KYC and a loan application on an
Android tablet during a visit. They can also lodge a new loan for one of their existing customers.
Everything goes into the CRM gateway for review. Nothing reaches the customer or loan tables
until a reviewer approves it, and the CRM approval path already handles that.

The app is **online-first**. Online, it behaves like a normal connected app and every save reaches
Fundit within seconds. Offline working is a fallback for places with no signal: the officer keeps
working, and the app sends everything when the network returns. Offline must work, but it is not the
focus. Build nothing for it beyond what the decisions below need.

An officer's work lives on the server, not on one tablet. If an officer signs in on a different tablet,
their work comes down to that tablet.

## 2. Goals

1. An officer signs in on a tablet with their Fundit admin account while online, then works all day,
   with or without signal.
2. They capture an individual or business lead with the same fields and steps as the admin Leads form:
   details, next of kin, bank details, shareholders for businesses, ID and other documents from the
   camera, customer photo, a signature drawn on screen, and GPS of the visit.
3. They add a loan application, save as draft, come back later, and submit.
4. They lodge a new loan for one of **their own** existing customers, including offline.
5. Records a reviewer sends back appear on the tablet with the reviewer's comment, so the officer can
   correct and resubmit them.
6. Every record shows its state: draft, waiting to send, submitted, sent back, approved, rejected.
7. **My performance:** submissions to date, submissions this month, approved this month, rejected,
   sent back. Refreshed on every sync.
8. An administrator can sign out a lost tablet remotely.
9. Signing in on another tablet brings down the officer's drafts, sent-back and submitted leads,
   their customers, and the lists the forms need.

## 3. Non-goals (separate work later)

- The management performance report in the admin (proposal deliverable 5, back-office side).
- Routing website self-applications through the CRM (proposal deliverable 4).
- iOS, Google Play publishing, push notifications, over-the-air updates, any Expo cloud service.
- Several officers sharing one tablet at the same time.
- Officers acting on leads that are not theirs. Reviewer actions (approve, send back, reject, delete)
  are not in the app.

## 4. Anti-goals (failure even if it "works")

- Any path from the app that writes `individual_customers`, `corporate_customers`, `loan` or other
  live tables. Only `Crm_approval_model` writes those.
- The app accepting or refusing anything differently from the admin Leads pages. The server's CRM
  models are the only authority. Checks on the tablet only help the officer and never replace the
  server's.
- Staff tablet logins going through the public website API (`application/controllers/Api.php`).
- An officer seeing or changing another officer's leads or customers.
- Customer data left on a tablet after sign-out or remote logout.
- A dropped connection or a retry creating a second lead, application or document.

## 5. Decisions taken with the user

| Decision | Choice |
| --- | --- |
| Where the app lives | `C:\wamp64\www\fundit\mobile`, copied from the boilerplate `newseychelles/mobile` and rebranded. It sits inside the Fundit repo, the way the boilerplate sits inside its project. |
| Repeat borrowers | Yes. An officer can lodge a new loan for their own customers, offline too. |
| Data follows the officer | Yes. Drafts sync to the server, and a new tablet gets everything on sign-in. |
| First sign-in | Must be online. It confirms identity against Fundit and downloads the officer's data before going to the field. |
| Tablet sharing | One officer per tablet at a time. Sign-out is blocked until everything has been sent; then the tablet is wiped. |
| Offline | A fallback, not the focus. |
| App architecture | **Approach A** (below). |

### Approaches considered

- **A: every save goes to the tablet first, then straight to the server (chosen).** The app writes to
  its local database and queue; the queue sends immediately when online, or later when not. There is
  one save path, exercised every day online, so the offline path is not a second, rarely tested one.
  The boilerplate already does this: ordered queue, `client_ref` idempotency and conflict screen.
  Cost: a bit more machinery than a pure online app.
- **B: online screens that call the API directly, with a separate offline fallback (rejected).**
  It has two save paths, and the offline one only runs in the field, so its bugs surface there. It
  also discards the boilerplate's queue.
- **Server side:** a new controller dedicated to the app, calling the existing CRM models (chosen).
  Extending `Api.php` was rejected: it is the public website API with customer OTP login, and mixing
  staff tokens into it is riskier.

## 6. Proposals made by Claude (the user did not object)

- **Sign-in:** Fundit admin **username and password**, once, online. It must be the same check the
  admin login really uses, `Auth::authenticate` → `User_access_model::login_user`:
  - `user_access.AccessCode` = username;
  - `Password` = `sha1(password)`;
  - `status = 'AUTHORIZED'`.

  `Login.php` is dead code; do not copy it. Allowed users: Sales Agents
  (`Sales_agent_customers_model::is_sales_agent()`) who hold the `Crm_leads/edit` permission. Anyone
  else is refused with a clear message. A tablet sign-in does not touch the web session or
  `user_access.is_logged_in`. *(Claude's call: match the admin exactly. Accounts whose password was
  saved with bcrypt by one reset path cannot sign in to the admin either; that existing bug is
  reported separately, not worked around here.)*
- **Every API request re-checks** that the account is still AUTHORIZED, still a Sales Agent and still
  holds `Crm_leads/edit`, so suspending an employee or removing their access also cuts off their
  tablets. *(Claude's call.)*
- **PIN:** after sign-in the officer sets a 4–6 digit PIN on that tablet and unlocks the app with it.
  The PIN is stored only on the tablet as a salted hash. After 5 wrong PINs, a full online sign-in is
  required.
- **Token lifetime:** a tablet stays signed in for 7 days without contact; every successful request
  renews it. After 7 days the officer must sign in again with signal.
- **Remote logout:** an admin page lists each officer's signed-in tablets, with a button to sign out
  one tablet or all of an officer's tablets. When a signed-out tablet next reaches the server it gets
  401 "revoked" and wipes its local data and files.
- **Same record edited on two tablets:** an edit carries the `updated_at` it started from. If the
  server copy has changed since, the server refuses with 409 conflict and nothing is overwritten. The
  app shows its existing conflict screen (keep mine / keep server's).

## 7. The server: Field API

A new controller, `application/controllers/Field_api.php`, using JSON over HTTPS, with
`Authorization: Bearer <token>` on every call except sign-in.

### 7.1 Tablet sign-ins

A new table `crm_field_devices`, added to a new idempotent SQL file:
- id, user_id, device_id (generated on the tablet), device_name
- token_hash (sha256 of a random 32-byte token; the raw token is never stored)
- created_at, last_seen_at, expires_at, revoked_at, revoked_by

One row per tablet sign-in. Signing in again from the same device_id replaces that row's token. A
request with a missing, expired or revoked token gets 401 with a reason: `expired` or `revoked`.

### 7.2 Who is acting

The CRM models currently read the acting user from the web session
(`Crm_lead_model::uid()` and `Sales_agent_customers_model`). For a Field API request, the acting user
is the token's user. The builder picks the mechanism. Constraints:
- There is one source of "who is acting", used by every scoping and permission check.
- The admin pages keep working unchanged.
- Agent scoping, `can_access`, `has_access` checks, and the events and audit stay exactly as they are.
  Events written through the API record `actor_type = 'officer'`; the CRM design's actor types
  already include `officer`.

### 7.3 Endpoints (names are the builder's; behaviour is fixed)

**Sign-in, sign-out**
- **sign in** with username, password, device_id and device_name. Returns the token, its expiry and the
  officer's profile: id, name, branch.
- **sign out** revokes this tablet's token.

**Bootstrap and refresh (data down)**
- **Lists the forms need:** branches, provinces, loan products with their limits, currencies, the
  `crm_enums` lists, the `crm_required` completeness rules, document types, and the upload size
  limit. The tablet's forms are built from these, so rule changes on the server reach the app
  without a new build.
- **The officer's leads:** every lead `apply_scope` lets them see. Each carries its details,
  shareholders, bank details, applications, document list (metadata only), status, missing items,
  latest reviewer comment and events.
- **The officer's own customers, for repeat loans:** individual and corporate customers whose
  `added_by` is this officer. Only the fields needed to pick one: id, type, name, ID number, phone,
  branch, approval status.
- **The dashboard counts** (§9).
- Refresh accepts a `since` timestamp and returns only what changed, but the full set must always be
  available for a new tablet.

**Saving (data up).** Each call wraps an existing CRM model call, so rules and refusals are
identical to the admin:
- create lead (individual or business), with `client_ref`
- save details
- save shareholders
- save bank details
- set branch
- create or update an application, with `client_ref`
- save statements
- delete a draft application
- upload a document, with `client_ref`
- submit
- start a repeat loan for one of the officer's customers (`existing_customer_lead`)

**Rules for every save:**
- **Idempotent on `client_ref`:** a retry returns the existing record, not 409 and not a duplicate.
  This closes the ledger items "client_ref dedupe ignores can_access" and "retry after submit
  errors", which phase 2/3 was meant to fix.
- **Rule refusals** (`Crm_rule_exception`) return 422 with the message and its details, such as
  missing items or duplicate matches.
- **Edits** carry the base `updated_at`; a stale one returns 409 (§6).
- **Unexpected errors** return 500 with a generic message, and the details are logged.

**Builder notes from the design check (Claude's calls):**
- **Country list:** bootstrap also returns `geo_countries`, for a business's two-letter `Country`.
- **Shareholder ids:** the save-shareholders response returns the ids, so the tablet can attach
  shareholder ID files to the right row.
- **GPS:** capturing or retaking it needs a small location write on the lead (latitude, longitude),
  added to `Crm_lead_model`.
- **Stale-edit check:** uses the lead's or application's `updated_at`. If one-second timestamps prove
  too coarse, add a version column.
- **Documents viewed on the tablet:** downloaded through an access-checked Field API endpoint, never
  the public `uploads/` path.

**Rejected customers:** the existing refusal for a Rejected customer applies, and the app shows it
on the record.

### 7.4 Admin page: tablets

An admin page "Field tablets": who is signed in on which tablet, when it was last seen, and sign-out
buttons. It is a new menu item in the CRM group with its own `has_access` permission, added to the
SQL file and granted to nobody by default, like the rest of the CRM.

### 7.5 Tests

Plain-PHP regression tests in the existing style, against `fundit_test`. They must cover:
- sign-in allowed and refused
- expiry and revoke
- scoping: another officer's lead or customer is invisible and refused
- `client_ref` retries
- 409 on a stale edit
- the full lifecycle through the API: create → documents → application → submit → reviewer sends
  back (via the model) → the officer sees the comment → edits → resubmits → reviewer approves → the
  officer's lead shows approved and the dashboard counts it
- a repeat loan for one of the officer's own customers

## 8. The app

### 8.1 Starting point

Copy `newseychelles/mobile` into `fundit/mobile`, leaving out `node_modules`, `android/`, `.expo/`,
`.env` and build outputs. Then:
- Add `mobile/node_modules`, `mobile/android`, `mobile/.expo` and `mobile/.env` to the Fundit
  `.gitignore`.
- Rebrand to Fundit. Name "Fundit Field"; the Android package id is the builder's call (suggest
  `com.fundit.field`); logo from `admin_assets/images/logo/`.
- Remove DIMS-only screens and terms: incidents, hazards, maps, the emailed-code sign-in.
- Keep the boilerplate's foundations: the SQLite store, ordered queue, `client_ref`, connectivity and
  background send, the conflict screen, toast, dialog and theme structure.
- Expo SDK 58. Follow the boilerplate's `AGENTS.md`: use versioned Expo docs, not memory, and local
  builds only.

### 8.2 Screens

- **Sign in:** username and password; then set a PIN.
- **Unlock:** enter the PIN.
- **Home / My work:** lists of leads by state (drafts, waiting to send, sent back, submitted,
  approved, rejected), with the My performance counts at the top. A connection strip and a send-now
  button come from the boilerplate.
- **New lead:** choose individual or business. The steps follow the admin form, in the same order:
  - individual: personal details, contact and address, employment and income, next of kin, bank
    details, ID and documents, photo and signature, branch;
  - business: business details, contact, shareholders with their ID files, bank details, documents,
    branch.
  GPS is captured at the start of the visit, with consent; it can be retaken.
- **Application:** product, amount, months, interest, currency, loan date, purpose and statements,
  as in the admin, plus supporting documents (payslips, business records, collateral photos).
- **Review and submit:** what is still missing, from the server's completeness rules, and a Submit
  button that is enabled only when nothing is missing.
- **Lead detail:** status, the reviewer comment when sent back, history, and edit when editable.
- **Repeat loan:** search the officer's cached customers, pick one, and fill an application.
- **Send queue / Conflicts:** from the boilerplate.
- **Settings:** server address (dev builds only), the signed-in officer, and Sign out, which is
  blocked while the queue is not empty.

### 8.3 On the tablet

- **Encrypted local database.** Use SQLCipher through expo-sqlite's config option, if SDK 58 supports
  it (check the versioned docs). The key is generated once and kept in SecureStore. If SDK 58 cannot
  encrypt, the builder stops and reports it rather than shipping plain storage.
- **Photos:** compressed before upload with expo-image-manipulator, about 1600 px JPEG, and always
  under the server's upload limit. Kept in app-private storage, and deleted once uploaded and
  confirmed.
- **Signature:** drawn on screen and saved as a PNG document of type `signature`. The component is
  the builder's choice (`react-native-webview` is already installed).
- **The queue keeps a lead's order:** create the lead, then its details and documents, then the
  application, then submit. A record that the server refuses with 422 stops in the queue and shows
  the message on the record. The rest of the queue keeps moving.
- **Wipe:** sign-out (with an empty queue) and a 401 `revoked` delete the database, the key, the
  files and the PIN.

### 8.4 Server address

`EXPO_PUBLIC_API_URL` in `.env`. On an emulator against local WAMP it is
`http://10.0.2.2/fundit/index.php/field_api`; adjust it if WAMP's URL rewriting differs. Cleartext
HTTP is allowed only in development builds; release builds use HTTPS.

## 9. My performance: definitions

All counts cover leads where the officer is `officer_id` or `created_by`:
- **Submissions to date:** leads ever submitted (one or more `submitted` or `resubmitted` events;
  each lead counted once).
- **Submissions this month:** leads first submitted in the current calendar month.
- **Approved this month:** leads approved in the current month.
- **Rejected:** all leads currently rejected.
- **Sent back:** leads currently sent back and waiting for the officer.

The server computes the counts and the app only shows them.

## 10. Testing the app against the API

- **Server:** the Field API PHP tests (§7.5).
- **App:** `npx tsc --noEmit` and `npx expo lint` must be clean.
- **App client against the real API:** a script in `mobile/scripts/` that uses the app's own API
  client against local WAMP. It must run: sign in → bootstrap → create an individual lead with a
  document → add an application → submit → a repeated create with the same `client_ref` returns the
  same lead → sign out. Run it against a local database that has the CRM SQL applied and a test
  Sales Agent. It must not use `live_fundit`'s real customers. The builder sets up a separate local
  database or confirms with the user first.
- **On a device:** build with `npx expo run:android` on an emulator if the Android SDK is installed
  on this machine. Otherwise the user runs the device check, from a checklist in the mobile README.

## 11. Left to the builder

- Endpoint names, payload shapes and the controller's internal structure, within §7.
- The mechanism for "who is acting" (§7.2), within its constraints.
- Screen layout and step navigation, following the boilerplate's look in Fundit colours.
- The signature component, the image size, and the package id.
- Whether documents of synced leads are downloaded for viewing on the tablet or shown as "uploaded".
  Suggestion: metadata only, with on-demand download when online.
