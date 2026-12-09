# Step 3.7 — Menu and nutrition (M5)

Implements `docs/api/nutrition.md` (decisions N1–N14, approved 9 Dec 2026, including `openspout/openspout`).

## Commands after pulling

```bash
git checkout step-3.7-nutrition && git pull
composer install            # adds openspout/openspout (needs ext-zip, ext-xmlreader)
php artisan migrate
composer check
```

The import job runs on the `low` queue: keep a worker running locally (`php artisan queue:work --queue=critical,high,default,low`) or set `QUEUE_CONNECTION=sync`.

## What was built

| Area | Files |
| --- | --- |
| Shared | `Nutrition/Allergen` (moved from HealthProfile, decision N4; labels now in `lang/{ar,en}/allergens.php`), `Nutrition/Gtin` (check digit, GTIN-14 storage), `Contracts/ProductNutritionLookup` + `Nutrition/ProductNutritionData` |
| Integration | `Integrations/Nutrition/NullProductNutritionLookup` (finds nothing until a barcode vendor is chosen, N9) |
| Module | `app/Modules/Nutrition`: menu sections and items, products, append-only nutrition submissions with review, sanity checks, imports (`.xlsx` via openspout, UTF-8 `.csv`), app menu, dish detail and barcode lookup |
| Schedule | `model:prune` now also deletes menu import files older than 30 days (the import report stays) |

## Points to note in review

1. **Menu shape.** `GET /app/outlets/{id}/menu` returns `data: {outlet_id, sections: [{id, name, items}]}`. Items without a section come last in a section with `id: null, name: null`. Sections left empty after filtering are omitted.
2. **Unchanged submissions.** Posting values equal to the current verified or latest pending values returns `200` with `data: null, meta.unchanged: true` and creates nothing (same rule as re-imports).
3. **Evidence download (small addition).** Reviewers need to see the label photo to verify, so `GET /admin/nutrition/submissions/{id}/evidence` streams it (`nutrition.verify`). The file stays on the private disk and never gets a public URL. Please confirm or tell me to remove it.
4. **Vendor results** are stored with `submitted_via = lookup` (besides `dashboard` and `import`) and no submitter, so any reviewer can verify them.
5. **Import sections** are matched by English name within the outlet and created when missing.
6. **Super admin and four eyes.** The four-eyes rule also applies to super admins: nobody verifies or rejects their own submission (`SELF_REVIEW_FORBIDDEN`, 403).
7. **Error codes added:** `PRODUCT_NOT_FOUND` (404), `SELF_REVIEW_FORBIDDEN` (403), `SUBMISSION_NOT_PENDING` (409).

## Still open (not blocking)

- Barcode data vendor and its licence (ADR-008); until then barcodes not entered by staff answer `PRODUCT_NOT_FOUND`.
- The allergen list against SFDA labelling rules.
- S3 package `league/flysystem-aws-s3-v3` (from Step 3.6) still awaits approval.
