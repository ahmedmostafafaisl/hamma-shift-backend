# Food diary (M7) — API design for review

**Status:** approved by the API owner on 10 Dec 2026 (decisions D1–D12 as proposed).
**Scope (as I understand it, please confirm in D1):** a personal food diary — log menu items (M5), barcode products (M5) and manual entries; daily totals in the Riyadh business day; a daily calorie budget; water. Website and app only; no dashboard view (staff never read diaries, ADR-004).
**Decisions it implements:** ADR-002 (ULIDs, provenance), ADR-004 (ownership), ADR-005 (cursor lists, idempotent diary writes), ADR-006 (stored text unchanged), ADR-007 (diary is personal data; health fields consent-gated), ADR-008 (`DiaryEntryLogged` after commit).

All paths are relative to `/api/v1/app` and need a signed-in user (`auth:sanctum`: device token or website session). Errors use the shared envelope; codes listed are in addition to `VALIDATION_FAILED`, `UNAUTHENTICATED`, `NOT_FOUND`, `RATE_LIMITED`, `SERVER_ERROR`.

---

## 1. What a diary entry is

An entry records **what the user ate, how much, and when**, with the nutrition values **copied at that moment** (decision in M5: a later correction to a dish never rewrites past entries).

| Kind | Where values come from | Source shown |
| --- | --- | --- |
| `menu_item` | The item's current **verified** submission (M5) | That submission's source label (from the label, lab tested, …) |
| `product` | The product's current verified submission (barcode scan) | Same |
| `manual` | Typed by the user (name and calories required, the rest optional) | `user` — "Entered by you" |

- An item or product **without verified values cannot be logged as such** (`NUTRITION_NOT_VERIFIED`, 422). The app offers a manual entry instead, prefilled with the dish name (D4).
- Generic foods ("one date", "a cup of Arabic coffee") need a reference food table. M5 moved that here (N12), but the reference database is not chosen yet, so it is **not in this step** (D5).

**Quantity (D3)**

| Values basis (M5) | Quantity field | Range |
| --- | --- | --- |
| `per_serving` | `servings` | 0.25–10, steps of 0.25 |
| `per_100g` / `per_100ml` | `amount` in g or ml | 1–2,000 |
| `manual` | `servings` (values typed are for one serving) | 0.25–10 |

The stored values are those of the **amount eaten** (already multiplied), so totals are simple sums.

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `diary_entries` | `id` ULID · `user_id` (FK, cascade) · `kind` · `subject_type` + `subject_id` nullable (menu item or product) · `nutrition_submission_id` nullable · `name` JSON `{ar, en}` (snapshot; manual: the text as typed, in the user's language only) · `meal` · `consumed_at` (UTC) · `diary_date` (date in `Asia/Riyadh`, indexed with `user_id`) · `servings` decimal(5,2) nullable · `amount` decimal(7,1) nullable · `amount_unit` (`g`/`ml`) nullable · `energy_kcal` · `protein_g` · `carbohydrate_g` · `sugars_g` · `fat_g` · `saturated_fat_g` · `fibre_g` · `sodium_mg` (decimal(8,2), nullable except energy) · `allergens` JSON · `source` · timestamps | Hard delete (a user's own record; nothing to audit). Index `(user_id, diary_date)` and `(user_id, consumed_at, id)` for the cursor. |
| `water_entries` | `id` ULID · `user_id` · `amount_ml` (50–2,000) · `consumed_at` · `diary_date` · timestamps | Only if water is in scope (D7). |
| `diary_settings` | `user_id` PK · `calorie_target` nullable (800–5,000) · `water_target_ml` nullable (500–5,000) · timestamps | The user's own targets; override the computed budget (D6). |

**Data class (ADR-007):** diary entries are **personal**, not sensitive health data (ADR-007 table: "diary entries — personal"). Plain columns, owner-only access, masked in logs, no consent needed. The allergen codes copied with an entry are the dish's allergens, not the user's allergies.

## 3. Daily calorie budget (D6)

Shown with each day, **computed in the response and never stored** (like BMI in M2).

1. If the user set `calorie_target`, use it (`basis: user`).
2. Otherwise, if the user has `health_profile` consent and weight, height, birth year, sex and activity level: **Mifflin–St Jeor** resting energy × activity factor (sedentary 1.2, light 1.375, moderate 1.55, active 1.725), then the diet goal (`lose_weight` −500, `gain_weight` +300, `maintain` 0), floored at 1,200 (women) / 1,500 (men) (`basis: profile`).
3. Otherwise **2,000 kcal**, the reference value used on food labels (`basis: reference`).

