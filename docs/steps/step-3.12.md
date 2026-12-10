# Step 3.12 — Account deletion and data export

Implements `docs/api/account-deletion.md` (decisions DL1–DL12, approved 10 Dec 2026) on the ADR-007 deletion, backup and export rules.

## Commands after pulling

```bash
git checkout step-3.12-account && git pull
composer install
php artisan migrate
composer check
```

`.env`: `ACCOUNT_DELETION_GRACE_DAYS=14` and `ACCOUNT_EXPORT_HOURS=72` (already in `.env.example`). The scheduler runs the hourly erasure and the daily `model:prune` that expires export files; a worker for `low` builds exports and erases accounts.

**Restore runbook:** after restoring a backup, run `php artisan account:replay-deletions` before the system goes live (ADR-007).

## What was built

| Area | Files |
| --- | --- |
| Shared | `Contracts/UserDataExporter` (tag `user-data-exporters`) |
| Identity | `pending_deletion` status and dates; `POST /me/deletion`, sign-in gate with cancel token, `POST /auth/deletion/cancel`; `IdentityEraser`; `EraseAccount` and `ErasePendingAccounts` jobs; deletion ledger `account_deletions`; `account:replay-deletions`; `POST/GET /me/exports`, signed download; `DataExport` model; `IdentityExporter`; notices |
| Modules | Exporters for health profile, diary, activity, notifications and SOS |
| Schema | Consent history no longer cascades with the user (kept by ULID, DL5) |

## Points to note in review

1. **Sign-in reveals the pending state only after a correct password or OTP**, the same as `ACCOUNT_DISABLED`. The OTP is consumed, so it cannot be used again.
2. **Erasure order:** module erasers (health profile, diary, notifications, activity, SOS detach), then Identity (tokens, devices, sessions, idempotency records, export files), then the user row (login codes go with it), then the ledger. A job for an account that was cancelled meanwhile does nothing.
3. **Export file** is encrypted with the health key at rest and decrypted only in the download response (`no-store`). Health data read for it is logged with action `export`.
4. **Notices** go by SMS to the phone, or by email if the account has no phone.
5. **Error codes added:** `ACCOUNT_DELETION_PENDING` (409, with `deletion_at` and `cancel_token` in `details`), `CANCEL_TOKEN_INVALID` (401), `STAFF_ACCOUNT` (403), `EXPORT_TOO_SOON` (429).

## Still open (not blocking)

- Legal: grace period, consent history and access log retention, SOS record retention.
