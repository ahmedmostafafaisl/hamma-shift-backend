# Hamma Shift Backend — Step 2: Architecture Decision Records

Dec 8, 2026 · @Faisal

As of 8 Dec: 8 ADRs are Approved and 3 are Partly approved (007, 008, 009) with only non-architectural items left — legal review, vendors, cloud provider, in-region error tracking, release approvals. These block deployment, not development. Laravel initialisation (Step 3.1) is approved. None changes a confirmed decision from Step 1 (C-01 to C-25).

| ADR | Decision in one line | Status | Still open |
| --- | --- | --- | --- |
| 001 Architecture | Modular monolith; Actions, Services, Queries; thin controllers; no repositories without a reason | Approved | — |
| 002 Database and geo | MySQL 8.4 LTS, ULIDs, nutrition provenance; search V2 (N2 + FULLTEXT, min token 2), V6 fallback; spatial SRID 4326 two-step search | Approved | Validation follow-ups (risk table) |
| 003 Authentication | Sanctum; phone OTP or email + password; account lifecycle; mandatory staff 2FA; per-device revocation | Approved | — (domain name is a choice, not a decision) |
| 004 Authorization | spatie/laravel-permission + Policies; ownership in Policies; no staff access to health data except consented SOS | Approved | — |
| 005 API conventions | `/api/v1` groups, envelopes, pagination, durable MySQL idempotency, design-first contract | Approved | — |
| 006 Localisation | JSON translations, Arabic default, both languages required, original text untouched, Riyadh business day | Approved | — |
| 007 Health data | Health key, consent, audit, deletion, backups, SOS access | Partly approved | All retention and grace periods: legal review |
| 008 Integrations | Contracts + adapters + fakes; Redis/Horizon; outbox for SOS | Partly approved | Vendor choices |
| 009 Hosting and CI/CD | Docker + managed infrastructure in Saudi Arabia; GitHub Actions | Partly approved | Provider comparison (must allow `innodb_ft_min_token_size = 2`); in-region error tracking; release approvals |
| 010 Testing and docs | Pest on real MySQL/Redis, arch tests, Scramble, full failure/concurrency suite | Approved | — |
| 011 Versions | Laravel 13.46.0, PHP 8.4, MySQL 8.4 LTS; 20 packages; pinned lock file; Dependabot | Approved | Runtime smoke tests in Step 3.1 CI (validation) |

## ADR-001 — Architecture style and module folder layout

**Decision:** a modular monolith in plain Laravel folders, one folder per module under `app/Modules`, with thin controllers calling single-purpose Action classes. No module package, no microservices, no repository layer by default.

**Context.** 19 modules (Step 1), one backend developer leading, one database (MySQL 8), three API groups, and a hard seasonal peak. Modules must stay independent so the codebase stays readable as it grows, but the team is too small to run distributed services.

**Options**

| Option | For | Against |
| --- | --- | --- |
| A. Default Laravel layout (`app/Http/Controllers`, `app/Models` …) | Zero setup, every Laravel dev knows it | 19 modules mixed in the same folders; boundaries erode by month 3 |
| B. Modular monolith, plain folders + one service provider per module | Clear boundaries, no extra dependency, Laravel conventions kept | Some manual wiring (routes, migrations, policies per module) |
| C. Modular monolith via `nwidart/laravel-modules` | Generators, module enable/disable | Extra package and its conventions; modules become pseudo-packages with own composer files; more than we need |
| D. Full DDD / hexagonal (Domain, Application, Infrastructure layers in every module) | Maximum isolation from the framework | Heavy ceremony, slows delivery, fights Eloquent |
| E. Microservices | Independent scaling | Network, data consistency, ops cost far beyond an 11-person team |

**Recommended: B.**

**Module layout (example: Identity)**

```
app/
  Modules/
    Identity/
      Actions/            one class per use case: RequestOtp, VerifyOtp, RegisterWithEmail
      Contracts/          interfaces other modules or adapters implement (OtpSender)
      Data/               typed DTOs passed from requests to actions
      Enums/
      Events/  Listeners/  Jobs/
      Exceptions/         domain exceptions with stable error codes
      Http/
        Controllers/App/  Controllers/Admin/
        Requests/  Resources/  Middleware/
      Models/
      Policies/
      Queries/            complex read queries (e.g. OutletSearchQuery)
      Services/           logic reused by several actions
      Database/Migrations/  Database/Factories/  Database/Seeders/
      Routes/app.php  Routes/admin.php
      IdentityServiceProvider.php
  Shared/                 shared kernel (M0): API responses, error handling, localisation,
                          idempotency, logging redaction, base classes
  Integrations/           vendor adapters (ADR-008)
tests/
  Feature/Identity/  Unit/Identity/  Arch/
```

**Request flow:** Route → Middleware → FormRequest (validation + authorize) → Controller builds a DTO → Action (business logic, transaction) → Model / Query → API Resource → JSON. Controllers stay under about 15 lines per method.

**Module rules (enforced by Pest architecture tests)**

- **Actions** own business logic: one use case per class.
- **Services** hold logic reused by several Actions only.
- **Queries** hold complex read operations (search, reports).
- **Controllers** stay thin: validate (FormRequest), call one Action or Query, return a Resource.
- No repositories or other abstraction layers unless there is a clear technical reason, recorded in a new ADR.
- A module writes only its own tables. To change another module's data it calls that module's Action or dispatches an event.
- Reading another module's models through Eloquent relationships is allowed.
- `Shared` depends on no module. Modules never depend on `Integrations` directly, only on `Contracts`.
- No `DB::` facade or raw SQL in controllers; no business logic in models beyond casts, relations, scopes.

**Why it fits Hamma Shift**

- Matches your rules: clean architecture and SOLID without unnecessary complexity (C-11).
- One deploy unit is simplest to operate in a Saudi region at peak; scale by adding identical app containers.
- Alerts or SOS can be extracted later because they already talk through events and contracts.

**Consequences and trade-offs**

- Each module needs a service provider that loads its routes, migrations and policies (a few lines; done once in Step 3).
- Eloquent is our repository. We add a repository interface only where a second storage is real (none in Phase 1).
- `php artisan make:*` puts files in default folders; we move them or use custom stubs.

**Review outcome (8 Dec): Approved.**

- [x] Modular monolith, plain Laravel folders, no module package
- [x] Actions own business logic; Services for logic shared by several Actions; Queries for complex reads; thin controllers
- [x] No repositories or extra abstraction layers without a clear technical reason
- [x] Cross-module reads through relationships; writes only through the owning module

## ADR-002 — MySQL 8 database design and geo search

**Decision:** MySQL 8.4 LTS (InnoDB, `utf8mb4_0900_ai_ci`), ULID primary keys on entities the API exposes, native spatial columns with SRID 4326 for locations and zones, a two-step radius search (spatial-index box filter, then exact distance), and text search behind Laravel Scout using MySQL FULLTEXT (default parser) on search columns built by the article-stripping normaliser N2 (prototype variant V2), which requires innodb\_ft\_min\_token\_size = 2.

**Context.** MySQL 8 is confirmed (C-16). The product is map-first: “outlets within 1 km of me”, “nearest hospital”, “which zone is this point in”. Names are in Arabic and English. Nutrition values must keep their source and verification status (A-10). MySQL 8.0 reached end of life in April 2026 (from memory; please verify), so the 8.x line to use is 8.4 LTS.

### Part 1 — General schema conventions

| Topic | Decision |
| --- | --- |
| Version | MySQL 8.4 LTS, managed service in the Saudi region (ADR-009) |
| Charset / collation | `utf8mb4` / `utf8mb4_0900_ai_ci` (accent- and case-insensitive, handles Arabic) |
| Primary keys | ULID (`char(26)`, Laravel `HasUlids`) on entities exposed in URLs: users, outlets, branches, menu items, diary entries, SOS requests … Auto-increment `bigint` on lookup and pivot tables |
| Foreign keys | Real constraints, `restrict` by default, `cascade` only on owned child rows |
| Time | Stored in UTC (`timestamp`); business day computed in `Asia/Riyadh` |
| Units | In column names and fixed: `energy_kcal`, `protein_g`, `sodium_mg`, `decimal(8,2)` |
| Nutrition provenance | Each nutrition record has `source` (label, lab, partner, reference estimate) and `verification_status` (pending, verified, rejected) |
| Soft deletes | Only on content that admins restore (outlets, items, articles); never on health data (deleted for real, ADR-007) |
| Translations | JSON columns per ADR-006, with generated columns for search and sort |

**Why ULIDs:** sequential IDs in URLs let anyone count users or guess SOS and diary IDs. Policies already block access, but ULIDs remove the guessing and still sort by time. Cost: larger indexes (26 bytes vs 8), acceptable at our size.

### Part 2 — Geo search

