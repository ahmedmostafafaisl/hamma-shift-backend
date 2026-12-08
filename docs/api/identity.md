# Identity module (M1) — API design for review

**Status:** approved by the API owner on 9 Dec 2026 (decisions D1–D8 as proposed). Flutter review welcome; changes it requests are applied before 3.3a is merged.
**Decisions it implements:** ADR-003 (authentication), ADR-004 (authorization), ADR-005 (API conventions), ADR-006 (localisation), ADR-007 (consent, deletion), C-18, C-19, C-22.

All paths below are relative to `/api/v1/app` (website + Flutter) or `/api/v1/admin` (dashboard). All errors use the shared envelope `{"error": {code, message, details, request_id}}`; codes listed per endpoint are in addition to `VALIDATION_FAILED`, `RATE_LIMITED`, `SERVER_ERROR`.

---

## 1. Data model

| Table | Columns (main) | Notes |
| --- | --- | --- |
| `users` | `id` ULID · `name` · `phone` E.164 unique nullable · `phone_verified_at` · `email` unique nullable · `email_verified_at` · `password` nullable (Argon2id) · `preferred_locale` (`ar`/`en`) · `status` (`active`, `pending_verification`, `disabled`) · `last_active_at` · `two_factor_secret` (encrypted) · `two_factor_recovery_codes` (encrypted) · `two_factor_confirmed_at` · timestamps | DB check: phone or email must be present. No soft deletes (ADR-007). |
| `otp_codes` | `id` · `destination_hash` (HMAC of phone/email) · `channel` (`sms`/`email`) · `purpose` · `code_hash` (HMAC) · `user_id` nullable · `attempts` · `expires_at` · `consumed_at` · `created_at` | No phone, email or code in clear text. |
| `user_devices` | `id` ULID · `user_id` · `token_id` (Sanctum token) · `device_id` (client-generated) · `platform` (`ios`/`android`) · `name` · `app_version` · `push_token` (encrypted, nullable) · `last_used_at` · timestamps | One row per signed-in phone; deleting it revokes the token. |
| `consents` | `id` · `user_id` · `purpose` · `policy_version` · `granted_at` · `withdrawn_at` · `channel` | Identity records `terms_privacy` at sign-up; health consents (ADR-007) reuse this table later. |

**Package tables switched to ULID user references** (no environment has data yet, so the published migrations are edited in place): `personal_access_tokens.tokenable_id`, `sessions.user_id`, Spatie Permission `model_has_roles.model_id` and `model_has_permissions.model_id`, `media.model_id`, `activity_log.subject_id` / `causer_id`.

---

## 2. How clients authenticate

| Client | Mechanism | How the API tells them apart |
| --- | --- | --- |
| Flutter | Sanctum token, one per device, 90-day expiry, `Authorization: Bearer …` | Login requests include a `device` object → a token is returned |
| Website (React) | Sanctum SPA cookie session (CSRF via `GET /sanctum/csrf-cookie`) | Requests from a configured first-party domain are stateful → session, no token in the body |
| Dashboard (React) | Cookie session + mandatory TOTP 2FA | `/api/v1/admin/*` only; tokens refused |

`device` object (Flutter, on every login):

```json
{ "id": "6f1c…(client-generated, stable per install)", "platform": "android", "name": "Pixel 8", "app_version": "1.0.3" }
```

Successful login response (both login paths, Flutter):

```json
{
  "data": {
    "token": "1|Xyz…",
    "token_type": "Bearer",
    "expires_at": "2027-03-09T10:00:00Z",
    "is_new_user": true,
    "user": { "…": "UserResource, see §5" }
  }
}
```

The website receives the same body without `token`, `token_type` and `expires_at`.

---

## 3. App endpoints (`/api/v1/app`)

### Phone + OTP (sign up or sign in)

| Method and path | Body | Success | Errors |
| --- | --- | --- | --- |
| `POST /auth/otp/request` | `phone` (E.164 or Saudi national format) | `202` `{data: {expires_in: 300, resend_after: 60}}` — same answer whether or not the phone has an account | `OTP_RESEND_TOO_SOON` (429, `Retry-After`) |
| `POST /auth/otp/verify` | `phone`, `code`, `device` (Flutter), `terms_accepted` (required when the phone is new), `locale` (optional) | `200` login response; `is_new_user` tells the app to ask for a name | `OTP_INVALID`, `OTP_EXPIRED`, `OTP_TOO_MANY_ATTEMPTS`, `TERMS_NOT_ACCEPTED`, `ACCOUNT_DISABLED` |

