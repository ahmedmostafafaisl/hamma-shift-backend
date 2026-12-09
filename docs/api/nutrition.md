# Menu and nutrition (M5) — API design for review

**Status:** approved by the API owner on 9 Dec 2026 (decisions N1–N14 as proposed, including the `openspout/openspout` package).
**Scope (implementation plan, Phase 1):** menu items, calories, macros, sodium, sugar, allergens, portion sizes, nutrition source (SFDA label, lab, estimate), verification status, barcode products. Website and app: menu, dish detail, calorie labels. Dashboard: menu editor, Excel import, verification queue.
**Decisions it implements:** ADR-002 (units in column names, `decimal(8,2)`, provenance `source` + `verification_status`, soft deletes), ADR-004 (`nutrition_reviewer`, `nutrition.verify`), ADR-005 (`filter[max_kcal]`, envelope), ADR-006 (both languages required, also in imports), ADR-008 (`ProductNutritionLookup` contract, imports on `low`).

Module: `app/Modules/Nutrition`. It reads outlets through Eloquent relationships (allowed by ADR-001) and never writes them.

---

## 1. Core rule: only verified nutrition is shown

Every set of nutrition values is a **submission** carrying its source and a review status. The app and website only ever show the item's **current verified** submission, labelled by source:

| `source` | Shown as |
| --- | --- |
| `label` (SFDA-compliant label) | "From the label" |
| `lab` (laboratory analysis) | "Lab tested" |
| `partner` (declared by the outlet) | "Declared by the outlet" |
| `reference_estimate` (estimated from reference foods) | "Estimated" |

