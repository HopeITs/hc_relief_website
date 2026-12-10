# Shared by backup.sh, restore.sh and deploy.sh. Overridable: APP_DIR, PHP_BIN, MYSQL_BIN, DUMP_BIN.
OPS_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
APP_DIR=$(cd "${APP_DIR:-$OPS_DIR/../..}" && pwd)
export APP_DIR
PHP_BIN=${PHP_BIN:-php}
MYSQL_BIN=${MYSQL_BIN:-mysql}
DUMP_BIN=${DUMP_BIN:-mysqldump}

die() { echo "ERROR: $*" >&2; exit 1; }

# Sets CNF (private client option file, removed on exit) and DB_NAME (the application's database).
db_client() {
    CNF=$(mktemp)
    trap 'rm -f "$CNF"' EXIT
    DB_NAME=$("$PHP_BIN" "$OPS_DIR/db-client.php" "$CNF") || die "cannot read the database settings of $APP_DIR"
    [ -n "$DB_NAME" ] || die "no database name in the settings of $APP_DIR"
}
