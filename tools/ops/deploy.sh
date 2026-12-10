#!/usr/bin/env bash
# Updates an installed site to a commit: maintenance mode, backup, fast-forward, packages, assets, migrations, caches.
# Usage: bash tools/ops/deploy.sh <git-ref> <backup-root>
# On any failure the site STAYS in maintenance mode: read the error, then finish or roll back (see the runbook).
# Without npm on the PATH, build public/build as the runbook says and run again with ASSETS_BUILT=1.
# `optimize:clear` and `cache:clear` are not used on purpose: unsaved survey drafts live in the cache.
set -euo pipefail

main() {
    . "$(dirname "$0")/common.sh"
    [ $# -eq 2 ] || die "usage: deploy.sh <git-ref> <backup-root>"
    umask 022 # a stricter umask here makes git write files the web server cannot read
    cd "$APP_DIR"
    [ -f .env ] || die "no .env: do the first installation by hand (runbook)"
    git diff --quiet HEAD -- || die "tracked files were changed on this installation"
    local before target
    before=$(git rev-parse HEAD)
    target=$(git rev-parse --verify "$1^{commit}") || die "unknown ref $1 (git fetch first)"
    git merge-base --is-ancestor "$before" "$target" || die "$1 is not ahead of the installed commit; to go back, follow the rollback steps"

    "$PHP_BIN" artisan down --retry=60
    trap 'echo "Deploy stopped. The site is still in maintenance mode. Commit before this run: '"$before"'" >&2' EXIT
    local backup
    backup=$(bash "$OPS_DIR/backup.sh" "$2")
    echo "Backup: $backup"

    # Noted before the code moves, so a run that stops half way still rebuilds when it is repeated.
    local stale=storage/framework/assets-stale
    if ! git diff --quiet "$before" "$target" -- resources package.json package-lock.json vite.config.js || [ ! -f public/build/manifest.json ]; then
        touch "$stale"
    fi

    git merge --ff-only --quiet "$target"
    ${COMPOSER_BIN:-composer} install --no-dev --optimize-autoloader --no-interaction

    if [ -f "$stale" ]; then
        if [ "${ASSETS_BUILT:-}" != 1 ]; then
            command -v npm >/dev/null || die "front-end files changed and npm is not available: build, then rerun with ASSETS_BUILT=1"
            npm ci --no-audit --no-fund
            npm run build
        fi
        [ -f public/build/manifest.json ] || die "public/build is missing"
        rm -f "$stale"
    fi

    "$PHP_BIN" artisan config:clear
    "$PHP_BIN" artisan route:clear
    "$PHP_BIN" artisan view:clear
    "$PHP_BIN" artisan migrate --force
    "$PHP_BIN" artisan config:cache
    "$PHP_BIN" artisan route:cache
    "$PHP_BIN" artisan view:cache
    "$PHP_BIN" artisan up
    trap - EXIT
    echo "Deployed $target (was $before). Backup: $backup"
}

main "$@"
