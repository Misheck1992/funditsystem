# Fundit Field

The Android tablet app for Fundit's Sales Agents. It captures leads, documents, signatures, visit locations and loan applications in the field, submits them for review through the CRM gateway, and lodges repeat loans for the officer's own customers.

Built with Expo (SDK 58) and React Native. Data on the tablet is kept in an encrypted SQLite database (SQLCipher), with the key held in the Android keystore.

## How it behaves

- **Sign-in:** the first sign-in on a tablet must be online, with the officer's Fundit username and password. After that the officer unlocks the app with a PIN.
- **One officer per tablet:** another officer can sign in only after the first one signs out. Sign-out is allowed only when everything has been sent, and it wipes the tablet.
- **Syncing:** the officer's leads and customers come down to whichever tablet they sign in on. Work saves on the tablet first and is sent as soon as there is signal. Offline is a fallback, not the main mode.
- **Sent-back leads:** these come back with the reviewer's comment. The officer fixes them and submits again.
- **Remote sign-out:** an administrator can sign a tablet out under CRM → Field Tablets. The tablet wipes itself when it next reaches the server.

## Setup

```bash
cd mobile
npm install
cp .env.example .env    # set EXPO_PUBLIC_API_URL
npx expo start          # development server
```

- **Android emulator against WAMP on this computer:** the default `http://10.0.2.2/fundit/index.php/field_api` works.
- **A real tablet on the office Wi-Fi:**
  - Use this computer's LAN address in `.env`.
  - Build with `FUNDIT_DEV_HTTP=1` so the development build may use plain HTTP.
  - WAMP's database needs `database/crm_gateway.sql` and `database/crm_field_api.sql`.

Release builds are covered in `docs/field-app-deployment.md`.

## Checks

```bash
npm test             # unit tests (Node's SQLite stands in for the tablet's)
npx tsc --noEmit     # types
npx expo lint        # lint
```

## Smoke test against the real API

This test runs the app's own API client (`src/lib/api.ts`) against the PHP Field API. It uses `fundit_fieldtest`, a structure-only copy of the database with seeded test rows. WAMP's database is never touched.

**1. Create the test database (once).** From the repo root:

```bash
mysqldump --no-data -uroot live_fundit > /tmp/schema.sql   # structure only, no rows
mysql -uroot -e "CREATE DATABASE fundit_fieldtest CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
for f in /tmp/schema.sql database/crm_gateway.sql database/crm_field_api.sql database/field_api_test_setup.sql; do
  mysql -uroot fundit_fieldtest < "$f"
done
```

**2. Start the API on port 8091.** From the repo root:

```bash
php -S localhost:8091 -t . mobile/scripts/smoke-server.php
```

The router sets `CI_ENV=testing`, so CodeIgniter uses `application/config/testing/database.php` (`fundit_fieldtest`). Setting `CI_ENV` in the shell is not enough: the built-in server does not pass it through.

**3. Run the test.** In `mobile/`:

```bash
npm run smoke
```

Expected: ten `OK` lines and `Tests: 1 passed`. The steps are:

1. sign in;
2. bootstrap;
3. create a lead;
4. record the visit location;
5. upload documents, then resend one to check the deduplication;
6. save a loan application;
7. submit;
8. create the lead again with the same reference, and get the same lead back;
9. refresh and check the dashboard;
10. sign out, then confirm `401 revoked`.

Each run creates a new lead, so the test can be repeated. To aim at another server, set `FIELD_API_URL`.

## On-device checklist

These are the acceptance points, checked on a real tablet against a server with the CRM pages open:

1. **Offline capture, then sync.** Turn on airplane mode. Create a lead with photos, a signature and a loan application, then submit it. It shows under *Waiting to send*. Turn signal back on. It sends by itself, or on *Send now*, and appears in the admin's CRM Leads as submitted.
2. **Sent back, then resubmitted.** Send the lead back from the admin with a comment. After a sync it is under *Sent back to you*, with the comment. Fix it and submit again; the admin sees it resubmitted.
3. **Repeat loan.** Choose *Repeat loan*, find an existing customer by name, ID number or phone, fill in the application and submit. The admin sees a loan application for that customer.
4. **Dashboard.** The figures under *My performance* match the admin's counts for the officer after a sync: submissions to date, submissions this month, approved this month, rejected, sent back.
5. **Remote sign-out wipes the tablet.** In CRM → Field Tablets, sign the tablet out. On its next contact the app returns to the sign-in screen, and the officer's data is gone.