| Option | For | Against |
| --- | --- | --- |
| A. `lat` / `lng` decimal columns + Haversine formula in SQL | Simple, portable | No index: full scan of every branch on each search; too slow at peak |
| B. Native `POINT SRID 4326` + `SPATIAL INDEX`; box filter with `MBRContains`, then `ST_Distance_Sphere` | Indexed, accurate, all in MySQL | Must handle MySQL's latitude-first axis order for SRID 4326 |
| C. Push geo search to an external engine (Meilisearch, Elasticsearch) | Fast geo + text together | Extra system to run and sync in Phase 1 |

**Recommended: B.** How a radius search runs:

1. The API receives `lat`, `lng`, `radius` (metres, max 10,000).
2. PHP computes the bounding box around the point.
3. SQL keeps rows whose `location` is inside the box (`MBRContains`, uses the spatial index).
4. SQL computes exact distance with `ST_Distance_Sphere`, drops rows beyond the radius, and sorts by distance.

Zones (Haram central area, Quba …) are `POLYGON SRID 4326` columns; “which zone am I in” uses `ST_Contains`. We use `matanyadaev/laravel-eloquent-spatial` for casts and query helpers, and one `GeoPoint` value object so the axis order is handled in one place only.

### Part 3 — Text search

| Option | For | Against |
| --- | --- | --- |
| A. `LIKE '%term%'` | None needed | No index, poor relevance |
| B. MySQL FULLTEXT on normalised search columns, via Scout's database engine | No extra system; good enough for thousands of outlets and items | Weaker typo tolerance and ranking |
| C. Meilisearch via Scout | Typo-tolerant, fast, good Arabic | One more service to host in KSA and keep in sync |

**Decided for Phase 1: B, implemented as prototype variant V2** (normaliser N2 + FULLTEXT default parser + `innodb_ft_min_token_size = 2`), based on the Step 3.0b results below. Search goes through Laravel Scout, so moving to C later is a configuration change plus a re-index.

**Normalisation never changes stored text.** Original Arabic and English fields are kept exactly as entered. One `ArabicSearchNormalizer` class writes normalised copies into dedicated search columns (`search_ar`, `search_en`) when a record is saved, and normalises the user's query with the same class. Only those columns carry FULLTEXT indexes. Rules: remove diacritics and tatweel; unify أ إ آ ٱ → ا, ة → ه, ى → ي; Urdu/Farsi keyboard ی → ي and ک → ك; Arabic-Indic digits → 0–9; lower-case Latin; and (N2) strip a leading وال / بال / كال / فال / لل / ال when at least 3 letters remain.

### Validation before finalising (first task of Step 3, before any module work)

A throwaway prototype against a real MySQL 8.4 instance, with about 5,000 realistic Arabic and English menu items and 10,000 branch points around Madinah.

**Arabic search scenarios to test**

| Scenario | Example: query vs stored |
| --- | --- |
| Hamza forms | ارز vs أرز |
| Taa marbuta | سلطه vs سلطة |
| Alef maqsura | مقهي vs مقهى |
| Diacritics and tatweel | شَاي vs شاي, عـصير vs عصير |
| Definite article and attached prefixes | سلطة vs السلطة, والسلطة |
| Short words (2 letters) | رز, شاي in short phrases |
| Partial words while typing | دجا → دجاج |
| Mixed language | برجر vs burger |
| False matches the normaliser must not create | Words that differ only by ة/ه or ى/ي with different meanings |

**Variants compared:** FULLTEXT with the default parser, FULLTEXT with the ngram parser, and `LIKE` on the normalised column. Note: the default minimum word length (`innodb_ft_min_token_size`, 3) drops 2-letter Arabic words, so the chosen cloud provider must let us change it (an input to ADR-009).

**Pass criteria:** at least 95% of scenario queries return the expected item in the top 10; no listed false match; p95 under 100 ms at 20,000 items.

**Spatial checks on MySQL 8.4**

- `EXPLAIN` shows the spatial index used for the bounding-box step.
- Latitude/longitude axis order is correct for SRID 4326 (round-trip test on known points).
- `ST_Distance_Sphere` matches known distances within 1%.
- `ST_Contains` places known points inside and outside a test Haram zone polygon.
- Radius search p95 under 50 ms with 10,000 branches.

### Prototype results (Step 3.0b, run locally by you, reported 8 Dec)

**Search** — 33 scenarios, 20,000 synthetic menu items (30 dishes, 14 modifiers), two local MySQL 8.4 containers.

| Variant | Setup | Scenarios passed | Mean recall | Mean precision | False matches | p95 |
| --- | --- | --- | --- | --- | --- | --- |
| **V2 (chosen)** | N2 normaliser, FULLTEXT default parser, min token 2 | 33/33 | 91% | 100% | 0 | 1.6 ms |
| V6 (fallback) | N2 normaliser, FULLTEXT default parser, MySQL default min token 3 | 32/33 | 90% | 97% | 0 | 1.7 ms |

V2 meets every ADR-002 pass criterion (≥ 95% scenarios, 0 false matches, p95 < 100 ms). The other variants are in `search-report.md`.

**Spatial** — all six checks passed on MySQL 8.4: axis order, distance accuracy, spatial index used for the box step, two-step search identical to a full scan, zone containment, latency. Radius search p95 1.7 ms with 10,000 branches.

**What these results do not show**

- **Not production-scale validation.** Data was synthetic and generated from a fixed vocabulary; latency was measured on a local container with one client and no concurrent load. Real Madinah menus, real data volumes and peak load are tested later (ADR-009 load test, ADR-010).
- **Recall is incomplete.** Mean recall was 91%: about 1 in 10 relevant items was not returned. One known cause is by design: the article is not stripped when fewer than 3 letters would remain (e.g. الرز), so a query for رز misses those spellings. FULLTEXT also has no typo tolerance or stemming. Passing all 33 scenarios means a relevant item appeared in the top 10, not that every relevant item was found.
- **MySQL configuration requirement.** V2 needs `innodb_ft_min_token_size = 2`, a server setting that a managed provider must allow (added to the ADR-009 comparison). If it does not, V6 is the fallback: one scenario fewer passed and precision dropped to 97%.
- **Article stripping is only validated on the prototype vocabulary.** Prefixes such as كال and فال are also normal word beginnings (e.g. كالاماري). Both sides are stripped the same way, so matching still works, but rare wrong matches are possible; real-data scenarios will be added to the normaliser tests.
- **Multi-zone index behaviour is not validated.** With one zone the optimiser may skip the zone index; this is re-checked once real zones exist (follow-up).
- **The spatial package was not exercised.** The prototype used raw SQL; `matanyadaev/laravel-eloquent-spatial` must be checked for correct axis order in Step 3 tests (`GeoPoint` round-trip test).

**Escape path:** if real-data recall is not good enough, Meilisearch behind Scout (option C) without changing callers.

**Why it fits Hamma Shift**

- Keeps the confirmed MySQL 8 without bolting on a second database in Phase 1.
- Indexed radius search keeps “near me” fast during Hajj and Ramadan peaks.
- Provenance on nutrition data supports showing “verified” vs “estimated” calories.

**Consequences and trade-offs**

- Spatial and FULLTEXT behave differently in SQLite, so tests must run on MySQL (ADR-010).
- The latitude-first axis order is a known source of bugs; the `GeoPoint` object and tests guard it.
- If search quality falls short, adding Meilisearch means one more managed service in the Saudi region.

**Review outcome (8 Dec): Approved.** The follow-ups below are validation items tracked in the risk table, not open decisions.

- [x] MySQL 8.4 LTS
- [x] ULID primary keys on API-exposed entities
- [x] Normalisation only in dedicated search columns; stored text never changed
- [x] Every nutrition value records its source and verification status (verified or estimated)
- [x] Text search: V2 (N2 normaliser + FULLTEXT default parser, `innodb_ft_min_token_size = 2`), V6 as fallback
- [x] Spatial design (SRID 4326, axis-order long-lat, bounding box + `ST_Distance_Sphere`, `ST_Contains` for zones)

Follow-ups (validation, not decisions): real Madinah data and scenario set; load test at peak; multi-zone index check; spatial package axis-order test; confirm the provider allows `innodb_ft_min_token_size = 2`.

## ADR-003 — Authentication and token strategy

**Decision:** Laravel Sanctum for everything — per-device API tokens for Flutter, cookie (SPA) sessions for the React website and dashboard. One user record holds an optional phone and an optional email (at least one). Logging in works by phone + OTP or email + password. The universal test OTP works only where code allows it and is ignored in production whatever the config says.

**Context.** Confirmed: phone + OTP or email + password, both on one account, users can update their info (C-18); the test OTP rule (C-19). Clients: Flutter (C-15), React website, React dashboard (C-09). Pilgrims often visit for one or two weeks and may change SIM cards.

