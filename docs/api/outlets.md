# Outlet directory (M4) — API design for review

**Status:** proposed, waiting for approval of decisions O1–O14 (section 9). No code is written until they are approved.
**Scope (implementation plan, Phase 1):** restaurants, cafes, food outlets and supermarkets; branches; opening hours; photos; healthy-choice badge; map and list; search. Dashboard: outlet create/edit, media, badges.
**Decisions it implements:** ADR-002 (radius search, Arabic search V2 through Scout, generated sort columns, soft deletes), ADR-004 (permissions), ADR-005 (cursor lists, `filter[...]`, `lat/lng/radius`, `q`), ADR-006 (both languages required), ADR-009 (S3-compatible storage + CDN).

Paths are relative to `/api/v1/app` (website + Flutter, guests allowed) or `/api/v1/admin` (dashboard).

---

## 1. Outlets and branches

An **outlet** is the brand or business people recognise (name, logo, category, badges, and later its menu in M5). A **branch** is one physical place: a point on the map, an address, opening hours and a phone. A single café is one outlet with one branch; a chain is one outlet with many branches.

- Each map pin and each "near me" result is a **branch**, carrying a short outlet summary.
- The menu (M5) belongs to the outlet; branch-specific menus are not in Phase 1.
- Each branch belongs to an active city (M3). The city is checked through the shared `CityLocator` contract, never by reading geography tables (ADR-001).

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `outlets` | `id` ULID · `category` · `name` JSON · `description` JSON nullable · `name_ar`, `name_en` (generated, indexed, for sorting) · `search_ar`, `search_en` (normalised, FULLTEXT) · `phone` nullable · `website` nullable · `status` (`draft`, `published`, `suspended`) · `published_at` · timestamps · soft deletes | |
| `outlet_badges` | `outlet_id` · `badge` · `granted_by` (user ULID) · `granted_at` · `note` nullable | Composite primary key (`outlet_id`, `badge`) |
| `branches` | `id` ULID · `outlet_id` · `city_id` · `name` JSON nullable (e.g. "Quba Road") · `address` JSON · `location` POINT 4326 (SPATIAL INDEX) · `phone` nullable · `is_open_24h` · `status` (`active`, `temporarily_closed`, `closed`) · timestamps · soft deletes | |
| `branch_hours` | `branch_id` · `day_of_week` (0 = Sunday … 6 = Saturday) · `opens_at` · `closes_at` | Several rows a day allowed (split shifts); `closes_at` earlier than `opens_at` means past midnight |
| `branch_hour_exceptions` | `id` · `branch_id` · `starts_on` · `ends_on` · `label` JSON nullable (e.g. "Ramadan") · `is_closed` · `hours` JSON (list of `{opens_at, closes_at}`) | Date ranges that replace the weekly hours: Ramadan, Hajj, holidays (O6) |
| Media (medialibrary) | Outlet collections: `logo` (1), `cover` (1), `gallery` (up to 10) | O8 |

**Categories (O2):** `restaurant`, `cafe`, `bakery`, `juice_bar`, `food_kiosk`, `supermarket`.
**Badges (O4):** `healthy_choice` only in Phase 1. More badges (for example "nutrition verified", computed from M5) can be added later without a schema change.

## 3. Search (ADR-002, variant V2)

- `App\Shared\Search\ArabicSearchNormalizer` implements the ADR-002 rules (diacritics, tatweel, alef forms, ة→ه, ى→ي, Persian/Urdu letters, Arabic-Indic digits, lower-case Latin, N2 article stripping). Unit tests cover every rule and the known risks (الرز, كالاماري).
- On save, `search_ar` / `search_en` are rebuilt from the outlet name, the category labels and the branch names. Stored text is never changed.
- Text search goes through **Laravel Scout's database engine** with FULLTEXT on `search_ar` and `search_en` (`SCOUT_DRIVER=database`), so moving to Meilisearch later is a configuration change.
- Scout returns matching **outlet IDs** (best 200). The branch query then applies location, radius and filters. Meilisearch would return IDs the same way.

## 4. App endpoints (guests allowed)

| Method and path | Purpose | Parameters |
| --- | --- | --- |
| `GET /branches` | Map and "near me" list | `lat`, `lng` (required), `radius` (metres, default 2,000, max 10,000), `q`, `filter[category]`, `filter[healthy]=1`, `filter[open_now]=1`, `filter[outlet]`, `cursor`, `per_page` (default 20, max 50). Sorted by distance |
| `GET /cities/{city}/outlets` | Browse without location permission | `q`, `filter[category]`, `filter[healthy]`, `cursor`, `per_page`. Sorted by name in the request language; with `q`, by relevance (first 50 results) |
| `GET /outlets/{id}` | Outlet page | Optional `lat`, `lng` to sort its branches by distance |
| `GET /branches/{id}` | One branch | — |

**Branch item:**
```json
{
  "id": "01J…", "name": "Quba Road", "address": "…",
  "location": { "lat": 24.4512, "lng": 39.6170 }, "distance_m": 420,
  "open_now": true, "closes_at": "23:00", "status": "active",
  "outlet": { "id": "01J…", "name": "…", "category": "cafe", "category_label": "Café",
              "badges": ["healthy_choice"], "logo": { "thumb": "https://cdn…", "card": "https://cdn…" } }
}
```

