#!/usr/bin/env bash
#
# Zero-downtime deploy of the Toshiko store (see deploy/README.md).
#
# Layout on the server (APP_ROOT, default /var/www/toshiko):
#   releases/<timestamp>/   one checkout per deploy (the Laravel app is in its web/ folder)
#   shared/.env             production settings (never in git)
#   shared/storage/         uploads, logs, sessions, cache, derived images (kept across releases)
#   current -> releases/<timestamp>   what nginx, PHP-FPM, cron and supervisor use
#
# Usage (as the deploy user, which owns APP_ROOT and may `sudo systemctl reload php8.3-fpm`):
#   REPO=git@github.com:owner/repo.git deploy/deploy.sh            # deploy branch main
#   REPO=… BRANCH=release-2026-12 deploy/deploy.sh
#   deploy/deploy.sh --rollback                                    # back to the previous release
#
set -Eeuo pipefail

APP_ROOT="${APP_ROOT:-/var/www/toshiko}"
BRANCH="${BRANCH:-main}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
FPM_SERVICE="${FPM_SERVICE:-php8.3-fpm}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"

log() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

reload_php() {
    # OPcache runs with validate_timestamps=0: only a reload makes PHP-FPM see the new code.
    if command -v systemctl >/dev/null 2>&1; then
        sudo systemctl reload "$FPM_SERVICE" || fail "could not reload $FPM_SERVICE"
    else
        log "systemctl not found: reload PHP-FPM yourself"
    fi
}

switch_to() {
    local release="$1"
    ln -sfn "$release" "$APP_ROOT/current.tmp"
    mv -Tf "$APP_ROOT/current.tmp" "$APP_ROOT/current"   # atomic rename
}

if [[ "${1:-}" == "--rollback" ]]; then
    current="$(readlink -f "$APP_ROOT/current")"
    previous="$(find "$APP_ROOT/releases" -mindepth 1 -maxdepth 1 -type d | sort | grep -B1 -x "$current" | head -n1)"
    [[ -n "$previous" && "$previous" != "$current" ]] || fail "no previous release to roll back to"
    log "Rolling back to $previous (database migrations are NOT reverted)"
    switch_to "$previous"
    reload_php
    (cd "$previous/web" && "$PHP" artisan queue:restart && "$PHP" artisan page-cache:clear)
    exit 0
fi

[[ -n "${REPO:-}" ]] || fail "set REPO to the git URL of the repository"
[[ -f "$APP_ROOT/shared/.env" ]] || fail "missing $APP_ROOT/shared/.env (see deploy/README.md, first install)"

release="$APP_ROOT/releases/$(date +%Y%m%d%H%M%S)"
log "Cloning $BRANCH into $release"
mkdir -p "$APP_ROOT/releases" "$APP_ROOT/shared/storage"
git clone --depth 1 --branch "$BRANCH" "$REPO" "$release"
cd "$release/web"

log "Linking shared .env and storage"
ln -sfn "$APP_ROOT/shared/.env" .env
if [[ ! -d "$APP_ROOT/shared/storage/app" ]]; then
    cp -a storage/. "$APP_ROOT/shared/storage/"
fi
rm -rf storage
ln -sfn "$APP_ROOT/shared/storage" storage
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public bootstrap/cache

log "Installing PHP dependencies"
"$COMPOSER" install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader

log "Building assets"
npm ci --no-audit --no-fund
# Always the default public/build in production (never a VITE_BUILD_DIRECTORY of a dev machine).
env -u VITE_BUILD_DIRECTORY npm run build
rm -rf node_modules

log "Migrating the database"
"$PHP" artisan migrate --force

log "Linking public/storage and caching config, routes, views, events"
"$PHP" artisan storage:link --force
"$PHP" artisan optimize

log "Switching current -> $release"
switch_to "$release"
reload_php

log "Restarting queue workers and clearing the page cache"
"$PHP" artisan queue:restart
"$PHP" artisan page-cache:clear
# Optional: fill the cache for the first visitors (fails loudly when a page answers 5xx).
"$PHP" artisan page-cache:warm || log "page-cache:warm reported failing pages (see the table above)"

log "Removing old releases (keeping $KEEP_RELEASES)"
find "$APP_ROOT/releases" -mindepth 1 -maxdepth 1 -type d | sort | head -n "-$KEEP_RELEASES" | xargs -r rm -rf

log "Deployed $(basename "$release")"
