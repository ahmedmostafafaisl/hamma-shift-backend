# Geography module (M3) — API design for review

**Status:** approved by the API owner on 9 Dec 2026 (decisions G1–G12 as proposed).
**Scope (implementation plan, Phase 1):** cities, zones (Haram central area, Quba, Uhud…), geofences, points of interest; website map layers; dashboard management of cities, zones and points of interest.
**Decisions it implements:** ADR-002 (SRID 4326, spatial index, `ST_Contains`, `GeoPoint`), ADR-004 (permissions, guest reads), ADR-005 (API conventions), ADR-006 (Arabic and English).

Paths are relative to `/api/v1/app` (website + Flutter, guests allowed) or `/api/v1/admin` (dashboard, staff sessions with 2FA). Errors use the shared envelope.

---

## 1. What this module is for

Geography is the map backbone the other modules use:

- **Outlets (M4) and facilities (M12)** store their own points; geography tells them which city and zone a point is in.
- **The apps** draw zone layers on the map and ask "which zone am I in?" to show local context (for example Haram area tips).
- **Alerts (M10, Phase 2)** will use zones as geofences ("heat alert for everyone in the central area").
- **Points of interest** are places that are not outlets or facilities: holy sites, mosques, Haram gates, landmarks, bus stations, parking.

## 2. Data model

| Table | Columns | Notes |
| --- | --- | --- |
| `cities` | `id` ULID · `slug` unique (`madinah`) · `country_code` (ISO 3166, `SA`) · `name` JSON · `center` POINT 4326 · `boundary` POLYGON 4326 nullable · `timezone` (`Asia/Riyadh`) · `is_active` · `position` · timestamps · soft deletes | No `countries` table (G1) |
| `zones` | `id` ULID · `city_id` · `type` · `name` JSON · `description` JSON nullable · `area` MULTIPOLYGON 4326 (SPATIAL INDEX) · `area_m2` (computed on save) · `color` (`#RRGGBB`) · `is_geofence` · `is_active` · `position` · timestamps · soft deletes | Zones and geofences are one concept (G3) |
| `points_of_interest` | `id` ULID · `city_id` · `type` · `name` JSON · `description` JSON nullable · `location` POINT 4326 (SPATIAL INDEX) · `is_active` · timestamps · soft deletes | |

- Coordinates go through one shared `GeoPoint` value object (latitude, longitude) so MySQL's axis order is handled in one place; a round-trip test closes the ADR-002 follow-up on the spatial package.
- Translatable fields use `spatie/laravel-translatable`; the dashboard must send both Arabic and English (ADR-006).
- Soft deletes because these are admin content that may need restoring (ADR-002).

**Zone types (G4):** `haram_area`, `district`, `landmark_area`, `service_area`.
**Point of interest types (G5):** `holy_site`, `mosque`, `haram_gate`, `landmark`, `bus_station`, `parking`.

## 3. App endpoints (guests allowed)

| Method and path | Result |
| --- | --- |
| `GET /cities` | Active cities: `id`, `slug`, `name`, `center`, `boundary` |
| `GET /cities/{city}/zones` | Active zones of a city with their `geometry` (GeoJSON), `type`, `name`, `color`, `is_geofence` |
| `GET /cities/{city}/points-of-interest` | `filter[type]`, `lat`, `lng`, `radius` (metres, max 10,000; nearest first with `distance_m`), cursor pagination (`cursor`, `per_page` ≤ 50; corrected in Step 3.6 to follow ADR-005) |
| `GET /points-of-interest/{id}` | One point of interest |
| `GET /locate?lat=&lng=` | `{city, zones: [...]}` for that point: the city whose boundary contains it (or `null`) and every active zone containing it, smallest first (G7) |

`{city}` accepts the ULID or the slug. Responses keep the shared envelope; geometry is a GeoJSON object inside each item (`{"type": "MultiPolygon", "coordinates": [...]}`, longitude first as GeoJSON requires), so map libraries can use it directly (G8).

