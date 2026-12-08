# Step 3.3b — Identity: account security and dashboard login

Second part of `docs/api/identity.md` (decision D6). Staff management is **not** built yet: the design
only names it, so a short proposal is at the end of this file for approval first.

## Commands after pulling

```bash
git checkout step-3.3b-identity && git pull
sail composer install
sail artisan migrate        # no new migrations; safe to run
sail composer check
```

## What was built

| Area | Endpoints | Notes |
| --- | --- | --- |
| Recent authentication (D3) | `POST /app/me/confirm`, `POST /app/me/confirm/otp` | A token or session younger than 15 minutes counts as recent; otherwise password or a code opens a 15-minute window for **that** token or session only (cache per token, session key per website session). |
| Contact changes | `POST /app/me/{phone,email}`, `POST /app/me/{phone,email}/verify`, `DELETE /app/me/{phone,email}` | Code to the new value; saved only after verification; other devices and sessions signed out; old contact notified (`SendSecurityNotice`, encrypted, `high` queue). Removing the email removes the password. |
| Password | `PUT /app/me/password` | Needs recent authentication and a verified email; other devices signed out. |
| Dashboard login | `POST /admin/auth/login`, `two-factor/{enroll,confirm,challenge}`, `POST /admin/auth/logout`, `GET /admin/me` | See below. |
| Ownership (ADR-004) | `DELETE /app/me/devices/{id}` | Now goes through `UserDevicePolicy` (404 for others' devices via `denyAsNotFound`), fixing a 3.3a gap. The shared error renderer maps a 404-status `AuthorizationException` to `NOT_FOUND`. |
| `super_admin` | — | `Gate::before` grants every ability (ADR-004). |

### Dashboard sign-in (ADR-003)

1. `POST /admin/auth/login` checks the password, staff role and verified email. The session then only holds a
   **pending** user for 10 minutes; the user is *not* signed in, so no app or admin endpoint accepts it.
2. First time: `enroll` returns `secret` and `otpauth_uri`; `confirm` with the first code enables 2FA, returns
   10 recovery codes (shown once, stored as keyed hashes) and signs in.
3. Every later login: `challenge` with a TOTP `code` or a `recovery_code` signs in. No "remember this device".
4. `/admin/*` (middleware `dashboard`) accepts only cookie sessions of staff who passed 2FA **in that session**.
   Bearer tokens are ignored (401). A website session of a staff member gets `TWO_FACTOR_REQUIRED`.

TOTP codes are single use (last accepted time step remembered per user), ±1 step tolerance, 5 attempts per
minute per user. Failures, recovery-code use and sign-ins go to the `security` log with the user ID only.

## Points to confirm in review

1. **Which contact receives the confirmation code** (`/me/confirm/otp`): the verified email when there is
   one, otherwise the phone. The design says "the other verified contact", which is only defined when a
   change is in progress.
2. **Contact removal** does not sign out other devices (ADR-003 requires it for *changes*). Easy to add.
3. **Dashboard login without a first-party session** (e.g. from Postman or a mobile app) answers `403 FORBIDDEN`.
4. **Staff must have a verified email** to use the dashboard (`EMAIL_NOT_VERIFIED`).

## Proposal for approval: staff management (not built)

| Method and path | Who | Body | Result |
| --- | --- | --- | --- |
| `GET /admin/staff` | `staff.manage` | filters `role`, `search` (name/email), page pagination | Staff list (StaffResource without permissions) |
| `POST /admin/staff` | `staff.manage` | `name`, `email`, `roles[]` | Creates the account (or adds roles to an existing user with that email) and emails a link/code to set a password; 2FA enrolment happens at first login |
| `PATCH /admin/staff/{id}` | `staff.manage` | `name`, `roles[]`, `status` (`active`/`disabled`) | Disabling signs out every session |
| `DELETE /admin/staff/{id}/roles` | `staff.manage` | — | Removes all staff roles (back to a normal user) |
| `POST /admin/staff/{id}/two-factor/reset` | `two_factor.reset` (super admin) | — | Clears 2FA; audited; staff member notified (ADR-003) |
| `GET /admin/roles` | `roles.manage` | — | Roles with their permissions |
| `PUT /admin/roles/{name}/permissions` | `roles.manage` | `permissions[]` | Replaces a role's permissions |

Rules: only a `super_admin` can grant or remove `admin`/`super_admin`; nobody can change their own roles or
status; the last active `super_admin` cannot be disabled or demoted; every action is written to the activity log.
