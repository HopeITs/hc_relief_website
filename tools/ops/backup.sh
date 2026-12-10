#!/usr/bin/env bash
# Backs up the database and storage/app of one installation. Usage: bash tools/ops/backup.sh <backup-root>
# Put the site in maintenance mode first (php artisan down) when the copy must match exactly. .env is NOT included.
set -euo pipefail
. "$(dirname "$0")/common.sh"

[ $# -eq 1 ] || die "usage: backup.sh <backup-root>"
umask 077
mkdir -p "$1"
ROOT=$(cd "$1" && pwd)
case "$ROOT/" in "$APP_DIR"/*) die "the backup root must be outside the application folder" ;; esac

db_client
OUT="$ROOT/$(date +%Y%m%d-%H%M%S)"
mkdir "$OUT"

# MySQL's dump client needs one option that MariaDB's does not know.
extra=()
"$DUMP_BIN" --version | grep -qi mariadb || extra=(--set-gtid-purged=OFF)
"$DUMP_BIN" --defaults-extra-file="$CNF" --single-transaction --triggers --hex-blob --no-tablespaces \
    ${extra[@]+"${extra[@]}"} "$DB_NAME" | gzip >"$OUT/database.sql.gz"

tar -czf "$OUT/files.tar.gz" -C "$APP_DIR/storage/app" --exclude=./private/livewire-tmp .
"$PHP_BIN" "$OPS_DIR/fingerprint.php" >"$OUT/fingerprint.txt"
printf 'created %s\ndatabase %s\ncommit %s\n' "$(date -u +%FT%TZ)" "$DB_NAME" \
    "$(git -C "$APP_DIR" rev-parse HEAD 2>/dev/null || echo unknown)" >"$OUT/info.txt"
(cd "$OUT" && sha256sum database.sql.gz files.tar.gz fingerprint.txt info.txt >SHA256SUMS)

echo "$OUT"