**Options**

| Option | For | Against |
| --- | --- | --- |
| A. Sanctum: tokens for mobile + cookie sessions for web and dashboard | First-party Laravel, simple, revocable per device, no tokens stored in browsers | Cookie mode needs the API and front-ends on the same parent domain |
| B. Sanctum tokens for all three clients | One mechanism | Tokens in browser storage are exposed to XSS |
| C. Laravel Passport (OAuth2) | Standard for third-party clients | Built for third-party access we don't have; much more setup |
| D. JWT package | Stateless | Hard to revoke; extra package; no benefit over Sanctum here |

**Recommended: A.**

### Identity model

- `users`: `phone` (E.164, unique, nullable), `email` (unique, nullable), `password` (nullable), `phone_verified_at`, `email_verified_at`, `preferred_locale`. A database check plus validation ensure at least one of phone or email exists.
- Phone-only users can add an email (verified by an emailed code) and set a password. Email users can add a phone (verified by OTP).
- A phone or email already used by another account is rejected. No automatic account merging in Phase 1.

### Flows

| Flow | Steps |
| --- | --- |
| Phone login / sign-up | `POST /auth/otp/request {phone}` → `POST /auth/otp/verify {phone, code}` → existing user logged in, or new user created → token or session |
| Email sign-up | `POST /auth/register {email, password, name}` → 6-digit code emailed → `POST /auth/email/verify` |
| Email login | `POST /auth/login {email, password}` |
| Add or change phone / email | Authenticated; new value verified by code before it is saved |
| Password reset | Code to the verified email or phone → new password; all other sessions revoked |
| Logout | Revoke current token or session; “log out all devices” revokes all |

### OTP rules

- All limits live in `config/otp.php`, read from environment variables with safe defaults: code length (6), lifetime (300 s), max wrong attempts (5), resend cooldown (60 s), max sends per destination per hour (5), max requests per IP per hour (20).
- Bounds are validated when the app boots (e.g. lifetime 60–900 s, attempts 3–10, sends per hour 1–10). A value outside its bounds is replaced by the safe default and logged as a security event, so a bad config can never switch limits off.
- Enforced on the server only: a rate limiter keyed by a hash of the destination + purpose, and another keyed by IP. The client cannot influence them.
- Wrong attempts are counted on the OTP row inside a locked transaction (`SELECT … FOR UPDATE`), so parallel guesses cannot exceed the limit.
- Codes are bound to purpose and destination, single use, stored only as a keyed hash (HMAC), compared in constant time.
- Sent through the `OtpSender` contract (ADR-008); email codes use the same engine with an email channel.

### Universal test OTP (C-19)

| Requirement | How it is met |
| --- | --- |
| Controlled by explicit config | `OTP_TEST_MODE=false` by default and `OTP_TEST_CODE`; both must be set |
| Only local, testing, staging | The allowed environments are a constant in code, not an env value. The test code is accepted only if test mode is on **and** `APP_ENV` is in that list |
| Never works in production | In production the check returns false before reading the code; a unit test proves this |
| Fails safely if enabled in production | The app keeps running with real OTP only (no outage of SOS or login); it writes one critical security log entry without the code; the readiness check reports failure; the deploy pipeline refuses to release when the flag is on for production (ADR-009) |
| Never in production responses or logs | No API response ever contains an OTP, in any environment. A log processor masks `otp`, `code`, `password`, `token` keys everywhere. Production uses the real SMS adapter only; the log-only SMS adapter refuses to load in production |

### Tokens and sessions

- Flutter: one Sanctum token per device, stored with device ID, platform, app version, last used time; expires after 90 days; no refresh tokens.
- Website and dashboard: Sanctum SPA cookies (httpOnly, Secure, SameSite=Lax) with CSRF protection.
- Passwords hashed with Argon2id; minimum 8 characters with letters and numbers.

### Device sessions and revocation

| Endpoint | Effect |
| --- | --- |
| `GET /me/devices` | Lists the user's devices and web sessions (platform, last used, current or not) |
| `DELETE /me/devices/{id}` | Revokes that one device's token and removes its push token |
| `POST /auth/logout` | Revokes the current device or session |
| `POST /auth/logout-all` | Revokes all devices and sessions, including the current one |

Password reset and any phone or email change revoke all other devices automatically.

### Account lifecycle

**Creating an account**

| Path | Steps | Account state |
| --- | --- | --- |
| Phone | Request OTP → verify OTP → if no account has this phone, create one with the phone verified | Active at once; name and language completed later |
| Email | Register with email, password, name → 6-digit code emailed → verify | `pending_verification` until verified; login returns `EMAIL_NOT_VERIFIED` with a resend option; unverified accounts deleted after 7 days |

New accounts must accept the current terms and privacy notice; the accepted version is recorded (ADR-007).

**Verifying contact details** — both phone and email are verified by a 6-digit code from the same OTP engine. Purposes: `login`, `verify_email`, `verify_phone`, `change_phone`, `change_email`, `password_reset`. A code for one purpose cannot be used for another.

**Adding or changing a phone or email**

1. The user must have authenticated recently: logged in within the last 15 minutes, or confirms with their password or an OTP to their other verified contact.
2. A code is sent to the new value; the change is saved only after it is verified.
3. The old contact (if any) receives a security notice of the change.
4. All other devices are signed out.
5. A value already used by another account is rejected with a generic message that does not reveal whether the account exists.
6. A contact can be removed only if another verified contact remains. Removing the email also removes the password, because password login needs an email.

**Account recovery**

| Situation | Path |
| --- | --- |
| Forgot password | Code to the verified email (or verified phone) → set a new password → all devices signed out |
| Lost phone, email verified | Log in with email + password → change phone as above |
| Lost phone, no email | Cannot be recovered in Phase 1; the user creates a new account. Staff-assisted recovery is not offered, because staff cannot prove identity safely |

**Open risk — recycled phone numbers.** A prepaid number may be reassigned to someone else, who could then log into the old account by OTP. Proposed mitigation: if a phone-only account has been inactive for more than 180 days, an OTP login starts a fresh account instead, and the old one follows the inactive-account retention rule (ADR-007, pending legal review). Needs your decision.

### Dashboard two-factor authentication (mandatory)

- Every staff account must enrol in TOTP two-factor authentication at first login; without it, admin and partner APIs return `TWO_FACTOR_REQUIRED`.
- 10 one-time recovery codes, stored hashed, shown once.
- Required at every dashboard login; no “remember this device”.
- A super admin can reset another staff member's 2FA; the reset is audited and the staff member is notified.

**Why it fits Hamma Shift**

- Implements both confirmed login methods with one user table and no duplicate accounts.
- Per-device tokens let a pilgrim log out a lost phone; cookies keep browser tokens away from scripts.
- The test OTP is safe by construction, not just by configuration.

**Consequences and trade-offs**

- Cookie sessions need shared parent domain, e.g. `api.`, `www.` and `admin.` under one domain (approval below).
- No refresh tokens: a user logs in again after 90 days.
- SMS cost per OTP; limits and resend cooldown keep it bounded.

**Review outcome (8 Dec): Approved.**

- [x] Sanctum: tokens for Flutter, cookies for web and dashboard
- [x] Universal test OTP only in local, testing and staging
- [x] Dashboard 2FA mandatory
- [x] Individual device-token revocation
- [x] Account lifecycle: creation, verification, contact changes, recovery
- [x] Configurable OTP limits with enforced bounds
- [x] Recycled phone number mitigation (180-day rule; the period itself is pending legal review, ADR-007)
- [x] One parent domain for API, website and dashboard (the domain name is still to choose)
- [x] 90-day mobile token lifetime, no refresh tokens

## ADR-004 — Authorization: roles, permissions and policies

**Decision:** `spatie/laravel-permission` for roles and named permissions, checked inside Laravel Policies that also apply ownership rules. Roles are few; permissions are fine-grained. Guests are unauthenticated users, not a role; companions (Phase 3) are a relationship, not a role.

**Context.** Three API groups (app, admin, partner). Staff need different powers (content, nutrition verification, SOS queue). Users must only see their own diary, health profile and SOS. Partners (Phase 2) see only their own outlets. Health data needs extra care (ADR-007).

**Options**

| Option | For | Against |
| --- | --- | --- |
| A. Policies + a `role` enum column on users | No package, very simple | Permissions hard-coded per role; changing who can do what needs a deploy |
| B. `spatie/laravel-permission` + Policies | De-facto standard, roles and permissions editable from the dashboard, cached | One package; must keep permission names tidy |
| C. Full ABAC / policy engine | Very flexible | Far more than we need |

**Recommended: B.**

**Phase 1 roles**

