# Physical activity — API design for review

**Status:** approved by the API owner on 10 Dec 2026 (decisions A1–A10 as proposed).
**Scope (chosen by the API owner for Step 3.10):** daily activity totals synced from the phone's health platform (Apple Health or Google Health Connect) or entered by hand, a daily step target, and day and range views. Website and app; no dashboard view (staff never read a user's activity, ADR-004).
**Decisions it implements:** ADR-002 (ULIDs), ADR-004 (ownership), ADR-005 (idempotent activity sync, error envelope), ADR-007 (data classes), ADR-008 (`ActivitySynced` after commit).

All paths are relative to `/api/v1/app` and need a signed-in user. Errors use the shared envelope.

---

## 1. What is stored

**Daily totals, not raw samples (A1).** The phone already merges its own sensors and a watch into one daily figure per measure; the app sends those day totals. We store one row per user, day and source.

| Measure | Unit | Range per day |
| --- | --- | --- |
| `steps` | count | 0–100,000 |
| `distance_m` | metres | 0–150,000 |
| `active_kcal` | kcal burned by activity (not resting) | 0–5,000 |
| `active_minutes` | minutes | 0–1,440 |

All measures are optional except `steps`.

**Sources (A2):** `apple_health`, `health_connect`, `manual`. Heart rate, sleep, blood pressure and other readings are **not collected** in Phase 1: they are sensitive health data under ADR-007 and need consent, encryption and a reason to exist first.

**Data class (A3):** steps, distance and active energy are **personal data** (like the diary, ADR-007), not sensitive health data. Owner-only, plain columns, no consent needed. The health platforms' own permission prompts on the phone are the user's choice to share them with the app.

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `activity_days` | `id` ULID · `user_id` (FK, cascade) · `date` · `source` · `steps` · `distance_m` nullable · `active_kcal` nullable · `active_minutes` nullable · `synced_at` · timestamps | Unique `(user_id, date, source)`. A new sync of the same day and source replaces the values (the phone sends the day's running total). |
| `activity_settings` | `user_id` PK · `step_target` nullable · timestamps | Null = default target (A6). |

**Which day (A4):** `date` is the **phone's own calendar day**, as the health platform reports it. Visitors' phones are on Riyadh time while in Madinah; a phone left on home time still shows the same day the user sees in their health app, which avoids "missing" steps. Accepted range: the last 30 days up to tomorrow (to allow for time zones).

**Several sources on one day (A5):** the day's value for each measure is the **highest** of its sources, not their sum, so steps counted by both Apple Health and a manual entry are not doubled. The response says which source gave the steps.

## 3. Endpoints

| Method and path | Body / query | Result | Errors |
| --- | --- | --- | --- |
| `POST /me/activity/sync` (`Idempotency-Key` required) | `source`, `days`: up to 31 items `{date, steps, distance_m?, active_kcal?, active_minutes?}` | 200 `{synced: n}` (IDs and counts only) | 422 per invalid day; `manual` not allowed here |
| `PUT /me/activity/days/{date}/manual` | `steps`, optional measures | 200 the day | Same ranges; replaces the manual values of that day |
| `DELETE /me/activity/days/{date}/manual` | — | 204 | — |
| `GET /me/activity/days/{date}` | — | The day: merged values, source per measure, target, progress | — |
| `GET /me/activity/days` | `from`, `to` (max 92 days) | One row per day (days without data as zero), plus the target | — |
| `GET /me/activity/settings` · `PUT` | `step_target` (1,000–50,000, or null = default) | Settings | — |
| `DELETE /me/activity` | `source` (optional) | 204; removes all synced data, or that source's (when the user disconnects a health platform) | — |

**Day response (abridged)**

```json
{
  "data": {
    "date": "2026-12-10",
    "steps": 9120,
    "distance_m": 6540,
    "active_kcal": 310,
    "active_minutes": 72,
    "sources": { "steps": "apple_health", "distance_m": "apple_health", "active_kcal": "apple_health", "active_minutes": "manual" },
    "step_target": 7000,
    "progress": 1.3
  }
}
```

## 4. Other modules

- **ADR-008 event:** `ActivitySynced` (user ID and the dates changed) after commit; nothing listens yet (alerts M10 later, e.g. heat warnings when walking a lot).
- **Diary (A7):** the calorie budget is **not** raised by burned calories in Phase 1, because the profile-based budget already includes the user's activity level and adding both would count activity twice. The diary day response is unchanged; the app can show active kcal from this module next to it.
- **Account deletion:** an `ActivityEraser` deletes the user's days and settings.

## 5. Security and abuse

- Ownership: every query scoped to the owner; super admins have no access (records are `OwnedByUser`).
- Idempotent sync (`idempotent:activity`, 24 hours); the stored response holds counts only.
- Rate limit: 60 sync or manual writes per user per hour.
- Logs carry user IDs and counts only, never values.

## 6. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| A1 | Granularity | Daily totals per source; no raw samples |
| A2 | Measures and sources | Steps (required), distance, active kcal, active minutes; Apple Health, Health Connect, manual. No heart rate, sleep or other readings in Phase 1 |
| A3 | Data class | Personal data (ADR-007), no consent |
| A4 | Day | The phone's calendar day; last 30 days up to tomorrow |
| A5 | Several sources | Highest value per measure, not the sum |
| A6 | Step target | User-set 1,000–50,000; default **7,000** (medical advisor to confirm) |
| A7 | Diary budget | Not adjusted by burned calories in Phase 1 |
| A8 | Disconnect | `DELETE /me/activity?source=…` removes that source's data |
| A9 | Sessions (walks, workouts) | Not in Phase 1 |
| A10 | No new packages | None needed |

## 7. Delivery

Branch `step-3.10-activity`, one PR. Tests: sync and replace, idempotent replay, validation per day, manual entries, merge rule across sources, day and range views, target and progress, ownership (super admin included), disconnect, event, eraser, rate limit name.
