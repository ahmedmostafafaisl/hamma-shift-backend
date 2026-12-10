# Account deletion and data export — API design for review

**Status:** approved by the API owner on 10 Dec 2026 (decisions DL1–DL12 as proposed).
**Scope (chosen by the API owner for Step 3.12):** a user deletes their own account (with a grace period), cancels it by signing in, and downloads a copy of their data. Every module already has its `UserDataEraser` (health profile, diary, notifications, activity, SOS); this step adds Identity's own eraser and the flow that runs them all.

**Already decided in ADR-007 (not open for review here):**

| Rule | ADR-007 |
| --- | --- |
| Request → account disabled at once, every device signed out, confirmation sent | Account deletion 1 |
| Grace period (14 days proposed, **pending legal review**); the user cancels by signing in and confirming | 2, table |
| A queued job calls every module's eraser (idempotent, safe to re-run) and records completion without personal data | 3 |
| Data that must legally be kept (SOS incidents) is detached from the identity | 4 |
| The ULID goes to a deletion ledger (ID and date only); the ledger is replayed after any backup restore | 5, Backups |
| Export: a queued job builds a JSON file of the user's own data, through a time-limited link | Data export |
| Account deletion and data export run on the `low` queue | ADR-008 queues |
| Health access log records `export` and `delete` actions too | Audit |

---

## 1. Deleting an account

### Flow

```
POST /me/deletion ──▶ pending_deletion ──(grace period)──▶ erased, ULID in the ledger
                          │
                          └── sign in ──▶ ACCOUNT_DELETION_PENDING + cancel token ──▶ POST /auth/deletion/cancel ──▶ active
```

| Method and path | Body | Result | Errors |
| --- | --- | --- | --- |
| `POST /me/deletion` | — (needs the 15-minute confirmation window from `POST /me/confirm`, as other sensitive changes) | **202** `{deletion_at}`; every token and session revoked; SMS or email notice | `REAUTHENTICATION_REQUIRED`, `STAFF_ACCOUNT` (DL3) |
| Sign-in (OTP or password) of an account pending deletion | — | **409** `ACCOUNT_DELETION_PENDING`, `details: {deletion_at, cancel_token}` | — |
| `POST /auth/deletion/cancel` | `cancel_token`, `device` (as in sign-in, for the app) | The normal sign-in response; account `active` again | `CANCEL_TOKEN_INVALID` (401) |

- **Status (DL1):** a new user status `pending_deletion` (separate from `disabled`, which admins use), plus `deletion_requested_at` and `deletion_due_at` on `users`.
- **Cancel token (DL2):** shown only after a successful sign-in (so only someone who can sign in can cancel), random, stored hashed, valid 15 minutes, single use.
- **Notices:** "your account will be deleted on …" when requested, "deletion cancelled" when cancelled, through the existing security-notice job (SMS or email). Nothing after erasure: there is nobody left to tell.

### Erasure (DL4)

An hourly scheduled task picks accounts whose `deletion_due_at` has passed and queues `EraseAccount` on `low`, one job per account:

1. Every module eraser, in turn (tagged `user-data-erasers`): health profile and emergency contacts, diary, water and settings, notifications, activity, SOS (detached, not deleted).
2. **Identity's eraser (new):** devices and tokens, website sessions, OTP codes for the user's phone and email, idempotency records, export files.
3. The `users` row is deleted.
4. The ULID and the date go to `account_deletions` (the ledger). Log line with the ULID only.

Each step is idempotent; a failed job is retried and starts again from step 1. The job refuses to run for an account that is no longer `pending_deletion` (cancelled in the meantime).

### What is kept (DL5)

| Kept | Why |
| --- | --- |
| SOS records, detached (no name, phone, note, medical snapshot; location rounded to ~1 km) | ADR-007 step 4; retention set by legal |
| Consent history: purpose, policy version, granted and withdrawn times, keyed by the ULID only | ADR-007: "kept only as long as legally required (pending legal review), then deleted". The foreign key to `users` is replaced by a plain ULID column so the rows outlive the account |
| Health access log rows (ULIDs, categories, times; append-only) | ADR-007 audit; retention set by legal |
| Activity log rows about staff actions (IDs only) | Audit of staff work |

Everything else is deleted.

### Ledger replay (DL6)

`php artisan account:replay-deletions` erases again every ledger ULID that exists after a backup restore. The restore runbook runs it before the system goes live.

## 2. Data export

| Method and path | Body | Result | Errors |
| --- | --- | --- | --- |
| `POST /me/exports` | — (needs the 15-minute confirmation window) | **202** export `{id, status: queued}` | `EXPORT_TOO_SOON` (429) if one was requested in the last 24 hours (DL8) |
| `GET /me/exports` | — | The latest exports: status, created, ready, expires | — |
| `GET /me/exports/{id}/download` | signed URL (from the export, valid while the file exists) **and** the owner's token or session | The JSON file | 404 for others', expired or not ready |

- **Content (DL7):** one JSON file, sections per module, each module providing its own through a new `UserDataExporter` contract (tag `user-data-exporters`): account (name, contacts, language, dates), devices, consent history, health profile and emergency contacts, diary entries, water, diary settings, activity days and settings, notifications, SOS requests (with their medical snapshot, it is the user's own data). Never staff notes, access logs or other users' data.
- **Health data in the file:** reading it is written to the health access log (`action: export`). The file is encrypted at rest with the health key and decrypted only when downloaded; it is deleted **72 hours** after it is ready (DL9).
- When ready, the user gets an inbox notification (category `account`, private push text).

## 3. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| DL1 | Status | New `pending_deletion` status with request and due dates |
| DL2 | Cancelling | Sign-in returns `ACCOUNT_DELETION_PENDING` with a 15-minute cancel token; `POST /auth/deletion/cancel` reactivates and signs in |
| DL3 | Staff | Staff accounts cannot delete themselves here (`STAFF_ACCOUNT`); an admin removes their roles first |
| DL4 | Erasure | Hourly task, one job per account on `low`, every eraser then Identity, then the user row, then the ledger |
| DL5 | Kept after deletion | Detached SOS records, consent history by ULID, health access log, staff activity log |
| DL6 | Ledger replay | `account:replay-deletions`, run after any restore |
| DL7 | Export content | Per-module sections through a `UserDataExporter` contract; the user's own data only |
| DL8 | Export frequency | One per 24 hours |
| DL9 | Export file | Encrypted with the health key; deleted 72 hours after it is ready; signed link plus sign-in |
| DL10 | Confirmation | Both deletion and export need the 15-minute confirmation window (`/me/confirm`) |
| DL11 | Grace period | 14 days, configurable (`ACCOUNT_DELETION_GRACE_DAYS`), pending legal review |
| DL12 | No new packages | None needed |

## 4. Delivery

Branch `step-3.12-account`, one PR. Tests: request (confirmation required, staff refused, tokens revoked, notice), sign-in during the grace period, cancel token (valid, expired, reused), erasure (every eraser called, data gone, SOS detached, consents kept by ULID, ledger row, cancelled account untouched, re-run safe), ledger replay, export (content per module, health data logged, encrypted at rest, signed and owner-only download, 24-hour limit, expiry), architecture test that every module with user data registers an eraser and an exporter.