| Role | Who | Main powers |
| --- | --- | --- |
| `user` | Every registered visitor or pilgrim (default) | Own profile, diary, activity, SOS, notifications |
| `content_editor` | Staff | Articles, campaigns, facilities |
| `nutrition_reviewer` | Staff | Menu items, nutrition data, verification queue, imports |
| `health_operator` | Staff | SOS queue and status updates; sees only the SOS medical summary the user consented to share |
| `admin` | Staff | All of the above plus users, roles, settings, outlets |
| `super_admin` | 1–2 people | Everything, including role management and audit logs |

Added later: `partner` (Phase 2), group leader as a relationship (Phase 3).

**Rules**

- Permission names follow `module.action`, e.g. `outlets.update`, `nutrition.verify`, `sos.manage`. Seeded in code; the dashboard can assign them to roles.
- Every model has a Policy. FormRequests call `authorize()`; controllers never check roles directly.
- Ownership is enforced in the Policy of every user-owned model (diary, water, activity, health profile, devices, SOS): \`view\`, \`update\` and \`delete\` compare the record's owner with the authenticated user. List endpoints also scope their query to the owner, but the Policy remains the rule; tests cover both.
- Staff can never read health profiles, diaries or readings. The only exception: a \`health\_operator\` can see an SOS's medical snapshot, only if the user gave \`sos\_share\` consent, only while that SOS is open (plus 24 hours), and every view is logged (ADR-007).
- `super_admin` bypasses checks through `Gate::before`, but every super admin action is audited.
- Public read endpoints (directory, nutrition, facilities, articles) allow guests (A-05).
- Admin and partner API groups refuse tokens and accept only dashboard sessions with 2FA completed.

**Why it fits Hamma Shift**

- Staff powers can change without a deploy, which matters during seasons when teams change.
- Policies keep ownership logic in one place per model and are easy to test.

**Consequences and trade-offs**

- Permission cache must be cleared on role changes (the package does this).
- City-level scoping of staff (Madinah vs Makkah) is not built now; added when we expand (Phase 3).

**Review outcome (8 Dec): Approved.**

- [x] `spatie/laravel-permission` + Policies
- [x] Ownership checks enforced at Policy level
- [x] Health data inaccessible to staff except explicitly consented SOS information
- [x] The six Phase 1 roles, guest read access (A-05), one dashboard login (A-06)

## ADR-005 — API conventions

**Decision:** REST over JSON, versioned in the URL (`/api/v1/...`), three route groups, Laravel API Resources for success responses, one error shape with stable codes, cursor pagination for app lists and page pagination for admin tables, `spatie/laravel-query-builder` style filters, and an `Idempotency-Key` header on critical writes.

**Context.** Flutter, React web and React dashboard all consume the API; mobile needs all search and filtering (C-10). You own the design and documentation; the Flutter developer reviews it (C-21). Pilgrims' networks are often congested, so clients retry.

### Versioning and route groups

| Group | Prefix | Clients | Auth |
| --- | --- | --- | --- |
| App | `/api/v1/app` | Flutter, website | Guest or user (token or cookie) |
| Admin | `/api/v1/admin` | Dashboard | Staff session + 2FA |
| Partner (Phase 2) | `/api/v1/partner` | Dashboard | Partner session |

Options considered: URL versioning (chosen: visible, easy for Flutter and caches) vs header versioning (cleaner URLs, harder to debug). A breaking change creates `v2`; `v1` stays at least 12 months, announced with `Deprecation` and `Sunset` headers.

### Response format

Success (Laravel's default Resource wrapping):

```json
{
  "data": { "id": "01JF…", "name": "…", "energy_kcal": 420.0 },
  "meta": { },
  "links": { }
}
```

Error (every error, every status):

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Localised human message",
    "details": { "phone": ["The phone format is invalid."] },
    "request_id": "9f1c…"
  }
}
```

- `code` is a stable UPPER\_SNAKE string Flutter can switch on (`OTP_EXPIRED`, `OTP_TOO_MANY_ATTEMPTS`, `UNAUTHENTICATED`, `FORBIDDEN`, `NOT_FOUND`, `RATE_LIMITED`, `IDEMPOTENCY_CONFLICT`, `SERVER_ERROR`).
- Status codes: 200, 201, 204, 401, 403, 404, 409, 422, 429, 500, 503.
- No stack traces, SQL or internal class names outside local.

Options considered: JSON:API (strict, verbose, heavy for Flutter) vs Laravel Resources with our error envelope (chosen: native, light, documented by Scramble).

### Field rules

- `snake_case` keys; IDs are ULID strings; timestamps ISO 8601 in UTC (`2026-12-08T19:45:00Z`).
- Units in names (`energy_kcal`, `distance_m`); numbers as numbers, not strings.
- Translated text returned in the request's locale (ADR-006).

### Pagination, filtering, sorting

| Need | Convention |
| --- | --- |
| App lists (outlets near me, diary history, notifications) | Cursor: `?cursor=…&per_page=20` (max 50); `meta.next_cursor` |
| Admin tables | Page: `?page=2&per_page=25` (max 100); `meta.total` |
| Filters | `?filter[category]=cafe&filter[max_kcal]=500&filter[healthy]=1` — only allow-listed filters per endpoint |
| Sort | `?sort=-rating,distance` |
| Includes | `?include=branches,badges` — allow-listed |
| Geo | `?lat=24.4672&lng=39.6111&radius=1000` (metres, max 10,000) |
| Text search | `?q=سلطة` |

### Idempotency

Idempotency is stored in **MySQL, not Redis**, so it survives a Redis outage or restart. One mechanism for every idempotent endpoint keeps the code simple.

- Required `Idempotency-Key` header (client-generated UUID) on `POST` for SOS, diary entries and activity sync.
- Table `idempotency_keys`: user, scope (endpoint), key, request hash (SHA-256 of the normalised body), status (`processing`, `completed`), response status and body, created resource reference, expiry. Unique index on (user, scope, key).
- Flow, inside one database transaction together with the business write:
  1. Insert the key row with status `processing`. The unique index makes a parallel duplicate fail at the database level.
  2. Run the Action (e.g. create the SOS).
  3. Store the response and mark the row `completed`; commit. The SOS and its key commit together or not at all.
- Replays: same key and same body → the stored response; same key, different body → `409 IDEMPOTENCY_CONFLICT`; same key still processing → `409 IDEMPOTENCY_IN_PROGRESS` with `Retry-After`.
- Retention: SOS keys 30 days, other keys 24 hours; purged by a scheduled job.
- Extra SOS business guard, independent of the key: if the user already has an open SOS created in the last 10 minutes, the API returns that SOS instead of creating another. This covers a client that retries with a new key.
- Stored responses never contain health data (an SOS response returns its ID, status and timestamps only).

### Other headers

- `Accept-Language: ar|en` (ADR-006); `X-Request-Id` accepted or generated, echoed and logged.
- Rate limit headers on throttled routes; `ETag` on public directory reads.

**Why it fits Hamma Shift**

- Flutter gets one predictable error shape and stable codes, which keeps the mobile code simple.
- Cursor pagination stays fast and stable on large, changing lists; admin tables still get totals.
- Idempotency stops duplicate SOS requests when a weak network retries.

**Consequences and trade-offs**

- We override Laravel's default validation error format in the exception handler (once, in `Shared`).
- Every filter must be allow-listed per endpoint; nothing is filterable by accident.

**Review outcome (8 Dec): Approved.**

- [x] URL versioning and the three route groups
- [x] Success and error envelopes
- [x] Cursor pagination for app lists, page pagination for admin tables
- [x] Design-first contract per module, reviewed by the Flutter developer (ADR-010)
- [x] Durable idempotency in MySQL
- [x] SOS business guard: reuse an open SOS from the last 10 minutes
- [x] Website and Flutter share the `app` group (A-07)
- [x] `spatie/laravel-query-builder` filter syntax

## ADR-006 — Arabic and English localisation

**Decision:** translatable content in JSON columns via `spatie/laravel-translatable`; the app API returns one language chosen by `Accept-Language` with a fallback; the admin API returns all translations for editing. System messages live in Laravel `lang/ar` and `lang/en` files. Arabic is the default and fallback language.

**Context.** Launch languages are Arabic and English (C-20); more languages come later (Urdu, Indonesian, Turkish …). Translated fields include outlet, menu item, facility, category and article texts. Error and notification messages must be translated too.

**Options**

| Option | For | Against |
| --- | --- | --- |
| A. Fixed columns (`name_ar`, `name_en`) | Simple, indexable | Every new language needs migrations on every table |
| B. JSON column per field (`name: {"ar": …, "en": …}`) via `spatie/laravel-translatable` | New languages without migrations; one row per entity | JSON is not directly indexable — solved with generated columns |
| C. Separate translation tables (`outlet_translations`) | Normalised, indexable | Extra joins on every read, more code |

**Recommended: B.**

**Rules**