- A new submission (an edit or an import) starts as `pending`. The previous verified values stay visible until a reviewer verifies the new ones.
- An item with no verified submission shows `"nutrition": null` and `"nutrition_status": "pending"`. The app shows "Nutrition being verified", never unverified numbers (N2).
- Allergens are part of the submission, so they are reviewed with the numbers (N5).

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `menu_sections` | `id` ULID · `outlet_id` · `name` JSON · `position` · timestamps | "Breakfast", "Hot drinks"… |
| `menu_items` | `id` ULID · `outlet_id` · `section_id` nullable · `name` JSON · `description` JSON nullable · `name_ar`/`name_en` (generated) · `search_ar`/`search_en` (normalised, FULLTEXT) · `external_ref` nullable (outlet's item code, used by re-imports) · `is_available` · `position` · `current_nutrition_id` nullable · timestamps · soft deletes | Photo: medialibrary `photo` (same rules as outlet photos) |
| `products` | `id` ULID · `gtin` unique (8, 12, 13 or 14 digits, check digit validated) · `name` JSON · `brand` JSON nullable · `is_active` · `current_nutrition_id` nullable · timestamps · soft deletes | Supermarket barcode products |
| `nutrition_submissions` | `id` ULID · `subject_type` / `subject_id` (menu item or product) · `basis` (`per_serving`, `per_100g`, `per_100ml`) · `serving_size` decimal · `serving_unit` (`g`, `ml`, `piece`) · `serving_label` JSON nullable ("1 plate") · `energy_kcal` · `protein_g` · `carbohydrate_g` · `sugars_g` · `fat_g` · `saturated_fat_g` · `fibre_g` · `sodium_mg` (all `decimal(8,2)`, null = unknown; energy required) · `allergens` JSON (codes) · `may_contain` JSON (codes) · `source` · `evidence_note` · `status` (`pending`, `verified`, `rejected`, `superseded`) · `submitted_by` · `submitted_via` (`dashboard`, `import`) · `reviewed_by` · `reviewed_at` · `rejection_reason` · timestamps | Append-only history, which is the plan's `verification_logs`. Evidence photo: private medialibrary collection, staff only |
| `nutrition_imports` | `id` ULID · `outlet_id` · `uploaded_by` · `file_name` · `status` (`queued`, `processing`, `completed`, `failed`) · `dry_run` · counts (`rows`, `created`, `updated`, `failed`) · `errors` JSON (row, column, message) · timestamps | The uploaded file is private and deleted after 30 days |

**Allergens (N4):** the 14-allergen list moves from the Health profile module to the shared kernel (`App\Shared\Nutrition\Allergen`), so menus (M5) and a user's allergies (M2) use exactly the same codes. Codes and API are unchanged.

**Portions (N3):** one serving per item. Size variants ("small / large latte") are separate items in the same section, each with its own values.

## 3. App endpoints (guests allowed)

| Method and path | Purpose | Parameters |
| --- | --- | --- |
| `GET /outlets/{id}/menu` | The menu of a published outlet: sections with their items | `filter[max_kcal]`, `filter[exclude_allergens]=peanuts,milk`, `filter[verified_only]=1` |
| `GET /menu-items/{id}` | Dish detail: full values, serving, source label, allergens, photo | — |
| `GET /products/barcode/{gtin}` | Supermarket product by barcode | — |

**Menu item in a list:**
```json
{ "id": "01J…", "name": "Grilled chicken salad", "photo": { "thumb": "…", "card": "…" },
  "is_available": true, "nutrition_status": "verified",
  "energy_kcal": 420, "source": "label", "source_label": "From the label",
  "allergens": ["milk"], "may_contain": ["sesame"] }
```

- The detail adds the serving (`basis`, `serving_size`, `serving_unit`, `serving_label`), every nutrient, `verified_at`, and the description.
- `exclude_allergens` removes items that contain or may contain any listed allergen; items without verified values are also removed, since we can't know. The app fills the list from the user's profile on the device; the server never reads health data for this (ADR-007).
- **Rounding for display:** kcal to whole numbers; grams to 1 decimal; sodium in whole mg. Stored values are kept as entered.
- Menus are not paginated (an outlet menu is a few hundred items at most). Responses carry an `ETag`.
- **Barcodes:** the local `products` table is looked up first. If the barcode isn't there, the `ProductNutritionLookup` contract (ADR-008) is asked; until a vendor is chosen its adapter finds nothing, and the answer is `PRODUCT_NOT_FOUND` (404). Anything a vendor returns is stored as a `pending` submission with `source = partner`, and is shown only once verified (N9).

## 4. Dashboard endpoints

| Method and path | Permission |
| --- | --- |
| `GET/POST /outlets/{id}/menu-sections`, `PATCH/DELETE /menu-sections/{id}`, `PUT /outlets/{id}/menu-sections/order` | `menus.manage` |
| `GET /outlets/{id}/menu-items` (all items with current and pending values), `POST /outlets/{id}/menu-items`, `GET/PATCH/DELETE /menu-items/{id}`, `POST /menu-items/{id}/restore`, photo upload and delete | `menus.manage` |
| `POST /menu-items/{id}/nutrition`, `POST /products/{id}/nutrition` (new submission; optional evidence photo) | `menus.manage` |
| `GET /nutrition/queue` (pending submissions; filters `outlet`, `source`, `submitted_via`; page pagination) | `nutrition.verify` |
| `POST /nutrition/submissions/{id}/verify`, `POST /nutrition/submissions/{id}/reject` (`reason` required) | `nutrition.verify` |
| `GET /nutrition/subjects/{type}/{id}/history` | `menus.manage` |
| `GET/POST /products`, `GET/PATCH/DELETE /products/{id}` | `menus.manage` |
| `POST /outlets/{id}/menu-imports` (multipart; `dry_run`), `GET /menu-imports/{id}`, `GET /menu-imports/template` | `menus.import` |

- **Four-eyes rule (N7):** nobody can verify or reject their own submission; the queue hides them from their author. Verifying marks the submission `verified`, marks the previous one `superseded`, and moves `current_nutrition_id`, all in one transaction.
- **Sanity checks on every submission (N8):** energy must be roughly consistent with macros (4 × protein + 4 × carbohydrate + 9 × fat within ±20% or ±30 kcal), sugars ≤ carbohydrates, saturated fat ≤ fat, and every value within sane maxima. Breaking one is a validation error unless the submission sets `override_reason`, which reviewers see in the queue.
- **Audit:** every change goes to the activity log (`nutrition` log), with IDs and field names.

## 5. Excel and CSV import (N10, N11)

- One file per outlet; `.xlsx` or `.csv` (UTF-8); up to 5,000 rows and 10 MB. Processed by a queued job on `low`.
- **Template columns:** `external_ref`, `section_ar`, `section_en`, `name_ar`, `name_en`, `description_ar`, `description_en`, `basis`, `serving_size`, `serving_unit`, `serving_label_ar`, `serving_label_en`, `energy_kcal`, `protein_g`, `carbohydrate_g`, `sugars_g`, `fat_g`, `saturated_fat_g`, `fibre_g`, `sodium_mg`, `allergens` (codes separated by `|`), `may_contain`, `source`, `is_available`.
- **Row by row:** valid rows are imported; invalid rows are reported with row, column and message. Both languages are required, as in the dashboard (ADR-006). Rows with an existing `external_ref` update that item. Changed values become a new `pending` submission; unchanged values create nothing.
- `dry_run=1` validates and reports without saving, so a data-entry team can fix the file first.
- **Imported values are never auto-verified;** they go to the verification queue.

## 6. Permissions (N6)

| Permission | Roles |
| --- | --- |
| `menus.manage` | `admin`, `nutrition_reviewer` |
| `menus.import` | `admin`, `nutrition_reviewer` |
| `nutrition.verify` | `admin`, `nutrition_reviewer` |

## 7. What other modules will use

- **M6 alternatives (Phase 2)** reads verified values and allergens.
- **M7 diary** logs a menu item or product with a snapshot of its verified values at that moment (a later correction does not rewrite past diary entries).
- **M4 search** is not extended to dish names in this step. "Which outlets serve salad" can come with M6 (N13).

## 8. Packages

`.xlsx` reading needs a package; none is approved. Proposed: **`openspout/openspout`** (MIT; streams rows, so 5,000-row files use little memory; no other dependencies). AGENTS.md requires an approved ADR for it: please approve it as an addendum to ADR-001's package list (N11). If not approved, this step ships CSV import only, and the dashboard exports from Excel as CSV.

## 9. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| N1 | Module | `Nutrition` module owning sections, items, products, submissions and imports |
| N2 | Display rule | Only verified values are shown, labelled by source; otherwise `nutrition_status: pending` and no numbers |
| N3 | Portions | One serving per item; size variants are separate items |
| N4 | Allergens list | Moves to the shared kernel so M2 and M5 share codes; also `may_contain` (traces) |
| N5 | Allergens reviewed | Allergens are part of the nutrition submission and verified with it |
| N6 | Permissions | `menus.manage`, `menus.import`, `nutrition.verify` for `admin` and `nutrition_reviewer` |
| N7 | Four-eyes | Nobody verifies their own submission |
| N8 | Sanity checks | Energy vs macros, sugars ≤ carbs, saturated ≤ fat, maxima; override needs a reason |
| N9 | Barcode products | Local products first, then the `ProductNutritionLookup` contract (no vendor yet → not found); external data is pending until verified |
| N10 | Import behaviour | Per outlet, row by row, upsert by `external_ref`, dry run, never auto-verified |
| N11 | Excel support | `openspout/openspout` for `.xlsx` (package approval needed); CSV in any case |
| N12 | Generic food reference table | Not in this step; it belongs with the diary's manual entry (M7) once the reference database is chosen |
| N13 | Dish search across outlets | Not in this step (M6) |
| N14 | Prices | Not stored (as decided for outlets, O12) |

## 10. Questions for you (not blocking)

1. Is there an existing nutrition source to import from (a municipality list, SFDA data, partner spreadsheets)? It shapes the template, not the code.
2. Has the barcode data vendor (ADR-008) been chosen? Until then barcode lookups only find products entered in the dashboard.
