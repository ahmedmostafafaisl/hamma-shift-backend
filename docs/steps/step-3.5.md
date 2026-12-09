# Step 3.5 — Geography (M3)

Implements `docs/api/geography.md` (decisions G1–G12, approved 9 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.5-geography && git pull
sail composer install
sail artisan migrate        # creates cities, zones, points_of_interest; seeds Madinah and geography.manage
sail composer check
```

## What was built

| Area | Files |
| --- | --- |
| Shared (ADR-002) | `Shared/Geo/{GeoPoint, BoundingBox, RadiusSearch}`, `Shared/Contracts/CityLocator`, `Shared/Localization/TranslatedText` (request language, then the other launch language) |
| Module | `app/Modules/Geography`: models with SRID 4326 columns and spatial indexes, geometry validation, Redis layer cache, activity log, policy, app and dashboard controllers |
| Seed | Madinah (centre at the Prophet's Mosque, no boundary) and permission `geography.manage` for `admin` |

## Endpoints

App (guests): `GET /cities`, `GET /cities/{city}/zones`, `GET /cities/{city}/points-of-interest`, `GET /points-of-interest/{id}`, `GET /locate`.
Dashboard: cities, zones and points of interest — list, show, create, update, delete; restore for zones and points of interest.

## Points to note in review

1. **City in `/locate`.** The city is the one whose boundary contains the point. Madinah has no boundary yet
   (G11), so when no boundary matches, the city of the smallest containing zone is used.
2. **ADR-002 follow-up closed:** the spatial package's axis order is covered by tests through `GeoPoint`
   (`center` returns `{lat: 24.4672, lng: 39.6112}`; GeoJSON returns `[39.6012, 24.4572]`).
3. **Dashboard name search** uses `LIKE` on the JSON name (admin lists only); app search waits for M4 (G12).
4. **City boundaries are single polygons** (zones may be multipolygons).