- Locale resolution order: `Accept-Language` header → user's `preferred_locale` → `ar`. Unsupported values fall back to `ar`.
- Fallback for content: requested locale → the other launch language, so a field is never empty in the response.
- Admin and partner input: Arabic and English are both required for every translatable field (outlets, items, facilities, categories, articles, emergency texts); validation rejects a record missing either language. The fallback rule above stays only as a safety net for legacy or partially imported data.
- Original Arabic and English content is stored and returned exactly as entered. Normalisation is applied only to dedicated search columns (`search_ar`, `search_en`) written by the shared `ArabicSearchNormalizer` on save, and to the user's query (ADR-002).
- Error codes stay in English constants; their `message` is translated.
- Notifications (push, SMS, email) are sent in the user's `preferred_locale`.
- The API returns Western digits and ISO dates; the clients handle Arabic digits, RTL and formatting.
- Business day boundaries (daily calorie totals) use `Asia/Riyadh`.

**Normalisation tests.** The normaliser has its own unit test table: every rule from ADR-002 with an expected output, plus pairs that must stay different, so a rule never creates a wrong match. A test also asserts that saving a record never changes its stored name or description. The ADR-002 prototype supplies the real-data cases.

**Why it fits Hamma Shift**

- Adding Urdu or Indonesian in Phase 3 needs no schema change.
- Fallback means a Flutter screen never shows a blank outlet name.

**Consequences and trade-offs**

- Search columns must be refreshed when a translated field changes (handled on model save, plus a re-index command).
- Raw SQL on JSON fields is awkward; we access them through the model's translation helpers.
- Requiring both languages roughly doubles data-entry effort for the Madinah menu import (15,000+ items); the bulk import template and verification queue must check both columns.

**Review outcome (8 Dec): Approved.**

- [x] JSON translations via `spatie/laravel-translatable`
- [x] Arabic as default and fallback locale
- [x] Original content never changed; normalisation only in dedicated search fields
- [x] Normalisation covered by tests, including wrong-match cases
- [x] Arabic and English both required for every translatable field
- [x] Daily totals computed in `Asia/Riyadh` time

## ADR-007 — Health data protection: encryption, consent, audit, deletion

**Decision:** classify data into three levels; encrypt sensitive health fields at the application level with Laravel's encrypted casts; record consent per purpose with policy version; log every access to health data in an append-only table; delete user data for real through a per-module eraser after a grace period. All data stays in the Saudi region (C-17).

**Context.** Health data (conditions, allergies, medications, readings, SOS medical summary) is sensitive personal data under the Saudi Personal Data Protection Law. A leak would be serious for users and for the project. The exact legal obligations need confirmation by your legal counsel; this ADR sets the technical controls.

### Data classes

| Class | Examples | Controls |
| --- | --- | --- |
| Sensitive health | Conditions, allergies, medications, weight, readings, SOS medical summary | Encrypted columns, consent required, access logged, never in logs or analytics |
| Personal | Name, phone, email, location in an SOS, diary entries | Access by owner and authorised staff only, masked in logs |
| Public | Outlets, menus, nutrition, facilities, articles | Normal controls |

### Encryption

| Option | For | Against |
| --- | --- | --- |
| A. Disk / database encryption at rest only (cloud default) | Free, no code | A database dump or SQL access reads everything in clear |
| B. A + Laravel `encrypted` casts on sensitive columns | Clear text only inside the app; simple; supports key rotation (`APP_PREVIOUS_KEYS`) | Encrypted columns can't be searched, sorted or indexed |
| C. A + external key management service with per-record keys | Strongest | Complex; depends on provider KMS features |

**Recommended: B**, with one refinement: sensitive health columns use a **dedicated health encryption key**, separate from `APP_KEY`, through a small custom cast built on Laravel's encrypter. A leak or rotation of `APP_KEY` (sessions, cookies) then never touches health data, and each key can be rotated on its own. Keys live in the provider's secret manager or KMS; TLS everywhere, including app-to-database. We never search health fields, so losing indexing on them is acceptable.

### Consent

- `consents` table: user, purpose, policy version, granted at, withdrawn at, channel.
- Phase 1 purposes: `health_profile` (store and use health data for personalisation), `sos_share` (share medical summary and location with responders during an SOS), `emergency_contacts` (notify contacts).
- Without `health_profile` consent the user can still use the directory and diary; health fields are not stored.
- Withdrawing consent stops processing and deletes the related data.

### Audit

- `health_access_logs` (append-only): who, whose data, which fields or record, why (endpoint or action), when, request ID.
- Staff changes to any record: `spatie/laravel-activitylog`, without sensitive values in the change log.
- Security events (logins, OTP failures, role changes, test-OTP flag in production) go to a separate security log channel.

### Withdrawing consent vs deleting the account

|  | Withdraw one consent | Delete the account |
| --- | --- | --- |
| Scope | Data for that purpose only | All of the user's data in every module |
| Account | Stays active; directory, diary and other features keep working | Disabled immediately; erased after the grace period |
| `health_profile` | Health fields (conditions, allergies, medications, readings) hard-deleted at once; personalisation stops | Erased with everything else |
| `sos_share` | Future SOS requests carry no medical snapshot; snapshots on past SOS records follow the SOS retention rule | Erased with everything else, subject to SOS retention |
| `emergency_contacts` | Contacts deleted; no one is notified in an SOS | Erased |
| Consent history | The grant and withdrawal stay as proof of what the user agreed to | Kept only as long as legally required (pending legal review), then deleted |
| Undo | User can grant again; deleted data must be re-entered | Possible only during the grace period, by logging in and confirming cancellation |

### SOS data access

- At SOS creation the backend stores a **snapshot**: location, name, phone, and, only if `sos_share` consent is active, a medical summary (conditions, allergies, medications), encrypted with the health key. Responders never read the live health profile.
- `health_operator` staff can open an SOS only while it is open, plus 24 hours after closure; after that only the user and super admins (for audits) can see it.
- Emergency contacts receive name, time and a location link, never medical data.
- Every staff view of an SOS is written to the access log.
- How long SOS records are kept is pending legal review (incident records may have to be retained).

### Key management and rotation

| Key | Protects | Rotation |
| --- | --- | --- |
| Health key | Health columns and SOS snapshots | Every 12 months, and at once if compromise is suspected |
| `APP_KEY` | Sessions, cookies, other encrypted values | Every 12 months via `APP_PREVIOUS_KEYS`, and at once if compromise is suspected |
| OTP HMAC key | OTP hashes | With `APP_KEY`; old codes simply expire |

Rotation procedure: add the new key, keep the old one as a previous key for decryption, run a queued re-encryption command in batches, verify counts, then remove the old key. Keys are only readable by the application's runtime identity; key backups stay in the KMS or secret manager.

### Access auditing

- `health_access_logs` records every staff or system access to health data and SOS snapshots: actor, subject user, data category, record, action (read, export, delete), endpoint or job, request ID, IP, time.
- A user's access to their own data is not logged (noise); changes to it are.
- Append-only: the model refuses updates and deletes, no API can change it, and the table is exported daily to locked object storage in the region.
- A monthly report of staff access to health and SOS data goes to the data protection lead.
- Retention of these logs is pending legal review.

### Account deletion

1. User requests deletion → account disabled, all devices signed out, confirmation sent.
2. Grace period (proposed 14 days, pending legal review): the user can cancel by logging in.
3. A queued job calls every module's `UserDataEraser` (idempotent, safe to re-run) and records completion without personal data.
4. Data that must legally be kept (if any, e.g. SOS incident records) is detached from the identity and kept only for its required period.
5. The user's ULID is added to a **deletion ledger** (ID and date only).

### Backups

- Encrypted, in the Saudi region, retention proposed 35 days (pending legal review).
- Deleted users disappear from backups as old backups expire.
- After any restore, the deletion ledger is replayed so already-deleted users are erased again before the system goes live.

### Data export

A queued job builds a JSON file of the user's own data, available through a time-limited link.

### Pending legal review (not approved requirements)

| Item | Proposed value |
| --- | --- |
| Deletion grace period | 14 days |
| Backup retention | 35 days |
| Unverified email accounts deleted after | 7 days |
| Inactive account rule (recycled phones, ADR-003) | 180 days of inactivity |
| SOS record retention | To be set by legal |
| Consent history and access log retention | To be set by legal |

**Why it fits Hamma Shift**

- Protects the most sensitive data with controls that are built in from the first migration, as you asked (C-13).
- Keeps the app usable without health consent, which lowers the barrier for pilgrims.

**Consequences and trade-offs**

- Losing the health key makes health fields unreadable: it needs a secure backup in the KMS and the rotation procedure above.
- Analytics on health data must use aggregated, anonymised exports, never raw columns.

**Review outcome (8 Dec): Partly approved.** All engineering controls are approved; every period in the legal table stays pending legal review.

