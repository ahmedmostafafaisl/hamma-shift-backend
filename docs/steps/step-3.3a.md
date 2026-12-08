# Step 3.3a — Identity: sign-up, sign-in, devices

Implements the first part of the approved design in `docs/api/identity.md` (decision D6 split).
3.3b (contact changes, `/me/confirm`, dashboard login with 2FA, staff management) comes next.

## Commands after pulling

```bash
git checkout step-3.3a-identity && git pull
sail composer install
sail artisan migrate:fresh      # users table and package tables changed to ULID references
sail composer check
```

`migrate:fresh` is required once: the published migrations were edited in place (no environment has data yet).

## What was built

| Area | Files |
| --- | --- |
| Data model | `database/migrations/0001_01_01_000000_create_users_table.php` (ULID users, contact CHECK, no `password_reset_tokens`), package migrations switched to ULID morphs, `Identity/Database/Migrations/*` (otp_codes, user_devices, consents, roles and permissions) |
| Models | `Identity/Models/{User, OtpCode, UserDevice, Consent}` — `App\Models\User` removed |
| OTP engine | `Services/{OtpService, OtpSettings, TestOtp, ContactNormalizer}`, `Jobs/SendOtpCode` (encrypted payload, `high` queue), `Mail/*` |
| SMS port | `Contracts/SmsSender`, `app/Integrations/Sms/LogSmsSender`, `App\Providers\IntegrationsServiceProvider` (refuses `log` in production) |
| Sign-in | `Services/AuthenticationIssuer` (D1: token per device or web session), `Services/UserSessions` (sign out everywhere) |
| Actions | `RequestLoginOtp`, `VerifyLoginOtp`, `RegisterWithEmail`, `VerifyEmail`, `ResendEmailVerification`, `LoginWithPassword`, `RequestPasswordReset`, `ResetPassword`, `Logout`, `LogoutAll`, `UpdateProfile`, `RevokeDevice` |
| HTTP | `Routes/app.php`, 6 controllers, form requests, `UserResource`, `DeviceResource`, `LoginResource` |
| Middleware | `EnsureSessionStampIsCurrent` (website sessions end after logout-all or password reset), `TouchLastActive` (hourly) |
| Shared kernel | `SetLocaleFromRequest` uses the token owner's language when no `Accept-Language` is sent (through `Shared\Contracts\HasPreferredLocale`); release gate forbids `SMS_DRIVER=log` |
| Config | `config/otp.php`, `config/identity.php`, `services.sms.driver`, `.env.example` (`HASH_DRIVER=argon2id`, `SMS_DRIVER`) |
| Languages | `Identity/Lang/{ar,en}/{errors,messages}.php`, full `lang/ar/validation.php`, `lang/en/validation.php` additions |
| Other | Horizon gate → `admin`/`super_admin` roles; hourly prune of expired codes and unverified sign-ups |

## Endpoints (all under `/api/v1/app`)

`POST auth/otp/request`, `auth/otp/verify`, `auth/register`, `auth/email/verify`, `auth/email/resend`,
`auth/login`, `auth/password/forgot`, `auth/password/reset`, `auth/logout`, `auth/logout-all`;
`GET|PATCH me`, `GET me/devices`, `DELETE me/devices/{id}`.

## Points to confirm in review

1. **202 bodies.** The design says `202` for `email/resend` and `password/forgot` without a body. They return the same body as `otp/request` (`{data: {expires_in, resend_after}}`) so the app can show one countdown everywhere. The values never depend on whether an account exists.
2. **Password reset eligibility.** A reset code is only sent to an active account with a verified email (a password needs one); by phone, the phone must also be verified. Everyone gets the same `202`.
3. **Wrong-attempt lock answers 429** (`OTP_TOO_MANY_ATTEMPTS`), like the other limits.
4. **Tests fake the queue** instead of a `fake` SMS driver (design §6); a driver adds nothing while delivery is a queued job.
5. **Recycled numbers (D4)** use a minimum of 30 days, whatever the configuration says.

## Tests added

`tests/Feature/Identity/{OtpLoginTest, EmailAuthTest, PasswordResetTest, MeAndSessionTest, IdentityConfigTest}` cover success, validation, 401/403/404, ownership of devices, rate limits, single use, expiry, the attempt lock, the test-OTP rule in production, the recycled-number rule, D2, session stamps and pruning.
