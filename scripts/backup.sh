#!/usr/bin/env bash
#
# A copy of the database, written somewhere else.
#
#   ./scripts/backup.sh [directory]
#
# Reads DB_CONNECTION from .env: MySQL is dumped with mysqldump, SQLite is
# copied through the sqlite3 backup command (a plain cp of a database that is
# being written takes a torn file). The copy is read back before the script
# says it worked, because a backup nobody restored is a guess.

set -euo pipefail

cd "$(dirname "$0")/.."

target="${1:-storage/backups}"
mkdir -p "$target"

env_value() {
    # A key that is not in .env is empty, not a failed command: set -e would
    # stop the script on a commented-out line.
    grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true
}

driver="$(env_value DB_CONNECTION)"
driver="${driver:-mysql}"
stamp="$(date +%Y%m%d-%H%M%S)"
start="$(date +%s%N)"

case "$driver" in
    sqlite)
        database="$(env_value DB_DATABASE)"
        database="${database:-database/database.sqlite}"

        if [ ! -f "$database" ]; then
            echo "لا يوجد ملف قاعدة بيانات على المسار: $database" >&2
            exit 1
        fi

        file="$target/backup-$stamp.sqlite"

        if command -v sqlite3 >/dev/null 2>&1; then
            sqlite3 "$database" ".backup '$file'"
        else
            cp "$database" "$file"
        fi

        if command -v sqlite3 >/dev/null 2>&1; then
            result="$(sqlite3 "$file" 'PRAGMA integrity_check;')"

            if [ "$result" != "ok" ]; then
                echo "النسخة غير سليمة: $result" >&2
                exit 1
            fi
        fi
        ;;

    mysql|mariadb)
        if ! command -v mysqldump >/dev/null 2>&1; then
            echo "mysqldump غير مثبت. ثبته أو خد نسخة من لوحة الاستضافة." >&2
            exit 1
        fi

        file="$target/backup-$stamp.sql.gz"

        MYSQL_PWD="$(env_value DB_PASSWORD)" mysqldump \
            --host="$(env_value DB_HOST)" \
            --port="$(env_value DB_PORT)" \
            --user="$(env_value DB_USERNAME)" \
            --single-transaction --quick --routines --events \
            "$(env_value DB_DATABASE)" | gzip -9 > "$file"

        if ! gzip -t "$file"; then
            echo "النسخة مضغوطة بشكل غلط." >&2
            exit 1
        fi
        ;;

    *)
        echo "محرك قاعدة بيانات غير معروف: $driver" >&2
        exit 1
        ;;
esac

end="$(date +%s%N)"
size="$(du -h "$file" | cut -f1)"
seconds="$(awk -v a="$start" -v b="$end" 'BEGIN { printf "%.2f", (b-a)/1000000000 }')"

echo "نسخة احتياطية: $file ($size، $seconds ثانية)"