- [x] Application-level encryption
- [x] Consent records per purpose
- [x] Dedicated health encryption key, separate from `APP_KEY`
- [x] Consent withdrawal vs account deletion rules
- [x] SOS snapshot and staff access window (open + 24 hours)
- [x] Key rotation every 12 months and the rotation procedure
- [x] Access auditing design and monthly staff-access report
- [x] Deletion ledger replayed after backup restores
- [ ] Legal review of all periods in the pending-legal table

## ADR-008 — Integrations, queues and domain events

**Decision:** every external service is an interface (contract) with one adapter per vendor plus a fake for tests, chosen by config. Slow or external work runs on Redis queues managed by Laravel Horizon, with a dedicated SOS queue. Modules communicate through Laravel events dispatched after the database commit, handled by queued listeners; critical events (SOS) also go through a transactional outbox so a saved emergency can never be lost.

**Context.** Phase 1 needs SMS (OTP), push, email and food/barcode data; later weather, Red Crescent, Ministry of Health and Nafath. Vendors are not chosen yet. During peaks, SOS must never wait behind bulk imports or marketing pushes.

### Integrations

| Option | For | Against |
| --- | --- | --- |
| A. Call vendor SDKs directly in actions | Fastest to write | Vendor lock-in everywhere; hard to test |
| B. Contract + adapters + fakes, bound by config | Swap vendors by config; tests never call real services; matches SOLID (C-11) | One interface and binding per integration |

**Recommended: B.**

- Contracts in the owning module (e.g. `Identity/Contracts/OtpSender`); adapters in `app/Integrations/{Vendor}`.
- Phase 1 contracts: `SmsSender`, `PushSender`, `ProductNutritionLookup`. Email uses Laravel Mail (already pluggable).
- Drivers per environment: `log` (local only, refused in production), `fake` (tests), real vendor (staging and production).
- Every outbound HTTP call: timeout 5 s, 2 retries with backoff on network errors, logged with vendor, duration and status (no personal data).
- Inbound webhooks (Phase 3) are verified by signature before any processing.

### Queues

| Queue | Contents | Notes |
| --- | --- | --- |
| `critical` | SOS fan-out | Own Horizon worker pool, never shared |
| `high` | OTP, transactional push and SMS |  |
| `default` | Search indexing, daily summaries, domain event listeners |  |
| `low` | Imports, image processing, data export, account deletion |  |

- Redis + Horizon (A-14); failed jobs stored and alerted; jobs are idempotent and receive IDs, not full models with health data.
- Scheduler runs once per cluster (`onOneServer`) for periodic tasks.

### Domain events

| Option | For | Against |
| --- | --- | --- |
| A. Laravel events dispatched after commit, queued listeners | Loose coupling, native, no infrastructure | If the queue push fails after commit (Redis down, process killed), the event is lost |
| B. A for normal events + **transactional outbox** for critical events | Critical events are saved in the same transaction as the data and delivered later even if Redis fails | One table and one relay command |
| C. Database queue driver for the critical queue (job row in the same transaction) | Atomic without a custom table | Horizon does not manage database queues, so SOS jobs would be monitored separately |
| D. Message broker (RabbitMQ, Kafka) + outbox | Guaranteed delivery across services | Another system to run; we have no microservices |

**Recommended: B.** Normal events (`UserRegistered`, `HealthProfileUpdated`, `DiaryEntryLogged`, `ActivitySynced`, `MenuItemVerified`, `OutletPublished`) use Laravel events after commit. Critical events (`SosRequested`, `SosStatusChanged` in Phase 1) go through the outbox. Events carry IDs only.

### Transactional outbox for critical events

- Table `outbox_messages`: ID (ULID), type, aggregate type and ID, payload (IDs only), status (`pending`, `dispatched`), attempts, next attempt time, dispatched time, last error (no personal data).
- The SOS row, its idempotency key (ADR-005) and its outbox row are written in **one database transaction**. If the transaction commits, the SOS and the promise to deliver it both exist.
- **Fast path:** right after commit, the request pushes the job to the `critical` queue and marks the row `dispatched`.
- **Safety net:** an `outbox:relay` command runs every 5 seconds (Laravel sub-minute scheduling, one server). It picks `pending` rows older than 5 seconds with `SELECT … FOR UPDATE SKIP LOCKED` and dispatches them, with retries and backoff. SOS messages are never abandoned: they keep retrying and alert after 30 seconds.
- **No duplicates downstream:** each consumer records the outbox message ID; SOS notifications are tracked per recipient and channel in `sos_notifications` with a unique key, so a re-delivered message never notifies someone twice, and a failed SMS to one contact is retried alone.
- **Redis fully down:** the SOS is still saved and the API still answers `201`. The operator dashboard reads open SOS requests directly from MySQL, not from the queue, so operators still see them. The Flutter app always shows the 997 call button regardless.

Any future event whose loss would cause harm (for example Phase 2 urgent health alerts) opts into the outbox the same way.

**Why it fits Hamma Shift**

- Vendors can be chosen later without blocking development.
- A separate SOS queue keeps emergencies fast even when imports or broadcasts are running.

**Consequences and trade-offs**

- Redis is important but no longer a single point of failure for SOS: use a managed, highly available Redis, and alert when the outbox has pending SOS messages.
- Listeners must tolerate running twice (retries).

**Review outcome (8 Dec): Partly approved.** The architecture is approved; only the vendor choices remain.

- [x] Contracts + adapters + fakes for every external service
- [x] Redis + Horizon with dedicated queues, including a separate `critical` queue
- [x] Transactional outbox for SOS events, with fast path and 5-second relay
- [x] Per-recipient SOS notification tracking (`sos_notifications`)
- [x] Operator SOS queue reads from MySQL, not from Redis
- [ ] Vendors: SMS gateway, push (Firebase assumed), email, product nutrition source

## ADR-009 — Hosting, environments, CI/CD and observability

**Decision:** one Docker image runs every role (API, Horizon workers, scheduler) on a managed container service in a Saudi cloud region, with managed MySQL 8.4, managed Redis, S3-compatible object storage and a CDN/WAF in front. Four environments. CI on every pull request; automatic deploy to staging; manual approval for production. Logs, errors and metrics stay inside the Saudi region.

**Context.** Hosting must be in a Saudi cloud region (C-17); the provider is not chosen yet. Traffic peaks 10–20× during Ramadan and Hajj. You run the backend with a small team, so operations must be simple.

### Runtime

| Option | For | Against |
| --- | --- | --- |
| A. Virtual machines with Nginx + PHP-FPM, provisioned by hand or a tool | Familiar, cheap | Manual scaling and patching; drift between servers |
| B. Docker image on a managed container service (or managed Kubernetes if that is what the provider offers) | Same image everywhere, autoscaling, rolling deploys | Container knowledge needed; depends on provider features |
| C. Self-managed Kubernetes | Full control | Heavy to operate for this team |

**Recommended: B.** The image runs Nginx + PHP-FPM (simplest, well understood). Laravel Octane is a later option if profiling shows we need it.

| Component | Choice |
| --- | --- |
| API | 2+ stateless containers behind a load balancer; autoscale on CPU and request rate |
| Workers | Horizon containers; separate pool for `critical` |
| Scheduler | One container |
| Database | Managed MySQL 8.4, high availability, point-in-time recovery, TLS, read replica later |
| Cache / queues | Managed Redis with replication |
| Files | S3-compatible object storage in the region + CDN |
| Edge | WAF, TLS, DDoS protection, rate limits at the edge |
| Secrets | Provider secret manager; never in the repo or image |

### Provider selection (deferred)

No provider is chosen until candidates are compared on what they actually offer in a Saudi region today. The comparison is recorded as an update to this ADR.

| Capability | What Hamma Shift needs |
| --- | --- |
| Managed MySQL 8.4 | High availability, point-in-time recovery, TLS, and permission to set `innodb_ft_min_token_size` and ngram parameters (ADR-002) |
| Managed Redis 7 | Replication and automatic failover |
| Containers | Managed container service or managed Kubernetes, autoscaling, rolling deploys |
| Object storage + CDN | S3-compatible, in region, CDN edge in Saudi Arabia |
| KMS / secret manager | Customer-managed keys, rotation, access audit (ADR-007) |
| In-region observability | Logs, metrics and alerting in region; ability to self-host error tracking |
| Compliance | Saudi cloud regulatory licensing and national cybersecurity controls (to verify per provider) |
| Operations | SLA, local support, cost at normal load and at 10–20× peak |

### Environments

| Environment | Purpose | Test OTP |
| --- | --- | --- |
| `local` | Developer machines with Docker (Laravel Sail) | Allowed |
| `testing` | CI test runs | Allowed |
| `staging` | Production-like, Saudi region, Flutter integration and UAT | Allowed |
| `production` | Live | Never (ADR-003) |

