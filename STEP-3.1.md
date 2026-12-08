# Hamma Shift — Step 3.1: Project foundation

**Goal:** a Laravel 13 project with every approved package installed and proven to boot, the module loader (ADR-001), local Docker environment matching ADR-002/009, CI on GitHub Actions, Dependabot, and the production-config release gate.

**In this step:** project creation, packages, config, module loader, one infrastructure module (`System`, a status endpoint), tests that prove the foundation works.

**Not in this step (next):**

- Step 3.2 Shared kernel: error envelope and stable error codes, request ID, locale resolution, log redaction, MySQL idempotency store, outbox base, Horizon queues (`critical`, `high`, `default`, `low`), PHPStan level 8.
- Step 3.3 Identity module: users with ULIDs, OTP, email + password, Sanctum devices, roles, staff 2FA.

---

## Prerequisites

- PHP 8.4 CLI and Composer 2 on your machine (same as the compatibility check)
- Docker with Compose v2
- An empty GitHub repository (e.g. `hamma-shift-backend`)

---

## 3.1.1 Create the project

```bash
composer create-project laravel/laravel:^13.0 hamma-shift-backend
cd hamma-shift-backend
php artisan --version          # expect: Laravel Framework 13.x
git init -b main
git add -A && git commit -m "chore: Laravel 13 skeleton"
```

## 3.1.2 Copy the overlay files from this archive

```bash
cp -R /path/to/hamma-step-3.1/overlay/. .
cp .env.example .env
php artisan key:generate
```

## 3.1.3 Install the approved packages (ADR-011)

```bash
# Production packages (Sanctum comes in through install:api below)
composer require laravel/horizon laravel/scout laravel/pulse \
  spatie/laravel-permission spatie/laravel-translatable spatie/laravel-query-builder \
  spatie/laravel-medialibrary spatie/laravel-activitylog \
  matanyadaev/laravel-eloquent-spatial propaganistas/laravel-phone \
  pragmarx/google2fa-laravel dedoc/scramble

# Sanctum + routes/api.php. Answer "no" if it offers to run migrations (the database isn't up yet).
php artisan install:api

# Development packages
composer require --dev larastan/larastan

# Pest — skip these two lines if composer.json already lists pestphp/pest
composer remove --dev phpunit/phpunit
composer require --dev pestphp/pest pestphp/pest-plugin-laravel --with-all-dependencies

# Already in the Laravel skeleton; confirm they are present:
composer show laravel/pint laravel/sail nunomaduro/collision fakerphp/faker
```

Do **not** run `pest --init`; the archive already provides `tests/Pest.php`.

## 3.1.4 Publish package config and migrations

```bash
php artisan horizon:install
php artisan vendor:publish --provider="Laravel\Pulse\PulseServiceProvider"
php artisan vendor:publish --provider="Laravel\Scout\ScoutServiceProvider"
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan vendor:publish --provider="Spatie\MediaLibrary\MediaLibraryServiceProvider" --tag="medialibrary-migrations"
php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"
php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-config"
php artisan vendor:publish --provider="Dedoc\Scramble\ScrambleServiceProvider" --tag="scramble-config"
```

## 3.1.5 Two manual edits

**`bootstrap/providers.php`** — add the module loader as the last entry:

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\HorizonServiceProvider::class,   // added by horizon:install
    App\Shared\Providers\ModulesServiceProvider::class,
];
```

**`routes/api.php`** — remove the default `/user` route that `install:api` adds. All API routes come from modules under `/api/v1/...`; an unversioned `/api/user` must not exist. Leave the file as:

```php
<?php

declare(strict_types=1);

// API routes are registered by modules (app/Modules/*/Routes) under /api/v1/{app,admin,partner}.
```

## 3.1.6 Start Docker, migrate, run all checks

```bash
./vendor/bin/sail up -d                 # MySQL 8.4 (min token 2) + Redis 7 + PHP 8.4
./vendor/bin/sail artisan migrate

