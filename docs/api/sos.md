# SOS (M11) — API design for review

**Status:** approved by the API owner on 10 Dec 2026 (decisions S1–S14 as proposed).
**Scope (chosen by the API owner for Step 3.11):** a signed-in user raises an SOS from the app; health operators handle it from the dashboard; emergency contacts get an SMS. The app always shows the **997** call button as well (ADR-008): this module helps responders, it never replaces calling emergency services.

**Already decided in the ADRs (not open for review here):**

| Rule | Source |
| --- | --- |
| `POST` needs an `Idempotency-Key`; SOS keys kept 30 days; the SOS, its key and its outbox row commit in one transaction | ADR-005, ADR-008 |
| An open SOS created in the last 10 minutes is returned instead of creating another | ADR-005 |
| The stored response holds ID, status and timestamps only, never health data | ADR-005, ADR-007 |
| Delivery through the transactional outbox on the dedicated `critical` queue, relay every 5 seconds, never abandoned | ADR-008 |
| Per-recipient tracking in `sos_notifications` with a unique key, so nobody is notified twice | ADR-008 |
| The operator queue reads MySQL, not Redis (works with Redis down) | ADR-008 |
| Snapshot at creation: location, name, phone; a medical summary only with `sos_share` consent, encrypted with the health key; responders never read the live profile | ADR-007 |
| `health_operator` can open an SOS while it is open plus 24 hours after closure; afterwards only the user and super admins (audits) | ADR-004, ADR-007 |
| Emergency contacts receive name, time and a location link, never medical data; only with `emergency_contacts` consent | ADR-007 |
| Every staff view is written to the access log | ADR-007 |
| Events `SosRequested`, `SosStatusChanged` through the outbox | ADR-008 |

---

## 1. Lifecycle

```
open ──acknowledge──▶ acknowledged ──close──▶ resolved | false_alarm | referred
  │                        │
  └──────── user cancels ──┴──▶ cancelled
```