- Adults only: if the birth year gives an age under 18, step 2 is skipped and the response sets `basis: reference` (children's needs differ; medical advisor to confirm).
- The diary reads the profile through a new shared contract `App\Shared\Contracts\EnergyProfileProvider` (implemented by the Health profile module), so the diary never touches health columns directly. The owner reading their own data is not access-logged (ADR-007, M2 §7).
- Responses that include the budget send `Cache-Control: no-store`. The idempotency-stored response of `POST /me/diary/entries` contains the entry only, **never the budget**.
- **The formula, factors, adjustments and floors need the medical advisor's sign-off before launch.**

## 4. Endpoints

| Method and path | Body / query | Result | Errors |
| --- | --- | --- | --- |
| `POST /me/diary/entries` (`Idempotency-Key` required) | `kind`; `menu_item_id` or `product_id`, or for manual `name` + `energy_kcal` (+ optional nutrients); `servings` or `amount`; `meal`; `consumed_at` (optional, default now; not in the future, not older than 30 days) | 201 entry | `NUTRITION_NOT_VERIFIED` (422), 404 unknown or unpublished item / inactive product |
| `PATCH /me/diary/entries/{id}` | `servings`/`amount`, `meal`, `consumed_at`; manual entries also `name` and values | Entry (values recomputed from the **same** snapshot, never from newer values) | 404 others' entries |
| `DELETE /me/diary/entries/{id}` | — | 204 | 404 others' entries |
| `GET /me/diary/entries` | `filter[from]`, `filter[to]` (dates), cursor | History, newest first (ADR-005 cursor, `per_page` ≤ 50) | — |
| `GET /me/diary/days/{date}` | — | The day: entries grouped by meal, totals, budget, remaining, water | — |
| `GET /me/diary/days` | `from`, `to` (max 31 days) | One row per day: totals, budget, entry count (for the week/month chart) | — |
| `GET /me/diary/recent` | — | Up to 20 distinct items/products/manual names logged in the last 30 days, most used first, for one-tap logging | — |
| `GET /me/diary/settings` · `PUT /me/diary/settings` | `calorie_target`, `water_target_ml` (null = automatic) | Settings and the current budget | — |
| `POST /me/water` (`Idempotency-Key`) · `DELETE /me/water/{id}` | `amount_ml`, `consumed_at` | 201 / 204 | Only if D7 |

**Day response (abridged)**

```json
{
  "data": {
    "date": "2026-12-10",
    "budget": { "energy_kcal": 1950, "basis": "profile" },
    "totals": { "energy_kcal": 1240, "protein_g": 62.5, "carbohydrate_g": 140.2, "sugars_g": 31.0, "fat_g": 44.1, "saturated_fat_g": 12.3, "fibre_g": 18.0, "sodium_mg": 2100 },
    "remaining_kcal": 710,
    "meals": [
      { "meal": "breakfast", "energy_kcal": 420, "entries": [ { "id": "01J…", "kind": "menu_item", "name": "Grilled chicken salad", "servings": 1, "energy_kcal": 420, "source": "label", "source_label": "From the label", "consumed_at": "2026-12-10T06:30:00Z" } ] }
    ],
    "water": { "total_ml": 1500, "target_ml": 2000 }
  }
}
```

- Rounding as in M5: kcal whole numbers, grams one decimal, sodium whole mg. Totals are summed from stored values, then rounded.
- `remaining_kcal` may be negative.
- Names are shown in the request language from the snapshot; manual names as typed.
- Meals (D2): `breakfast`, `lunch`, `dinner`, `snack`, `suhoor`, `iftar`.

## 5. Other modules

- **ADR-008 event:** `DiaryEntryLogged` (entry ID and user ID only) after commit; nothing listens yet (alerts M10 later).
- **M5 gap found while designing:** ADR-008 lists a `MenuItemVerified` event, but Step 3.7 does not raise it. Proposed: add it in this step (submission ID, subject type and ID, after commit), with a test (D10).
- **Account deletion:** a `DiaryEraser` (`UserDataEraser`) deletes entries, water and settings.
- **Allergy warnings** ("this dish contains milk, which is in your allergies") belong to the alerts engine (M10), not here.

## 6. Security and abuse

- Ownership: `DiaryEntryPolicy` and `WaterEntryPolicy` (404 for others' records); list queries are scoped to the owner. Super admins have no access (entries are `OwnedByUser`).
- Idempotent writes (`idempotent:diary`, 24 hours); parallel retries with the same key create one entry (ADR test matrix).
- Rate limit: 120 diary writes per user per hour.
- Logs: entry names and values are never written to log messages; IDs only.

## 7. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| D1 | **Scope.** I don't have the implementation plan's M7 scope line in the repo; please confirm or paste it | Food diary + daily budget + water (if D7) + recent items; website and app; no dashboard |
| D2 | Meals | `breakfast`, `lunch`, `dinner`, `snack`, plus `suhoor` and `iftar` for Ramadan |
| D3 | Quantity | Servings (0.25 steps) for per-serving values; grams/ml for per-100 values |
| D4 | Unverified dishes | Cannot be logged with their pending values; the app offers a manual entry instead |
| D5 | Generic foods (N12) | Not in this step until the reference food database is chosen |
| D6 | Calorie budget | User target → Mifflin–St Jeor from the consented profile → 2,000 kcal reference; computed, never stored; medical advisor to confirm |
| D7 | Water | In this step: simple log in ml with a daily target (default 2,000 ml, user-adjustable). Physical activity stays with its own module (ADR events list `ActivitySynced` separately) |
| D8 | Back-dating | `consumed_at` up to 30 days back, never in the future |
| D9 | Data class | Diary entries are personal data (ADR-007), no consent needed; only the profile-based budget uses health data, read through a contract |
| D10 | `MenuItemVerified` | Add the missing M5 event in this step |
| D11 | Delete | Hard delete of the user's own entries; nothing kept |
| D12 | No new packages | None needed |

## 8. Delivery

Branch `step-3.8-diary`, one PR. Tests: success, validation, 401/404, ownership (including super admin), idempotent replay and parallel retry, snapshot not changed by a later verification, business-day boundary at Riyadh midnight (21:00 UTC), budget in each basis, consent withdrawal falling back to the reference budget, eraser.