### Email + password

| Method and path | Body | Success | Errors |
| --- | --- | --- | --- |
| `POST /auth/register` | `name`, `email`, `password`, `password_confirmation`, `terms_accepted`, `locale` | `202` `{data: {verification_required: true, expires_in: 900}}` — see decision D2 | `TERMS_NOT_ACCEPTED` |
| `POST /auth/email/verify` | `email`, `code`, `device` (Flutter) | `200` login response | `OTP_INVALID`, `OTP_EXPIRED`, `OTP_TOO_MANY_ATTEMPTS` |
| `POST /auth/email/resend` | `email` | `202` (always) | `OTP_RESEND_TOO_SOON` |
| `POST /auth/login` | `email`, `password`, `device` (Flutter) | `200` login response | `INVALID_CREDENTIALS` (401), `EMAIL_NOT_VERIFIED` (403), `ACCOUNT_DISABLED` (403) |

### Password reset

| Method and path | Body | Success | Errors |
| --- | --- | --- | --- |
| `POST /auth/password/forgot` | `email` or `phone` | `202` (always) | `OTP_RESEND_TOO_SOON` |
| `POST /auth/password/reset` | `email` or `phone`, `code`, `password`, `password_confirmation` | `204`; every device and session signed out | `OTP_INVALID`, `OTP_EXPIRED`, `OTP_TOO_MANY_ATTEMPTS` |

### Session

| Method and path | Success |
| --- | --- |
| `POST /auth/logout` | `204` — current device or session |
| `POST /auth/logout-all` | `204` — every device and session |

### Me (signed in)