- `open_now` and `closes_at` are computed in `Asia/Riyadh`, with exceptions taking priority over weekly hours.
- The outlet page adds description, contact, cover, gallery, every branch with its weekly hours and current exception, and `today_hours`.
- Lists use the ADR-005 cursor: `meta.next_cursor`, `meta.per_page`; no totals.
- Only published outlets and active or temporarily closed branches are visible. Temporarily closed branches show with `status` so the app can grey them out.
- `filter[open_now]` is applied after the distance step, so a page may hold fewer than `per_page` results; `next_cursor` stays correct.

## 5. Dashboard endpoints

| Method and path | Permission |
| --- | --- |
| `GET /outlets` (page pagination, filters `status`, `category`, `city`, `q`, `trashed`), `POST /outlets`, `GET /outlets/{id}`, `PATCH /outlets/{id}`, `DELETE /outlets/{id}`, `POST /outlets/{id}/restore` | `outlets.manage` |
| `POST /outlets/{id}/publish`, `POST /outlets/{id}/suspend`, `POST /outlets/{id}/unpublish` | `outlets.manage` |
| `POST /outlets/{id}/branches`, `PATCH /branches/{id}`, `DELETE /branches/{id}`, `POST /branches/{id}/restore` | `outlets.manage` |
| `PUT /branches/{id}/hours` (whole week), `POST /branches/{id}/hour-exceptions`, `PATCH /hour-exceptions/{id}`, `DELETE /hour-exceptions/{id}` | `outlets.manage` |
| `POST /outlets/{id}/media/{collection}` (multipart), `DELETE /outlets/{id}/media/{mediaId}`, `PUT /outlets/{id}/media/gallery/order` | `outlets.manage` |
| `PUT /outlets/{id}/badges/healthy_choice` (`note`), `DELETE /outlets/{id}/badges/healthy_choice` | `outlets.badges` |

- **Publishing** needs both languages for name and category, at least one active branch with hours (or `is_open_24h`), and a logo. Otherwise `OUTLET_NOT_READY` (422) is returned with the missing items in `details`.
- **Branch location** must be inside Saudi Arabia and inside its city's boundary when the city has one; the city must be active.
- **Every change goes to the activity log** (log `outlets`), with field names only. Publishing raises the `OutletPublished` event after commit (ADR-008, for M6 and notifications later).

## 6. Photos (O8)

- `spatie/laravel-medialibrary` (approved in ADR-001); JPEG, PNG or WebP up to 5 MB.
- **Conversions** run on the `low` queue: `thumb` 200 px, `card` 640 px, `large` 1600 px, as WebP. Conversions strip EXIF metadata (including location), and only conversions are ever served; the original stays private.
- **Storage:** disk `media` = local `public` disk in development, S3-compatible bucket + CDN in staging and production (ADR-009). The URL comes from the disk, so switching needs no code change.

## 7. Fix to M3 in this step (O13)

`GET /cities/{city}/points-of-interest` (Step 3.5) did not follow ADR-005: it used `type`, `near=lat,lng` and page pagination. This step changes it to `filter[type]`, `lat` / `lng` / `radius` and cursor pagination, sharing the same list code as branches. No client uses it yet.

## 8. Demo data (ADR-010)

A `MadinahDemoSeeder` creates about 40 obviously fictional outlets ("مطعم تجريبي ١" / "Demo Restaurant 1") with branches around the Prophet's Mosque, for staging and Flutter testing. It refuses to run in production and is never run by migrations.

## 9. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| O1 | Outlet and branch | Two levels as in section 1; menus (M5) attach to the outlet |
| O2 | Categories | `restaurant`, `cafe`, `bakery`, `juice_bar`, `food_kiosk`, `supermarket` (one per outlet) |
| O3 | Status | Outlets: `draft` → `published` ⇄ `suspended` (and back to `draft`); branches: `active`, `temporarily_closed`, `closed` |
| O4 | Healthy-choice badge | Granted by hand with a note; criteria written by the nutrition team later; automatic badges from M5 data can follow |
| O5 | Who manages | `outlets.manage` for `admin`; `outlets.badges` for `admin` and `nutrition_reviewer` |
| O6 | Opening hours | Weekly hours with split shifts and past-midnight closing, plus dated exceptions (Ramadan, Hajj, holidays) that replace them |
| O7 | Search | Scout database engine with FULLTEXT on normalised columns (ADR-002 V2); Scout returns outlet IDs, location and filters are applied in SQL |
| O8 | Photos | Logo, cover, gallery of 10; 5 MB; WebP conversions without EXIF on the `low` queue; S3-compatible storage outside development |
| O9 | App lists | Map list requires a location; a city browse list covers users who refuse location; both use cursor pagination |
| O10 | Zone filter (e.g. "only in the Haram area") | Not in Phase 1; the radius search covers the map |
| O11 | Branch city | Chosen by the admin, validated through `CityLocator` (active city; inside its boundary when it has one) |
| O12 | Contact fields | Outlet phone and website; branch phone. No social links, prices or ratings in Phase 1 |
| O13 | Correct M3 points of interest to ADR-005 | Yes, in this step (section 7) |
| O14 | Demo data | Fictional Madinah demo seeder for local and staging, refused in production |

## 10. Questions for you (not blocking)

1. Who will enter the real outlets: your team in the dashboard, or a spreadsheet import? An outlet and branch import can be a later step.
2. Do you already have healthy-choice criteria from a nutritionist? They only affect who grants the badge and how, not the code.