**Caching (G9):** cities and zone layers change rarely and are read by every map screen at peak. They are cached in Redis per city and language and invalidated when an admin saves; responses carry `Cache-Control: public, max-age=300` and an `ETag`. `/locate` and the radius search are not cached (they depend on the user's position).

## 4. Dashboard endpoints (permission `geography.manage`, G10)

| Method and path | Notes |
| --- | --- |
| `GET /cities`, `POST /cities`, `PATCH /cities/{id}`, `DELETE /cities/{id}` | Deleting a city that still has zones or points of interest answers `CITY_NOT_EMPTY` (409) |
| `GET /zones?city=&type=&search=`, `POST /zones`, `GET /zones/{id}`, `PATCH /zones/{id}`, `DELETE /zones/{id}`, `POST /zones/{id}/restore` | Geometry in and out as GeoJSON `Polygon` or `MultiPolygon` |
| `GET /points-of-interest?…`, `POST`, `GET /{id}`, `PATCH /{id}`, `DELETE /{id}`, `POST /{id}/restore` | `location` as `{lat, lng}` |

The dashboard receives every translation (`name: {ar, en}`); the app receives one language.

**Geometry validation:** valid GeoJSON; rings closed; at most 5,000 points per zone; `ST_IsValid` (no self-crossing); every point inside Saudi Arabia's bounding box (latitude 16–33, longitude 34–56); a zone or point must fall inside its city's boundary when the city has one. Errors are `VALIDATION_FAILED` with the field `geometry` or `location`.

Every create, update, delete and restore is written to the activity log (who, what, when), without geometry dumps.

## 5. Shared pieces built in this step

- `App\Shared\Geo\GeoPoint` (latitude/longitude, validation, conversion to the spatial package's `Point`) and `BoundingBox` (for the ADR-002 two-step radius search, reused by outlets and facilities).
- `App\Shared\Geo\RadiusSearch` query helper: box filter with `MBRContains` on the spatial index, then `ST_Distance_Sphere`, sorted by distance.
- A `CityLocator` contract other modules call to get the city and zones of a point, so they never query this module's tables directly (ADR-001).

## 6. Seed data (G11)

Only facts that are certain are seeded: the city **Madinah** (`madinah`, `SA`, `Asia/Riyadh`) with an approximate centre and no boundary. Zone polygons and points of interest are **not invented**: they are drawn by admins in the dashboard, or imported from GIS files you provide. Tests use synthetic shapes.

## 7. Decisions to approve

| # | Decision | Proposed |
| --- | --- | --- |
| G1 | Countries | No `countries` table in Phase 1; cities carry an ISO country code. Added when expanding to the Gulf (Phase 4) |
| G2 | Walking routes | **Not in Phase 1.** The module catalogue lists them, but the Phase 1 table does not (cities, zones, geofences, POIs). Proposed for Phase 2 or 3 |
| G3 | Geofences | A zone with `is_geofence = true`, not a separate table |
| G4 | Zone types | `haram_area`, `district`, `landmark_area`, `service_area` |
| G5 | Point of interest types | `holy_site`, `mosque`, `haram_gate`, `landmark`, `bus_station`, `parking`. Hospitals and pharmacies are facilities (M12); restaurants are outlets (M4) |
| G6 | Zone shape | `MULTIPOLYGON` (one zone may be several separate areas); the dashboard may send `Polygon`, stored as a one-part multipolygon |
| G7 | Overlapping zones | Allowed (e.g. a landmark area inside a district); `/locate` returns all of them, smallest first |
| G8 | Geometry format | GeoJSON objects inside the usual `{data, meta, links}` envelope (not a bare FeatureCollection) |
| G9 | Caching | Redis cache per city and language for cities and zones, `Cache-Control: public, max-age=300` and `ETag` on those two endpoints |
| G10 | Who manages geography | New permission `geography.manage`, granted to `admin` (and to `super_admin` implicitly) |
| G11 | Seed data | Madinah only, no invented polygons or points; real shapes from the dashboard or your GIS files |
| G12 | Point of interest text search | Not in this step; the Arabic search normaliser and FULLTEXT search (ADR-002) arrive with outlets (M4), where search matters most, and are then added to points of interest |

## 8. Questions for you (not blocking the build)

1. Do you have GIS files (GeoJSON, KML or shapefiles) for the Haram central area, Quba, Uhud and other zones? If so, an import command can load them.
2. Which zones should be geofences for Phase 2 alerts? This only sets a flag; it can be changed in the dashboard later.
