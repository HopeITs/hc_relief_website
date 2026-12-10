#!/usr/bin/env bash
# Restores a backup into an EMPTY database and an EMPTY folder, then compares both with the backup's fingerprint.
# Usage: bash tools/ops/restore.sh <backup-dir> <empty-database> <empty-storage-app-dir>
# It never overwrites: switching the site to the restored copy is a separate, manual step (see the runbook).
set -euo pipefail
. "$(dirname "$0")/common.sh"

[ $# -eq 3 ] || die "usage: restore.sh <backup-dir> <empty-database> <empty-storage-app-dir>"
BACKUP=$(cd "$1" && pwd)
TARGET_DB=$2
[[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]] || die "invalid database name"
umask 077
(cd "$BACKUP" && sha256sum --quiet -c SHA256SUMS) || die "backup files do not match SHA256SUMS"

db_client
sql() { "$MYSQL_BIN" --defaults-extra-file="$CNF" -N -B "$@" | tr -d '\r'; }
tables=$(sql -e "select count(*) from information_schema.tables where table_schema='$TARGET_DB'")
[ "$tables" = 0 ] || die "database $TARGET_DB is not empty ($tables tables)"
mkdir -p "$3"
FILES=$(cd "$3" && pwd)
[ -z "$(ls -A "$FILES")" ] || die "folder $FILES is not empty"

gunzip -c "$BACKUP/database.sql.gz" | "$MYSQL_BIN" --defaults-extra-file="$CNF" "$TARGET_DB"
# Old sessions must not sign anyone in on the restored copy.
sql "$TARGET_DB" -e "delete from sessions"
tar -xzf "$BACKUP/files.tar.gz" -C "$FILES"

"$PHP_BIN" "$OPS_DIR/fingerprint.php" "$TARGET_DB" "$FILES" >"$FILES.fingerprint.txt"
diff <(tr -d '\r' <"$BACKUP/fingerprint.txt") <(tr -d '\r' <"$FILES.fingerprint.txt") ||
    die "restored copy differs from the backup fingerprint (above)"
echo "OK: $TARGET_DB and $FILES match the backup ($(grep -c '^table ' "$FILES.fingerprint.txt") tables, $(grep -c '^file ' "$FILES.fingerprint.txt" || true) files)"