- `open`: just raised; waiting for an operator.
- `acknowledged`: an operator took it (`acknowledged_by`, time); they call the user.
- Closed outcomes (S5): `resolved` (handled), `referred` (handed to 997 / Red Crescent / hospital), `false_alarm`; or `cancelled` by the user.
- Operators can add notes at any time while they have access. Notes are staff-only free text; the dashboard warns not to write medical details beyond what the call needs.

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `sos_requests` | `id` ULID · `user_id` nullable (FK, null after account deletion) · `status` · `kind` (`medical`, `injury`, `lost`, `heat`, `other`) · `note` (user's text, ≤ 280, encrypted with `APP_KEY`) · `location` POINT SRID 4326 · `accuracy_m` · `city_id` / `zone_id` nullable · `outside_service_area` bool · snapshot: `name`, `phone` (encrypted with `APP_KEY`), `locale` · `medical_snapshot` (encrypted with the **health key**, null without `sos_share`) · `acknowledged_by`, `acknowledged_at` · `closed_by`, `closed_at`, `outcome` · timestamps | Index `(status, created_at)` for the queue; `(user_id, created_at)` |
| `sos_locations` | `id` · `sos_id` · `location` · `accuracy_m` · `recorded_at` | Location trail while open (S4); at most 120 points per SOS |
| `sos_notes` | `id` ULID · `sos_id` · `author_id` · `body` (≤ 1,000, encrypted with `APP_KEY`) · `created_at` | Staff only |
| `sos_notifications` | `id` · `sos_id` · `event` (`requested`, `closed`, `status`) · `channel` (`sms`, `push`) · `recipient_type` (`contact`, `device`) · `recipient_id` · `status` (`pending`, `sent`, `failed`, `skipped`) · `attempts` · `last_error_code` · timestamps | Unique `(sos_id, event, channel, recipient_type, recipient_id)` (ADR-008) |

**Medical snapshot content (S3):** birth year and sex (to help responders), conditions, allergies, medications, exactly as in the health profile. Built through a new shared contract `MedicalSummaryProvider` implemented by the Health profile module, so SOS never reads health columns itself. Writing the snapshot is a **system read** of health data and is written to the access log (ADR-007).

## 3. App endpoints (signed-in user)

| Method and path | Body | Result | Errors |
| --- | --- | --- | --- |
| `POST /me/sos` (`Idempotency-Key`) | `lat`, `lng`, `accuracy_m`, `kind` (optional, default `other`), `note` (optional) | **201** `{id, status, created_at}`; or **200** with the existing SOS (10-minute rule) | 422 for missing or impossible coordinates |
| `GET /me/sos/current` | — | The open or acknowledged SOS, or `data: null` | — |
| `GET /me/sos/{id}` | — | Status, times, kind, whether contacts were notified (counts), outcome | 404 for others' |
| `POST /me/sos/{id}/locations` | `lat`, `lng`, `accuracy_m` | 204 | `SOS_CLOSED` (409); at most one point per 10 s |
| `POST /me/sos/{id}/cancel` | — | 200 | `SOS_CLOSED` (409) |
| `GET /me/sos` | cursor | History, newest first | — |

- **Guests (S1):** SOS needs a signed-in account (responders must be able to call back). Guests see only the 997 button.
- **Outside Madinah (S2):** an SOS is **never refused** for its location; it is flagged `outside_service_area` and still shown to operators.
- The user's own SOS responses never include the medical snapshot (they know their data; it keeps health data out of responses).

## 4. Dashboard endpoints (`sos.manage`: `health_operator`, `admin`)

| Method and path | Notes |
| --- | --- |
| `GET /sos` | Queue: `open` first, then `acknowledged`, oldest first; `filter[status]`, `filter[since]` for polling every 5 s (S7). Shows name, phone, kind, location, accuracy, age, flags; never the medical snapshot |
| `GET /sos/{id}` | Detail: snapshot (without medical), location trail, notes, contact notification status, `has_medical_snapshot`. Logged in the access log |
| `GET /sos/{id}/medical-snapshot` | Only while open or within 24 h of closure, only if a snapshot exists. Each read logged (`sos_snapshot`, `read`). Super admins may read later for audits, also logged. `Cache-Control: no-store` |
| `POST /sos/{id}/acknowledge` | `open` → `acknowledged`; `SOS_ALREADY_ACKNOWLEDGED` (409) if someone else took it |
| `POST /sos/{id}/notes` | `body` |
| `POST /sos/{id}/close` | `outcome` (`resolved`, `referred`, `false_alarm`), optional `note` |

Outside the access window an operator gets **404** (the SOS no longer exists for them). Every action goes to the activity log (log `sos`) with IDs only.

## 5. Who is told what

| Event | Recipients | Channel | Content |
| --- | --- | --- | --- |
| `SosRequested` | Each emergency contact (if `emergency_contacts` consent) | SMS on `critical` | User's name, time (Riyadh), map link to the first location, "call them or 997". In the user's language (S6). Never medical data |
| `SosStatusChanged` (acknowledged) | The user's phones | Push on `critical` | "A responder has your request and will call you" |
| `SosStatusChanged` (closed or cancelled) | The user's phones; contacts who received the first SMS (S8) | Push; SMS | "The request is closed" — so contacts are not left worried |

- Each recipient and channel is tracked in `sos_notifications`; a failed SMS to one contact is retried alone (backoff 5 s, 15 s, 60 s, then every 5 minutes for an hour), and the dashboard shows the result.
- **Watchdog (S7):** a check every 30 seconds logs a critical alert (for monitoring, ADR-009) when an SOS stays `open` for more than 2 minutes, or when SOS outbox messages are pending.

## 6. Shared kernel changes (S10)

- `SmsSender` moves from `Identity/Contracts` to `Shared/Contracts`, and `PushSender` (with `PushMessage`, `PushResult`) from `Notifications/Contracts` to `Shared/Contracts`, because SOS now uses both. Behaviour unchanged; adapters stay in `app/Integrations`.
- New `MedicalSummaryProvider` contract (implemented by Health profile).

## 7. Retention and account deletion (S9)

- Retention of SOS records is **pending legal review** (ADR-007). Until set, SOS records are kept; the user cannot delete them (incident records).
- Account deletion: the `SosEraser` **detaches** the records from the person instead of deleting them: `user_id`, name, phone, note and medical snapshot are cleared; status, times, kind, location rounded to about 1 km, outcome and staff notes stay. Location trail rows are deleted. Contact notification rows keep only status.

## 8. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| S1 | Who can raise an SOS | Signed-in users only; guests see the 997 button |
| S2 | Location outside Madinah | Never refused; flagged `outside_service_area` |
| S3 | Medical snapshot content | Birth year, sex, conditions, allergies, medications (with `sos_share` only) |
| S4 | Location trail | The app may send a point every ≥ 10 s while the SOS is open; max 120 points |
| S5 | Outcomes | `resolved`, `referred`, `false_alarm`; users can `cancel` |
| S6 | Contact SMS language | The user's preferred language (we don't know the contact's) |
| S7 | Operator updates | Dashboard polls every 5 s (no websockets package); watchdog alert after 2 min unacknowledged |
| S8 | Closing message | Contacts who got the first SMS also get a short "closed" SMS |
| S9 | Retention and deletion | Kept until legal sets a period; account deletion detaches the person (section 7) |
| S10 | Contracts | Move `SmsSender` and `PushSender` to the shared kernel; add `MedicalSummaryProvider` |
| S11 | Permission | `sos.manage` for `health_operator` and `admin`; super admins read closed SOS for audits only |
| S12 | Abuse | No limit on raising an SOS (never block an emergency); the dashboard shows the user's number of earlier false alarms |
| S13 | Kinds | `medical`, `injury`, `lost`, `heat`, `other` (optional, default `other`) |
| S14 | No new packages | None needed |

## 9. Delivery

Branch `step-3.11-sos`, one PR. Tests (ADR-010 matrix): create with and without consents; snapshot encrypted at rest with the health key and absent without `sos_share`; idempotent replay and the 10-minute guard; two identical requests at once create one SOS; outbox row in the same transaction; Redis down (queue failing) still returns 201 and the relay delivers later; one SMS per contact even when the message is delivered twice; failed SMS retried alone; operator access window (open, +24 h, after); every staff view logged; medical snapshot never in user responses, logs or idempotency rows; ownership; cancel and close rules; eraser detaches.
