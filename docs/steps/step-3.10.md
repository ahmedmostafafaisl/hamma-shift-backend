# Step 3.10 — Physical activity

Implements `docs/api/activity.md` (decisions A1–A10, approved 10 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.10-activity && git pull
composer install
php artisan migrate
composer check
```

No new packages and no new `.env` settings.

## What was built

`app/Modules/Activity`: sync of daily totals from Apple Health or Health Connect (idempotent, 60 writes an hour), manual day values, day and range views merging sources by the highest value, step target, disconnect (one source or all), `ActivitySynced` event, eraser.

## Points to note in review

1. **No ownership policy class.** Activity has no endpoint that takes another record's ID: every read and write is scoped to the signed-in user's own rows, so there is nothing for a policy to compare. Another user (super admin included) simply sees their own, empty, data.
2. **Progress** is `steps / target`, rounded to two decimals (1.3 = 130 %).
3. **Manual values** are one row per day: saving again replaces them; deleting removes only the manual row.
4. **Unknown fields are refused** in a sync day (for example `heart_rate`), so the app cannot send health readings by mistake (A2).

## Still open (not blocking)

- The medical advisor to confirm the 7,000-step default (A6).
- Earlier items: push vendor, barcode vendor, SFDA allergen list, S3 package, evidence endpoint, calorie budget sign-off.