### CI/CD pipeline

1. On each pull request: install, Pint (style), Larastan (static analysis), Pest with MySQL 8.4 and Redis services, architecture tests, `composer audit`, OpenAPI generation and breaking-change check (ADR-010).
2. Merge to `main`: build the Docker image, tag it with the commit, deploy to staging, run migrations, smoke tests.
3. Release tag: manual approval → production config check (fails if `OTP_TEST_MODE` is on, debug is on, or a log/fake driver is set) → migrations → rolling deploy → health checks.
4. Rollback by redeploying the previous image; migrations are written to be backward compatible for one release.

Peak readiness: load test staging at 2× the expected peak before each season; change freeze 4 weeks before Hajj.

### Observability

- Structured JSON logs to stdout with request ID, user ID (not phone or email) and masked fields; shipped to the provider's log service in the region.
- Error tracking: hosted error services such as Sentry SaaS store data outside Saudi Arabia, which conflicts with C-17. Options: self-host Sentry or GlitchTip in the region, or use the provider's native tooling.
- Metrics and alerts: request rate, p95 latency, error rate, queue length per queue (SOS queue alert at more than 0 waiting for 30 s), database and Redis health.
- Laravel Pulse for application insight (stored in our own database).
- Health endpoints: `/up` (liveness) and a readiness check covering database, Redis and the production config check.

**Why it fits Hamma Shift**

- Autoscaling identical containers is the simplest answer to seasonal peaks.
- Keeping logs and errors in-region avoids moving personal data abroad by accident.

**Consequences and trade-offs**

- Final setup depends on what the chosen Saudi provider offers (managed containers, Redis, KMS).
- Self-hosting error tracking adds one service to run.

**Review outcome (8 Dec): Partly approved.**

- [x] Docker image + managed infrastructure in a Saudi region
- [x] Git hosting and CI: GitHub with GitHub Actions
- [ ] Cloud provider — deferred until the capability comparison above is done
- [ ] Error tracking kept in region (self-hosted Sentry/GlitchTip or provider-native)
- [ ] Production releases by tag with manual approval

## ADR-010 — Testing strategy and API documentation

**Decision:** Pest for all tests, run against real MySQL 8.4 and Redis in CI. Every endpoint gets feature tests; every Action gets unit tests; architecture tests enforce module rules. API docs follow a short design-first review with the Flutter developer, then OpenAPI is generated from code by Scramble and checked for breaking changes in CI.

**Context.** You design and document the API; the Flutter developer reviews it and confirms integration needs (C-21). Tests must cover validation, authorization and resources for every module (C-12). Spatial and FULLTEXT features behave differently outside MySQL (ADR-002).

### Testing

| Layer | What | Tooling |
| --- | --- | --- |
| Architecture | Module boundaries, no `dd`/`dump`, controllers only call Actions, `Shared` depends on no module | Pest arch tests |
| Unit | Actions, services, value objects (`GeoPoint`, Arabic normaliser), test-OTP guard | Pest |
| Feature | Every endpoint: success, validation errors, 401, 403, 404, idempotency, response shape | Pest + `RefreshDatabase` on MySQL |
| Integration | Adapters against fakes; real vendor calls only in a manual staging check | Pest, `Http::fake()` |
| Performance | No N+1 queries (`Model::preventLazyLoading()` in tests), query count assertions on list endpoints | Pest |
| Load | Search, diary and SOS at 2× peak before each season | k6 against staging |

- Coverage target: 80% for Actions and Services; no target for glue code.
- Factories and seeders for every model, plus a Madinah demo seed (outlets, items, facilities) for staging and Flutter testing.
- SQLite is not used for tests because spatial and FULLTEXT behaviour differs.

### Required test scenarios

| Category | What every relevant module must prove |
| --- | --- |
| Failure scenarios | Expected error code and status for each failure path: expired or reused OTP, locked OTP, unverified email, invalid filters, missing consent, closed SOS, oversized radius |
| Authorization | An endpoint × role matrix: guest, user, other user (ownership), each staff role, staff without 2FA. Every endpoint is tested for allowed and denied cases; staff can't read health data; SOS snapshot only with consent and within the access window |
| Concurrency | Parallel OTP verification never exceeds the attempt limit; two identical SOS requests at once create one SOS; parallel idempotent diary writes create one entry; parallel contact changes can't give two accounts the same phone |
| Idempotency | Replay returns the stored response; different body returns `IDEMPOTENCY_CONFLICT`; in-progress returns `IDEMPOTENCY_IN_PROGRESS`; keys survive a Redis flush (MySQL storage); expired keys are purged |
| Integration failures | SMS timeout and 5xx, push provider errors, email failure: user gets a clean error or retry, nothing is lost, no personal data in logs. Redis down during an SOS: SOS saved, outbox relay delivers after Redis returns, no duplicate notifications |
| Security rules | Test OTP rejected when `APP_ENV=production` even with the flag on; no OTP, password, token or health field in any log line or response; config bounds replace unsafe OTP values |
| Data protection | Consent withdrawal erases the right data only; account deletion runs every module eraser; deletion ledger replay after restore |

**How concurrency is tested.** Two layers: (1) feature tests that open a second database connection to interleave transactions and assert the database rejects the duplicate (unique keys, row locks); (2) a small concurrency suite in CI that sends parallel HTTP requests with `Http::pool` to the app running in Docker (Nginx + PHP-FPM, several workers) against real MySQL and Redis, then checks the final database state. Suite (2) runs on merges to `main` and before releases.

### API documentation

| Option | For | Against |
| --- | --- | --- |
| A. Hand-written OpenAPI first, code follows | Contract fixed before code | Spec and code drift unless heavily tested |
| B. Code first, docs generated by Scribe (annotations) | Mature, Postman export | Relies on docblock annotations that go stale |
| C. Short design review first, then generated by Scramble from FormRequests and Resources | Docs always match code; little annotation | Needs typed Resources and FormRequests (which we want anyway) |

**Recommended: C.**

Per module:

1. You write a one-page endpoint design (paths, request and response examples, error codes) in `docs/api/{module}.md`.
2. The Flutter developer reviews it and confirms integration needs.
3. We build; Scramble generates the OpenAPI 3.1 spec from code.
4. CI compares the spec to the last release and fails on unannounced breaking changes.
5. Docs are published on staging only (behind login), with a Postman collection exported from the spec.

**Why it fits Hamma Shift**

- Real-MySQL tests catch geo and Arabic search bugs before Flutter sees them.
- The Flutter developer reviews a short design before code exists, and the final spec can never drift from the code.

**Consequences and trade-offs**

- CI runs slower with MySQL than with SQLite (minutes, acceptable).
- Scramble needs typed Resources and explicit return types to describe responses accurately.

**Review outcome (8 Dec): Approved.**

- [x] Pest, real MySQL and Redis in tests, architecture tests
- [x] Scramble, after a design-first page reviewed by the Flutter developer
- [x] Failure, authorization, concurrency, idempotency and integration-failure tests (table above)

## ADR-011 — Laravel, PHP and package versions

**Decision:** target **Laravel 13** on **PHP 8.4**, **MySQL 8.4 LTS** and Redis 7, provided every required package supports Laravel 13. Each package's compatibility is verified before installation, and exact stable versions are pinned in `composer.lock`.

**Context.** Web search was not available while writing this, so versions are from my knowledge (to June 2026) and must be confirmed with `composer` on the day. Laravel 12 was released in February 2025; Laravel 13 was planned for early 2026. Fewer packages mean fewer upgrade problems over a multi-year project.

**Runtime**

| Component | Choice | Reason |
| --- | --- | --- |
| Laravel | 13.x | Your target; 13.46.0 was the version resolved in the compatibility check |
| PHP | 8.4 | Your choice; supported by Laravel 13 (to confirm in the check below) |
| MySQL | 8.4 LTS | ADR-002 |
| Redis | 7.x (or a Redis-compatible managed service) | ADR-008 |
| Composer | 2.x |  |

**Production packages**

| Package | Purpose | ADR |
| --- | --- | --- |
| `laravel/sanctum` | Tokens and SPA sessions | 003 |
| `laravel/horizon` | Queue workers and monitoring | 008 |
| `laravel/scout` | Search abstraction (database engine first) | 002 |
| `laravel/pulse` | Application insight | 009 |
| `spatie/laravel-permission` | Roles and permissions | 004 |
| `spatie/laravel-translatable` | Arabic/English JSON fields | 006 |
| `spatie/laravel-query-builder` | Filters, sorts, includes | 005 |
| `spatie/laravel-medialibrary` | Images for outlets, items, articles | 001 |
| `spatie/laravel-activitylog` | Staff change audit | 007 |
| `matanyadaev/laravel-eloquent-spatial` | MySQL spatial columns and queries | 002 |
| `propaganistas/laravel-phone` | E.164 phone validation and formatting | 003 |
| `pragmarx/google2fa-laravel` | TOTP two-factor for staff | 003 |
| `dedoc/scramble` | OpenAPI generation | 010 |
| `openspout/openspout` | Excel (`.xlsx`) menu import (added 9 Dec 2026, Step 3.7, approved by the API owner) | 001 addendum |

