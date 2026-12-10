# Step 3.8 — Food diary (M7)

Implements `docs/api/diary.md` (decisions D1–D12, approved 10 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.8-diary && git pull
composer install
php artisan migrate
composer check
```

No new packages and no new `.env` settings.

## What was built

| Area | Files |
| --- | --- |
| Shared | `Contracts/EnergyProfileProvider` and `Nutrition/EnergyProfile`: what the budget needs from the health profile |
| Health profile (M2) | `Services/HealthEnergyProfileProvider`: birth year and sex always; weight, height, activity level and goal only with the `health_profile` consent |
| Nutrition (M5) | `Events/MenuItemVerified` (D10), raised after commit when values are verified, for menu items and products |
| Module | `app/Modules/Diary`: entries (menu item, product, manual), history with cursor, day and range views, calorie budget, recent items, settings, water, eraser, rate limit |

## Points to note in review

1. **Budget rounding.** The profile-based budget is rounded to the nearest 10 kcal (for example 2,635 → 2,640), so the number does not look more precise than the formula is.
2. **Nutrients nobody logged.** A day total is `null` for a nutrient that none of that day's entries has (for example fat when only calories were typed); calories are always a number.
3. **Range view budget.** `GET /me/diary/days` shows the current budget once in `meta`, not a budget per past day (budgets are not stored, D6).
4. **Recent items** come from the last 30 days, grouped by dish, product or manual name, with the latest entry for one-tap logging.
5. **Meals** are listed in the day in this order: suhoor, breakfast, lunch, snack, iftar, dinner.
6. **Error code added:** `NUTRITION_NOT_VERIFIED` (422).

## Still open (not blocking)

- The medical advisor to confirm the budget formula, factors, goal adjustments and floors (D6).
- The reference food database for generic foods (D5, N12).
- Barcode data vendor, SFDA allergen list, S3 package approval (from earlier steps).