| Method and path | Body | Success | Errors |
| --- | --- | --- | --- |
| `GET /me` | — | `200` UserResource | `UNAUTHENTICATED` |
| `PATCH /me` | `name`, `preferred_locale` | `200` UserResource | — |
| `GET /me/devices` | — | `200` list of DeviceResource (current one flagged) | — |
| `DELETE /me/devices/{id}` | — | `204`; token and push token removed | `NOT_FOUND` (also for other users' devices) |
| `POST /me/confirm` | `password`, or `code` from `POST /me/confirm/otp` | `204`; opens a 15-minute window for sensitive changes (decision D3) | `INVALID_CREDENTIALS`, `OTP_INVALID` |
| `POST /me/confirm/otp` | — | `202`; code sent to the user's other verified contact | `OTP_RESEND_TOO_SOON` |
| `POST /me/phone` | `phone` | `202`; code sent to the new phone | `REAUTHENTICATION_REQUIRED`, `CONTACT_UNAVAILABLE` |
| `POST /me/phone/verify` | `phone`, `code` | `200` UserResource; other devices signed out; old contact notified | `OTP_*`, `CONTACT_UNAVAILABLE` |
| `POST /me/email`, `POST /me/email/verify` | same as phone | same | same |
| `DELETE /me/phone`, `DELETE /me/email` | — | `200` UserResource (removing the email also removes the password) | `REAUTHENTICATION_REQUIRED`, `LAST_VERIFIED_CONTACT` |
| `PUT /me/password` | `password`, `password_confirmation` | `204`; other devices signed out | `REAUTHENTICATION_REQUIRED`, `EMAIL_REQUIRED_FOR_PASSWORD` |

`CONTACT_UNAVAILABLE` is deliberately vague: it never says whether another account owns the phone or email.

---

## 4. Dashboard endpoints (`/api/v1/admin`, staff only)

| Method and path | Body | Success | Errors |
| --- | --- | --- | --- |
| `POST /auth/login` | `email`, `password` | `200` `{data: {two_factor: "enrollment_required" \| "challenge_required"}}`; session is half signed in | `INVALID_CREDENTIALS`, `FORBIDDEN` (not staff) |
| `POST /auth/two-factor/enroll` | — | `200` `{data: {secret, otpauth_uri}}` (only before first confirmation) | `TWO_FACTOR_ALREADY_ENABLED` |
| `POST /auth/two-factor/confirm` | `code` | `200` `{data: {recovery_codes: [10 codes]}}` — shown once; session fully signed in | `TWO_FACTOR_INVALID` |
| `POST /auth/two-factor/challenge` | `code` or `recovery_code` | `200` StaffResource; session fully signed in | `TWO_FACTOR_INVALID` |
| `POST /auth/logout` | — | `204` | — |
| `GET /me` | — | `200` StaffResource (roles, permissions) | `UNAUTHENTICATED`, `TWO_FACTOR_REQUIRED` |
| Staff management (`/staff`, roles, 2FA reset) | — | Step 3.3b | — |

Every other admin endpoint answers `TWO_FACTOR_REQUIRED` (403) until the challenge is passed.

---

## 5. Resources

**UserResource** (the user's own data only):

```json
{ "id": "01JF…", "name": "Ahmed", "phone": "+966501234567", "phone_verified": true,
  "email": null, "email_verified": false, "has_password": false,
  "preferred_locale": "ar", "created_at": "2026-12-09T08:00:00Z" }
```

**DeviceResource:** `id`, `platform`, `name`, `app_version`, `last_used_at`, `is_current`.
**StaffResource:** UserResource fields + `roles` (names) + `permissions` (names) + `two_factor_enabled`.

---

## 6. OTP rules (ADR-003, all in `config/otp.php`, bounds enforced at boot)

6 digits · valid 300 s · 5 wrong tries · resend after 60 s · 5 sends per destination per hour · 20 requests per IP per hour · single use · bound to purpose and destination · stored as HMAC · constant-time compare · attempts counted under a row lock.

**Universal test OTP (C-19):** accepted only when `OTP_TEST_MODE=true` **and** `APP_ENV` is `local`, `testing` or `staging` (a constant in code). Ignored in production whatever the config says; the release gate already blocks the flag.

**Delivery:** through `SmsSender` and Laravel Mail behind contracts (ADR-008). Drivers: `log` (local only, refused in production, prints the code locally), `fake` (tests), real vendor (staging/production, vendor not chosen yet — decision D5).

---

## 7. Roles seeded (ADR-004)

`user` (every app user) · `content_editor` · `nutrition_reviewer` · `health_operator` · `admin` · `super_admin`. Permission names follow `module.action`; Identity seeds `users.view`, `users.manage`, `roles.manage`, `staff.manage`, `two_factor.reset`.

---

## 8. Decisions needed before coding

| # | Question | Proposal |
| --- | --- | --- |
| D1 | How does the API know whether to return a token or start a session? | Token when the request has a `device` object (Flutter); session when the request is stateful from a first-party domain (website). |
| D2 | `POST /auth/register` with an email that already has an account | Same `202` answer; the existing owner gets an email "someone tried to register with your address" instead of a code. Prevents finding out who has an account. |
| D3 | How "recent authentication" (ADR-003) works | `POST /me/confirm` (password, or a code sent to the other verified contact) opens a 15-minute window, stored server-side per token/session. A token younger than 15 minutes counts as confirmed. |
| D4 | Recycled phone numbers (ADR-003: 180 days inactive → fresh account) | Build it behind `config('identity.recycled_phone_days')`, default 180; the value itself stays pending legal review (ADR-007). |
| D5 | SMS and email vendors | Not needed to build. Needed before Flutter testing on staging. |
| D6 | Scope of this step | **3.3a:** data model, OTP engine, phone and email sign-up/sign-in, password reset, devices, logout, `/me` basics, Arabic validation messages. **3.3b:** contact changes and `/me/confirm`, dashboard login with 2FA, staff management. **Later:** account deletion (needs the cross-module eraser, ADR-007). |
| D7 | Cookie domains for the website and dashboard | `SANCTUM_STATEFUL_DOMAINS` and `SESSION_DOMAIN` need the real domains (ADR-009 choice); local defaults until then. |
| D8 | Name at sign-up | Optional for phone sign-up (`is_new_user` tells the app to ask); required for email sign-up. |

---

## 9. For the Flutter developer

Please confirm or comment on: the `device` object (§2), the login response (§2), `is_new_user` handling, the OTP timings (§6), `DELETE /me/devices/{id}` for "log out this phone", and the error codes you need to show distinct screens for.