**Development packages:** `pestphp/pest` (+ Laravel and architecture plugins), `larastan/larastan`, `laravel/pint`, `laravel/sail`, `nunomaduro/collision`, `fakerphp/faker`.

**Not adding** (and why): `nwidart/laravel-modules` (ADR-001), Passport or JWT (ADR-003), Octane (not needed yet), repository or DTO frameworks (plain PHP classes are enough).

### Laravel 13 compatibility check — results (Step 3.0a, 8 Dec)

You ran `compat-check/check.sh` locally. Result: with `laravel/framework` resolved to **13.46.0** and the PHP platform pinned to **8.4.0**, all 20 planned packages (13 production, 7 development) resolve individually and together, with no dependency conflicts. Exact per-package versions are in `compat.md`; they are pinned by `composer.lock` when the project is initialised.

| Package | Section | Resolves with Laravel 13.46.0 / PHP 8.4 |
| --- | --- | --- |
| `laravel/sanctum` | production | Yes |
| `laravel/horizon` | production | Yes |
| `laravel/scout` | production | Yes |
| `laravel/pulse` | production | Yes |
| `spatie/laravel-permission` | production | Yes |
| `spatie/laravel-translatable` | production | Yes |
| `spatie/laravel-query-builder` | production | Yes |
| `spatie/laravel-medialibrary` | production | Yes |
| `spatie/laravel-activitylog` | production | Yes |
| `matanyadaev/laravel-eloquent-spatial` | production | Yes |
| `propaganistas/laravel-phone` | production | Yes |
| `pragmarx/google2fa-laravel` | production | Yes |
| `dedoc/scramble` | production | Yes |
| `pestphp/pest`, `pestphp/pest-plugin-laravel` | development | Yes |
| `larastan/larastan` | development | Yes |
| `laravel/pint` | development | Yes |
| `laravel/sail` | development | Yes |
| `nunomaduro/collision` | development | Yes |
| `fakerphp/faker` | development | Yes |

**Dependency resolution is not runtime compatibility.** The check proves Composer can install these versions together; it does not prove they work correctly on Laravel 13 at runtime (service providers boot, migrations publish, Horizon and Pulse run, Scramble generates the spec, Sanctum and the spatial casts behave). That is verified in Step 3 by the skeleton's CI: a real install, `php artisan about`, package config publishing, and smoke tests for each package on MySQL 8.4 and Redis.

**Version policy at initialisation:** `composer.json` uses caret constraints on the major versions resolved in `compat.md` (e.g. `laravel/framework: ^13.46`); `composer.lock` pins exact stable versions and is committed. Upgrades go through Dependabot pull requests and CI.

**Why it fits Hamma Shift**

- Every package maps to a confirmed need in an ADR; nothing speculative.
- Spatie and Laravel first-party packages are widely used and maintained, which lowers long-term risk.

**Consequences and trade-offs**

- Each Laravel major upgrade (yearly) needs a planned sprint outside peak seasons.
- If error tracking ends up as Sentry or GlitchTip, add `sentry/sentry-laravel` (works with both).

**Review outcome (8 Dec): Approved.**

- [x] Laravel 13 as the target version (13.46.0 resolved)
- [x] PHP 8.4 and MySQL 8.4 LTS
- [x] Exact stable versions pinned in `composer.lock`
- [x] Laravel 13 dependency resolution of all 20 packages (Step 3.0a)
- [x] Production package list (13) and development package list (7) as above
- [x] Automated dependency updates with Dependabot

Follow-up (validation, not a decision): runtime smoke tests of every package in the Step 3 skeleton CI.

## Consistency check

No ADR changes a confirmed decision. Each confirmed item and the ADRs that apply it:

| Confirmed | Applied in | Check |
| --- | --- | --- |
| C-09 Laravel backend | 001, 011 | Plain Laravel, no framework replacement |
| C-15 Flutter by others, APIs only | 003, 005, 010 | Token auth for mobile; Flutter reviews docs |
| C-10 Mobile gets all search and filters | 002, 005 | Same `app` group and filters for web and Flutter |
| C-16 MySQL 8 | 002, 009, 010, 011 | MySQL 8.4 LTS everywhere, including CI tests |
| C-17 Saudi region | 007, 009 | Data, backups, logs, error tracking all in-region |
| C-18 Phone + OTP or email + password, one account | 003 | Nullable unique phone and email on one user |
| C-19 Test OTP rule | 003, 009 | Code-level environment guard + deploy check + log masking |
| C-20 Arabic and English | 006, 002 | JSON translations, Arabic normalisation for search |
| C-21 You own API docs, Flutter reviews | 010 | Design page per module, then generated spec |
| C-11 to C-13 Clean code, tests, security from start | 001, 004, 007, 008, 010 | Actions, policies, encryption, contracts, Pest |

**Cross-ADR links**

- ULID IDs (002) match the API's string IDs (005).
- Cookie auth for web and dashboard (003) requires one parent domain, which shapes hosting and DNS (009).
- Encrypted health fields (007) are never searched, consistent with the search design (002).
- The SOS path is consistent end to end: the SOS row, its MySQL idempotency key (005) and its outbox message (008) commit in one transaction; delivery uses the dedicated critical queue with a relay safety net (008); the medical snapshot needs consent and has an access window (004, 007); concurrency and Redis-failure tests prove it (010); outbox and queue alerts watch it (009).
- MySQL-only features (spatial, FULLTEXT) are why tests run on MySQL (010).

* One `ArabicSearchNormalizer` serves both indexing and queries (002, 006); stored text is never changed; its tests live in 010.
* Three separate secrets (health key, `APP_KEY`, OTP HMAC key) each have their own rotation path (003, 007).
* The provider comparison (009) includes the MySQL settings the search prototype may need (002) and the KMS features the health key needs (007).
* Redis is used for cache, queues and rate limits, but nothing whose loss would duplicate or drop an SOS depends on Redis alone (005, 008).

## Choices only you can make

The yes/no approvals sit at the end of each ADR. These items need a choice or a name from you; none of them blocks initialising the Laravel project, but the first four block their Phase 1 module.

- [ ] **Domain names** for API, website and dashboard under one parent domain (ADR-003, ADR-009)
- [ ] **SMS gateway** for OTP, registered with the Saudi regulator for sender names (ADR-008)
- [ ] **Product nutrition source** for barcodes, and its licence (ADR-008)
- [ ] **Email provider** for verification codes (ADR-008)
- [ ] **Saudi cloud provider** (ADR-009)
- [ ] **Git hosting and CI** — GitHub Actions assumed (ADR-009)
- [ ] **Error tracking** hosted in-region (ADR-009)
- [ ] **Legal review** of PDPL obligations: privacy notice, consent texts, DPO, breach process (ADR-007)

**Step 3.0 pre-flight checks: delivered 8 Dec.** Compatibility (3.0a) and the search and spatial prototype (3.0b) passed; results are recorded in ADR-011 and ADR-002.

**Laravel initialisation (Step 3.1): approved 8 Dec.** The open legal, vendor and provider items block deployment only.

## Outstanding technical risks

| Risk | Why it matters | Mitigation and when |
| --- | --- | --- |
| Search recall 91% on synthetic data | About 1 in 10 relevant items not found; real menus may score lower | Real Madinah data and scenarios before launch; Meilisearch escape path through Scout |
| MySQL setting `innodb_ft_min_token_size = 2` | Managed MySQL may not allow it; V6 fallback is slightly worse | Hard requirement in the provider comparison (ADR-009) |
| Article stripping on real vocabulary | كال/فال prefixes may cause rare wrong matches | Expand normaliser tests with real menu words (Phase 1 directory module) |
| Dependency resolution ≠ runtime | Packages resolve on Laravel 13.46.0 but are not yet run together | Step 3 skeleton CI: real install, `php artisan about`, smoke test per package |
| Spatial package axis order | Prototype used raw SQL, not `laravel-eloquent-spatial` | `GeoPoint` round-trip tests in Step 3 |
| Multi-zone spatial index | Only one zone tested | Re-check with real zones (Geography module) |
| Performance under peak load | Prototype latency was single-client, local | Load test at 2× peak on staging before the first season (ADR-009) |
| SOS outbox and idempotency correctness | Most safety-critical code path | Concurrency and Redis-failure tests (ADR-010) before SOS ships |
| Undecided provider, vendors, legal periods | Block deployment, not development | Fakes and config-driven adapters; legal table in ADR-007 |
