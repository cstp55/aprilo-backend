#!/usr/bin/env bash
# ==============================================================================
# Aprilo Infotech — Demo Environment Bootstrap & Nightly Reset Script (cPanel)
# Usage: bash scripts/setup-demo.sh [--fresh]
#   Default: runs migrations + idempotent DemoShowcaseSeeder (safe, preserves extra data)
#   --fresh: wipes demo DB and reseeds cleanly (ONLY allowed when APP_ENV=demo!)
# ==============================================================================
set -euo pipefail

PHP_BIN="${PHP_BIN:-php}"

if [ ! -f ".env" ]; then
  echo "ERROR: .env not found. Copy .env.demo.example to .env and configure your demo DB first."
  exit 1
fi

APP_ENV_VAL=$(grep -E '^APP_ENV=' .env | cut -d '=' -f2 | tr -d '"' | tr -d "'" | tr -d '\r')
if [ "$APP_ENV_VAL" != "demo" ] && [ "$APP_ENV_VAL" != "local" ]; then
  echo "ABORTING: scripts/setup-demo.sh may ONLY run when APP_ENV=demo or local (current: ${APP_ENV_VAL})."
  exit 1
fi

echo "==> Setting up Aprilo Demo Environment (APP_ENV=${APP_ENV_VAL})..."

if [ "${1:-}" = "--fresh" ]; then
  echo "==> Running migrate:fresh on isolated demo DB..."
  "$PHP_BIN" artisan migrate:fresh --force
else
  "$PHP_BIN" artisan migrate --force
fi

echo "==> Seeding DemoShowcaseSeeder..."
"$PHP_BIN" artisan db:seed --class=DemoShowcaseSeeder --force

echo "==> Linking storage & warming caches..."
"$PHP_BIN" artisan storage:link || true
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

echo "==> Aprilo Demo Environment is ready!"