./vendor/bin/pint                       # one-time: adds declare(strict_types=1) to skeleton and published files
./vendor/bin/sail pest                  # Arch + Unit + Feature
./vendor/bin/sail bin phpstan analyse --memory-limit=1G
./vendor/bin/sail artisan hamma:check-production-config     # expect: "Skipped: APP_ENV is not production."
curl -s http://localhost/api/v1/app/status                  # expect: {"data":{"status":"ok","api_version":"v1"}}
```

If MySQL was started earlier with different settings, reset it once: `./vendor/bin/sail down -v` then `up -d` again.

## 3.1.7 Push and let CI run

```bash
git add -A
git commit -m "chore: Step 3.1 project foundation (modules, tooling, CI)"
git remote add origin git@github.com:<your-org>/hamma-shift-backend.git
git push -u origin main
```

In the GitHub repository settings:

- Enable **Dependabot alerts** and **security updates** (Settings → Code security).
- Protect `main`: require the **CI / Lint, analyse, test** check to pass before merging.

---

## Files in this step

| File | New / changed | Purpose |
| --- | --- | --- |
| `compose.yaml` | Replaces Sail default | MySQL 8.4 with `innodb_ft_min_token_size=2`, `utf8mb4_0900_ai_ci`; Redis 7; PHP 8.4 runtime |
| `.env.example` | Replaces | Arabic locale, MySQL/Redis settings, Scout database driver, `OTP_TEST_MODE=false` |
| `phpunit.xml` | Replaces | Tests on MySQL `testing` database (never SQLite), Arch/Unit/Feature suites |
| `pint.json` | New | Laravel preset + `declare(strict_types=1)` everywhere |
| `phpstan.neon` | New | Larastan level 6 on `app`, `config`, `routes` (level 8 in Step 3.2) |
| `.github/workflows/ci.yml` | New | MySQL 8.4 with required flags, Redis, Pint, Larastan, migrations, Pest, `composer audit`, OpenAPI export |
| `.github/dependabot.yml` | New | Weekly Composer and GitHub Actions updates, grouped |
| `config/modules.php` | New | Explicit, ordered list of module providers |
| `app/Shared/Providers/ModulesServiceProvider.php` | New | Registers modules and shared console commands |
| `app/Shared/Providers/ModuleServiceProvider.php` | New | Base provider: loads `Routes/{app,admin,partner}.php` under `/api/v1/...`, migrations, translations |
| `app/Shared/Security/ProductionConfigCheck.php` | New | Release gate logic (debug, app key, test OTP, dev-only drivers) |
| `app/Shared/Console/Commands/CheckProductionConfigCommand.php` | New | `php artisan hamma:check-production-config`, exit 1 on problems |
| `app/Modules/System/...` | New | Infrastructure module: `GET /api/v1/app/status` |
| `tests/Pest.php` | Replaces | Feature tests use the app; Unit/Arch stay framework-free |
| `tests/Arch/ArchitectureTest.php` | New | ADR-001 rules: no debug helpers, security preset, strict types, Shared ↛ Modules, Modules ↛ Integrations |
| `tests/Unit/Shared/ProductionConfigCheckTest.php` | New | Gate logic incl. "test OTP code never appears in messages" |
| `tests/Feature/System/StatusEndpointTest.php` | New | Module loader, route naming, no unversioned route, gate command |
| `tests/Feature/Smoke/PackagesTest.php` | New | Each of the 20 packages boots on Laravel 13 (ADR-011 runtime follow-up) |
| `tests/Feature/Smoke/DatabaseAndRedisTest.php` | New | MySQL 8.4, min token 2, collation, Redis, **spatial package axis order** (ADR-002 risk) |
| `docs/adr/README.md`, `docs/adr/step-2-architecture-decision-records.md` | New | ADRs committed with the code |

Manual edits: `bootstrap/providers.php`, `routes/api.php` (3.1.5).

---

## Expected results

| Check | Expected |
| --- | --- |
| `sail pest` | All tests pass (about 40 including datasets). The Scramble export test may show as skipped if your Scramble version has no `scramble:export` command. |
| `phpstan analyse` | No errors at level 6 |
| `pint --test` | No changes needed (after the one-time `pint` run) |
| `hamma:check-production-config` | "Skipped" locally |
| GitHub Actions | Green on `main` |

If any smoke test fails, don't work around it: send me the failure. Each one maps to a specific package or ADR risk.

## Please send back

1. The `sail pest` summary line and any failures
2. The PHPStan result
3. The CI run status (green or the failing step)
4. Output of `composer show --direct` (so ADR-011 records the exact versions now locked in `composer.lock`)

## Known follow-up recorded for Step 3.3 (Identity)

Published package migrations reference users with **integer** IDs (`personal_access_tokens.tokenable_id`, Spatie Permission `model_id`, media `model_id`, activity log `subject_id`/`causer_id`). ADR-002 makes users ULIDs. Step 3.3 changes these published migrations to ULID morphs before any shared environment exists; until then, `migrate:fresh` locally is fine.

## Small choices made in this step (tell me if you want them changed)

- `System` is a tiny infrastructure module for the status endpoint (not one of the 19 product modules).
- PHPStan starts at level 6 and moves to level 8 in Step 3.2.
- Dependabot runs Sundays 06:00 Riyadh time, at most 5 open Composer PRs, grouped by Laravel / Spatie / dev tools.
- CI starts MySQL with `docker run` because GitHub service containers cannot pass server flags such as `--innodb-ft-min-token-size=2`.
