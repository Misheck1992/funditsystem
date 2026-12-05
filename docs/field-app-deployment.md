# Fundit Field app deployment

The Fundit Field app (`mobile/`) is an Android tablet app for Sales Agents. Agents capture leads, documents, signatures, visit locations and loan applications in the field. They also submit leads for review, lodge repeat loans for their own customers, and see their own performance figures. The app talks to the Field API (`index.php/field_api/...`), which feeds the CRM gateway. Reviewers keep working in the admin's CRM pages.

Implemented and tested locally. The app's own API client passed the smoke test against the real API (see `mobile/README.md`). Sandbox/live has not been changed.

## 1. Apply the database scripts

1. Apply `database/crm_gateway.sql`, if it has not been applied yet. `live_fundit` on the development machine has no CRM tables.
2. Apply `database/crm_field_api.sql`. It is idempotent and does the following:
   - Creates `crm_field_devices`, which holds one row per officer and tablet with the hashed token, last contact and revocation. The CRM tables' own field columns (`client_ref`, `source`, `device_id`, visit location) come from `crm_gateway.sql`.
   - Adds two menu items under CRM: **Field Tablets** (`Crm_field_devices/index`) and **Sign Out Tablets** (`Crm_field_devices/revoke`).

Never apply `database/field_api_test_setup.sql` to a real database. It seeds the smoke test's `smoke_agent` login.

## 2. Permissions

Grant permissions through Access / give_menu. No role receives them automatically.

| Who | Needs |
|-----|-------|
| Sales Agents who use the app | `Crm_leads/edit`, plus an `AUTHORIZED` login. The API refuses any other role and any login without that item. |
| Administrators / supervisors | `Crm_field_devices/index`, to see which tablets are signed in, and `Crm_field_devices/revoke`, to sign a lost tablet out. |

A revoked tablet wipes the officer's data the next time it reaches the server.

## 3. Server

- **Serve the API over HTTPS.** Release builds refuse plain HTTP. Tokens and customer documents travel in every request.
- Keep the upload limit at or above `crm_upload_max_kb` (5120 KB) in PHP (`upload_max_filesize`, `post_max_size`). The app compresses photos to fit under the limit.
- Uploaded documents go to `uploads/crm/<lead reference>/`, the same place the admin's uploads go.

## 4. Build the app

On a build machine with Android Studio, JDK 17 and the Android SDK. The development machine does not have the Android SDK installed yet.

1. Install the dependencies: in `mobile/`, run `npm install`.
2. Create `mobile/.env` with the production address:

   ```
   EXPO_PUBLIC_API_URL=https://<fundit server>/index.php/field_api
   ```

3. Generate the native project: `npx expo prebuild --platform android`.
4. Sign the release with **Fundit's own keystore**, not the debug key.
   - Create the keystore once with `keytool -genkeypair -v -keystore fundit-field.jks -alias fundit-field -keyalg RSA -keysize 2048 -validity 10000`.
   - Keep it, and its passwords, safe and out of git. Every future update must be signed with the same keystore.
   - Set the keystore in `android/gradle.properties` / `android/app/build.gradle` (`signingConfigs.release`).
5. Build: `cd android && ./gradlew assembleRelease`. The APK is `android/app/build/outputs/apk/release/app-release.apk`.
6. Install it on each tablet (MDM, or `adb install`). Each tablet holds one officer at a time.

For a test build that may use plain HTTP on the office network, build with `FUNDIT_DEV_HTTP=1` and point `EXPO_PUBLIC_API_URL` at the server's LAN address.

## 5. Known issue: password reset breaks sign-in

The admin's password-reset path in `application/controllers/Auth.php` (around line 210) stores the new password with `password_hash(..., PASSWORD_BCRYPT)`. Every sign-in, the admin's and the Field API's alike, compares `sha1(password)`. A user whose password went through that path cannot sign in anywhere until an administrator sets the password again through the path that stores `sha1`.

This predates the field app and was not changed here. Moving all logins to `password_hash`/`password_verify` is the proper fix, as a separate piece of work.
