#!/usr/bin/env bash
#
# Restores a backup into a scratch place and checks it against the source.
#
#   ./scripts/restore-drill.sh storage/backups/backup-20261225-010203.sqlite
#
# A backup that was never restored is a guess. This runs the restore somewhere
# harmless, counts the tables and the rows of the manifest, and compares them
# with the database the backup came from. The live database is only read.

set -euo pipefail

cd "$(dirname "$0")/.."

backup="${1:-}"

if [ -z "$backup" ] || [ ! -f "$backup" ]; then
    echo "الاستخدام: ./scripts/restore-drill.sh <ملف النسخة>" >&2
    exit 1
fi

env_value() {
    # A key that is not in .env is empty, not a failed command: set -e would
    # stop the script on a commented-out line.
    grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true
}

scratch="storage/framework/testing/restore-drill.sqlite"
mkdir -p "$(dirname "$scratch")"
rm -f "$scratch"

start="$(date +%s%N)"

case "$backup" in
    *.sqlite)
        if ! command -v sqlite3 >/dev/null 2>&1; then
            echo "sqlite3 غير مثبت، مش قادر أفتح النسخة." >&2
            exit 1
        fi

        cp "$backup" "$scratch"

        if [ "$(sqlite3 "$scratch" 'PRAGMA integrity_check;')" != "ok" ]; then
            echo "DRILL FAILED: النسخة مش سليمة" >&2
            exit 1
        fi

        live="$(env_value DB_DATABASE)"
        live="${live:-database/database.sqlite}"
        reader="$scratch"
        original="$live"
        ;;

    *.sql.gz)
        if ! command -v mysql >/dev/null 2>&1; then
            echo "mysql غير مثبت، مش قادر أعمل الاستعادة." >&2
            exit 1
        fi

        export MYSQL_PWD="$(env_value DB_PASSWORD)"
        # The client's own defaults, because a key left out of .env is normal.
        host="$(env_value DB_HOST)"
        port="$(env_value DB_PORT)"
        user="$(env_value DB_USERNAME)"
        host="${host:-127.0.0.1}"
        port="${port:-3306}"
        user="${user:-root}"
        scratch_db="topup_drill"

        if ! mysql -h "$host" -P "${port:-3306}" -u "$user" \
            -e "DROP DATABASE IF EXISTS \`$scratch_db\`; CREATE DATABASE \`$scratch_db\`;" 2>/dev/null; then
            echo "الدرل محتاج قاعدة مؤقتة اسمها $scratch_db والصلاحية عليها." >&2
            echo "على سيرفر الإنتاج: CREATE DATABASE $scratch_db; GRANT ALL ON $scratch_db.* TO '$user';" >&2
            echo "أو نادى السكربت بمستخدم عنده صلاحية إنشاء قواعد." >&2
            exit 1
        fi

        if ! gzip -t "$backup" 2>/dev/null; then
            echo "DRILL FAILED: الملف المضغوط تالف، مش نسخة تنفع للاستعادة" >&2
            exit 1
        fi

        if ! gzip -dc "$backup" | mysql -h "$host" -P "${port:-3306}" -u "$user" "$scratch_db"; then
            echo "DRILL FAILED: الاستعادة نفسها فشلت (الملف ناقص أو المستخدم مالوش صلاحية)" >&2
            exit 1
        fi

        reader="$scratch_db"
        original="$(env_value DB_DATABASE)"
        original="${original:-topup}"
        echo "تمت الاستعادة في قاعدة: $scratch_db"
        ;;

    *)
        echo "صيغة غير معروفة: $backup" >&2
        exit 1
        ;;
esac

tables() {
    if [ "${2:-}" = "mysql" ]; then
        mysql -h "${host}" -P "${port:-3306}" -u "${user}" -N -B \
            -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$1' ORDER BY table_name;"
    else
        sqlite3 "$1" "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name;"
    fi
}

driver="$(env_value DB_CONNECTION)"
driver="${driver:-mysql}"
engine="sqlite"
[ "$driver" = "mysql" ] || [ "$driver" = "mariadb" ] && engine="mysql"

restored="$(tables "$reader" "$engine" | tr '\n' ' ')"
source_tables="$(tables "$original" "$engine" | tr '\n' ' ')"

end="$(date +%s%N)"
seconds="$(awk -v a="$start" -v b="$end" 'BEGIN { printf "%.2f", (b-a)/1000000000 }')"

if [ "$restored" != "$source_tables" ]; then
    echo "DRILL FAILED: الجداول مختلفة" >&2
    echo "المصدر: $source_tables" >&2
    echo "المستعاد: $restored" >&2
    exit 1
fi

count="$(echo "$restored" | wc -w)"

# Same tables is not the same data: a dump can restore the schema and lose the
# rows. These are the tables an order lives in, so their counts have to match.
if [ "$engine" = "mysql" ]; then
    row_counts() {
        local db="$1"
        local total=0
        for table in products product_codes orders users wallets wallet_transactions; do
            local rows
            rows="$(mysql -h "$host" -P "$port" -u "$user" -N -B \
                -e "SELECT COUNT(*) FROM \`$db\`.\`$table\`;" 2>/dev/null || echo "?")"
            total=$((total + ${rows:-0}))
        done
        echo "$total"
    }

    live_rows="$(row_counts "$original")"
    restored_rows="$(row_counts "$reader")"

    if [ "$live_rows" != "$restored_rows" ]; then
        echo "DRILL FAILED: نفس الجداول وعدد صفوف مختلف" >&2
        echo "المصدر: $live_rows صف، المستعاد: $restored_rows صف (products, product_codes, orders, users, wallets, wallet_transactions)" >&2
        exit 1
    fi

    echo "DRILL PASSED: $count جدول مطابق، $restored_rows صف في الجداول الأساسية، $seconds ثانية"
else
    echo "DRILL PASSED: $count جدول مطابق، $seconds ثانية"
fi
