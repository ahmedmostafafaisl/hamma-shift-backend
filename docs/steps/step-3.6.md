# Step 3.6 — Outlet directory (M4)

Implements `docs/api/outlets.md` (decisions O1–O14, approved 9 Dec 2026).

## Commands after pulling

```bash
git checkout step-3.6-outlets && git pull
composer install
php artisan migrate
php artisan storage:link                  # serves photo conversions locally
composer check
# optional, local/staging only:
php artisan db:seed --class="App\Modules\Outlets\Database\Seeders\MadinahDemoSeeder"
```

`.env`: `SCOUT_DRIVER=database` (already in `.env.example`), `MEDIA_PUBLIC_DISK=media`, `MEDIA_PRIVATE_DISK=media_originals`.

## What was built

| Area | Files |
| --- | --- |
| Shared | `Search/ArabicSearchNormalizer` (ADR-002 N2), `Pagination/KeysetCursor` (ADR-005 app lists), radius search with cursor, `CityLocator` gains `isActiveCity`, `activeCityId`, `cityContains` |
| Module | `app/Modules/Outlets`: outlets, branches, weekly hours and dated exceptions, healthy-choice badge, photos, publishing, search through Scout, demo seeder |
| Config | `config/media-library.php`, `media` and `media_originals` disks, Scout default `database` |
| M3 fix (O13) | Points of interest list now uses `filter[type]`, `lat`/`lng`/`radius` and cursor pagination |

## Points to note in review

1. **Search ranking in the city list.** Scout's database engine returns matches in MySQL's relevance order,
   which the city list keeps (first 50). The map list always sorts by distance.
2. **S3 storage needs one package.** Staging and production storage (ADR-009) needs
   `league/flysystem-aws-s3-v3`, which is not installed. AGENTS.md requires an approved ADR for a new
   package: please approve it as an ADR-009 addendum before staging. Locally, photos use the local disks.
3. **`filter[open_now]`** is applied after the distance step, so a page can hold fewer than `per_page` items
   (as designed); `next_cursor` stays correct.
4. **Cross-module foreign key:** `branches.city_id` references `cities`. Reads go through `CityLocator`; the
   foreign key only protects integrity (a city with branches cannot be deleted at database level).
5. **Tests that need committed rows** (FULLTEXT) use a new `TruncatesCommittedData` trait that keeps the
   rows seeded by migrations.
