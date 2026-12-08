#!/usr/bin/env bash
# Hamma Shift — Step 3.1: install the approved packages (ADR-011) and verify.
# Run once from the project root after pulling branch step-3.1-fixes:
#
#   bash docs/steps/step-3.1-install-packages.sh
#
# Needs Docker (Compose v2), Composer 2 and PHP 8.4 on the host.
# After Sail is installed, everything runs inside the PHP 8.4 container.
# Safe to re-run.

set -euo pipefail
[ -f artisan ] || { echo "Run this from the project root."; exit 1; }
step() { printf '\n== %s ==\n' "$*"; }

step "1/7 .env from .env.example (old one kept as .env.backup-step31, never committed)"
if ! grep -q '^DB_CONNECTION=mysql' .env 2>/dev/null; then
  [ -f .env ] && cp .env .env.backup-step31
  cp .env.example .env
fi

step "2/7 Sail and Larastan"
composer require --dev laravel/sail larastan/larastan --no-interaction
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force

step "3/7 Start Docker: PHP 8.4, MySQL 8.4 (min token 2), Redis 7"
# Host ports only matter for tools on your machine; containers talk inside Docker.
# Stop this project's own containers first so their ports don't count as "in use".
./vendor/bin/sail down --remove-orphans >/dev/null 2>&1 || true
port_in_use() { (echo > "/dev/tcp/127.0.0.1/$1") >/dev/null 2>&1; }
set_env() { # $1 = variable, $2 = value; replaces or appends the line in .env
  grep -v "^$1=" .env > .env.tmp || true
  printf '%s=%s\n' "$1" "$2" >> .env.tmp
  mv .env.tmp .env
}
choose_port() { # $1 = .env variable, then candidate ports; keeps the current value if it is free
  local var="$1"; shift
  local current; current="$(grep -E "^$var=" .env | cut -d= -f2 || true)"
  local p
  for p in $current "$@"; do
    if ! port_in_use "$p"; then
      if [ "$p" != "$current" ]; then
        echo "Using port $p for $var"
        set_env "$var" "$p"
      fi
      return 0
    fi
  done
  echo "No free port found for $var (tried: $current $*). Set $var in .env to a free port and re-run."
  exit 1
}
choose_port APP_PORT 80 8080 8000 8081 8088 18080
choose_port FORWARD_DB_PORT 3306 3307 3308 13306 33060
choose_port FORWARD_REDIS_PORT 6379 6380 6381 16379
./vendor/bin/sail up -d --wait

step "4/7 Production packages"
./vendor/bin/sail composer require --no-interaction \
  laravel/horizon laravel/scout laravel/pulse \
  spatie/laravel-permission spatie/laravel-translatable spatie/laravel-query-builder \
  spatie/laravel-medialibrary spatie/laravel-activitylog \
  matanyadaev/laravel-eloquent-spatial propaganistas/laravel-phone \
  pragmarx/google2fa-laravel dedoc/scramble

step "5/7 Sanctum (install:api) and package config/migrations"
./vendor/bin/sail artisan install:api --no-interaction
[ -f app/Providers/HorizonServiceProvider.php ] || ./vendor/bin/sail artisan horizon:install
./vendor/bin/sail artisan vendor:publish --provider="Laravel\Pulse\PulseServiceProvider"
./vendor/bin/sail artisan vendor:publish --provider="Laravel\Scout\ScoutServiceProvider"
./vendor/bin/sail artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
./vendor/bin/sail artisan vendor:publish --provider="Spatie\MediaLibrary\MediaLibraryServiceProvider" --tag="medialibrary-migrations"
./vendor/bin/sail artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"
./vendor/bin/sail artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-config"
./vendor/bin/sail artisan vendor:publish --provider="Dedoc\Scramble\ScrambleServiceProvider" --tag="scramble-config"

# install:api keeps an existing routes/api.php; make sure no unversioned route slipped in.
if grep -q "Route::" routes/api.php; then
  echo "routes/api.php contains routes. Remove them: API routes belong to modules (ADR-005)."; exit 1
fi

step "6/7 Migrate and format"
./vendor/bin/sail artisan migrate:fresh --force
./vendor/bin/sail composer format

step "7/7 Checks (same as CI)"
./vendor/bin/sail composer check
APP_PORT_VALUE="$(grep -E '^APP_PORT=' .env | cut -d= -f2)"
curl -fsS "http://localhost:${APP_PORT_VALUE:-80}/api/v1/app/status" && echo

printf '\nDone. Commit composer.json, composer.lock, bootstrap/, config/, database/migrations/, then push.\n'
