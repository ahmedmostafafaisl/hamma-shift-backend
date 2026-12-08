# Hamma Shift — Backend API

Laravel 13 backend for Hamma Shift: healthy food directory with calorie and nutrition data, food and activity tracking, health awareness alerts, medical facilities and emergency (SOS) services for visitors, Umrah performers and Hajj pilgrims. Launch city: Madinah.

This repository serves three clients through one versioned REST API:

| Client | API group | Built here |
| --- | --- | --- |
| Website (React) | `/api/v1/app` | API only |
| Flutter mobile app | `/api/v1/app` | API only |
| Admin and partner dashboard (React) | `/api/v1/admin`, `/api/v1/partner` | API only |

## Stack

PHP 8.4 · Laravel 13 · MySQL 8.4 LTS (`innodb_ft_min_token_size=2`) · Redis 7 · Pest · Larastan · Pint · Docker (Sail) · GitHub Actions

## Getting started

Requires Docker, PHP 8.4 and Composer 2.

```bash
composer setup                  # install, .env, app key
./vendor/bin/sail up -d         # PHP 8.4, MySQL 8.4, Redis 7
./vendor/bin/sail artisan migrate
curl -s http://localhost/api/v1/app/status
```

## Everyday commands

| Command | What it does |
| --- | --- |
| `composer check` | Pint (style) + Larastan (static analysis) + Pest (tests) — same as CI |
| `composer format` | Fix code style |
| `./vendor/bin/sail pest` | Run tests inside Docker (MySQL `testing` database) |
| `php artisan hamma:check-production-config` | Release gate; fails on unsafe production config |

## Code layout

```
app/
  Modules/{Module}/     one folder per business module (Actions, Http, Models, Policies, Routes …)
  Shared/               shared kernel; never depends on a module
config/modules.php      ordered list of enabled modules
docs/adr/               architecture decisions (read before changing structure)
docs/steps/             delivery steps
```

## Rules

Architecture, security and API rules are recorded in [`docs/adr`](docs/adr/README.md). Any new package, abstraction layer or deviation needs a new ADR approved first.
