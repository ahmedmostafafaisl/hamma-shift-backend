# Step 3.11 — SOS (M11)

Implements `docs/api/sos.md` (decisions S1–S14, approved 10 Dec 2026) on top of the SOS rules already fixed in ADR-004, -005, -007 and -008.

## Commands after pulling

```bash
git checkout step-3.11-sos && git pull
composer install
php artisan migrate
composer check
```

No new packages or `.env` settings. Locally, run the scheduler (`php artisan schedule:work`: outbox relay every 5 s, SOS watchdog every 30 s) and a worker that includes the `critical` queue.

## What was built

| Area | Files |
| --- | --- |
| Shared | `SmsSender` and `PushSender` (+ `PushMessage`, `PushResult`) moved to the shared kernel (S10); new `MedicalSummaryProvider` |
| Health profile | `HealthMedicalSummary`: the summary for the snapshot, each read written to the access log |
| Module | `app/Modules/Sos`: raise (idempotent, 10-minute reuse, user row locked), snapshot, location trail, cancel; operator queue from MySQL, detail and medical snapshot (logged, 24-hour window, super-admin audit), acknowledge, notes, close; outbox handlers on `critical`; one SMS or push per recipient with its own retries; watchdog; eraser that detaches |
| Config | `config/outbox.php` maps `sos.requested` and `sos.status_changed`; `sos.manage` for `health_operator` and `admin` |

## Points to note in review

1. **Outside the service area.** Phase 1 serves Madinah. Its boundary is not loaded yet (GIS files pending), so no SOS can be flagged as outside until it is; after that, points outside the boundary are flagged. The SOS is never refused either way.
2. **SMS sending state.** A contact's SMS row is claimed (`sending`) before the gateway call, so two copies of the job never both send. If a worker dies mid-send, the claim is taken over after 2 minutes.
3. **Closing messages.** The user's phones get "request closed" for operator outcomes, not for their own cancellation. Contacts who received the first SMS get the closing SMS in both cases.
4. **Operator note and the user's note** are encrypted with `APP_KEY` (personal data); the medical snapshot uses the health key and is rotated by `health:reencrypt`.
5. **Access log.** Each operator detail view (`sos`) and medical view (`sos_snapshot`) is logged with the staff member, the user and the SOS. Records already detached from a deleted account hold no personal data and are not logged.
6. **Error codes added:** `SOS_CLOSED` (409), `SOS_ALREADY_ACKNOWLEDGED` (409).

## Still open (not blocking)

- Legal: SOS record retention (S9), the consent texts for `sos_share` and `emergency_contacts`.
- SMS and push vendors (the SOS path uses the same contracts).
- Madinah boundary (GIS files) for the outside-area flag.
