#!/bin/bash

# Load database credentials from .env
set -a
source "$(dirname "$0")/.env"
set +a

MATRICULES_FILE="$(dirname "$0")/matricules.txt"

total_lines=$(wc -l < "$MATRICULES_FILE" | tr -d ' ')

echo "=== Phone Prefix Update Script ==="
echo "Database: $DB_DATABASE ($DB_CONNECTION)"
echo "Matricules to process: $total_lines"
echo "=================================="
echo ""

# -------- Database abstraction --------

run_query() {
    local query="$1"
    if [ "$DB_CONNECTION" = "sqlsrv" ] || [ "$DB_CONNECTION" = "sqlserver" ]; then
        sqlcmd -S "$DB_HOST,$DB_PORT" -U "$DB_USERNAME" -P "$DB_PASSWORD" -d "$DB_DATABASE" -h -1 -W -Q "$query" 2>/dev/null | grep -v "^-" | grep -v "rows affected" | sed '/^$/d'
    else
        mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" -N -s -e "$query" 2>/dev/null
    fi
}

build_stats_query() {
    local in_clause="$1"
    if [ "$DB_CONNECTION" = "sqlsrv" ] || [ "$DB_CONNECTION" = "sqlserver" ]; then
        echo "SET NOCOUNT ON;
        SELECT
            COUNT(*),
            SUM(CASE WHEN phone IS NULL OR phone = '' THEN 1 ELSE 0 END),
            SUM(CASE WHEN phone IS NOT NULL AND phone != '' AND phone LIKE '99%' THEN 1 ELSE 0 END),
            SUM(CASE WHEN phone IS NOT NULL AND phone != '' AND phone NOT LIKE '99%' THEN 1 ELSE 0 END)
        FROM farmers
        WHERE identifier IN ($in_clause);"
    else
        echo "SELECT
            COUNT(*),
            SUM(CASE WHEN phone IS NULL OR phone = '' THEN 1 ELSE 0 END),
            SUM(CASE WHEN phone IS NOT NULL AND phone != '' AND phone LIKE '99%' THEN 1 ELSE 0 END),
            SUM(CASE WHEN phone IS NOT NULL AND phone != '' AND phone NOT LIKE '99%' THEN 1 ELSE 0 END)
        FROM farmers
        WHERE identifier IN ($in_clause);"
    fi
}

build_sample_query() {
    local in_clause="$1"
    if [ "$DB_CONNECTION" = "sqlsrv" ] || [ "$DB_CONNECTION" = "sqlserver" ]; then
        echo "SET NOCOUNT ON;
        SELECT TOP 10 identifier, phone, CONCAT('99', phone) AS new_phone
        FROM farmers
        WHERE identifier IN ($in_clause)
          AND phone IS NOT NULL AND phone != ''
          AND phone NOT LIKE '99%';"
    else
        echo "SELECT identifier, phone, CONCAT('99', phone) AS new_phone
        FROM farmers
        WHERE identifier IN ($in_clause)
          AND phone IS NOT NULL AND phone != ''
          AND phone NOT LIKE '99%'
        LIMIT 10;"
    fi
}

build_update_query() {
    local in_clause="$1"
    if [ "$DB_CONNECTION" = "sqlsrv" ] || [ "$DB_CONNECTION" = "sqlserver" ]; then
        echo "UPDATE farmers
        SET phone = CONCAT('99', phone)
        WHERE identifier IN ($in_clause)
          AND phone IS NOT NULL AND phone != ''
          AND phone NOT LIKE '99%';
        SELECT @@ROWCOUNT;"
    else
        echo "UPDATE farmers
        SET phone = CONCAT('99', phone)
        WHERE identifier IN ($in_clause)
          AND phone IS NOT NULL AND phone != ''
          AND phone NOT LIKE '99%';
        SELECT ROW_COUNT();"
    fi
}

# -------- Build batch IN clauses --------
BATCH_SIZE=5000

total_found=0
null_phone=0
already_prefixed=0
to_update=0
total_updated=0

batch_num=0
total_batches=$(( (total_lines + BATCH_SIZE - 1) / BATCH_SIZE ))

echo "Analyzing database in $total_batches batches..."
echo ""

build_in_clause() {
    local s="$1"
    local e="$2"
    awk -v s="$s" -v e="$e" '
        NR >= s && NR <= e && NF > 0 {
            gsub(/[^0-9a-zA-Z]/, "", $0)
            if (length($0) > 0) {
                if (count > 0) printf ","
                printf "\047%s\047", $0
                count++
            }
        }
    ' "$MATRICULES_FILE"
}

batch_start=1
while [ "$batch_start" -le "$total_lines" ]; do
    batch_end=$((batch_start + BATCH_SIZE - 1))
    batch_num=$((batch_num + 1))

    in_clause=$(build_in_clause "$batch_start" "$batch_end")

    if [ -z "$in_clause" ]; then
        batch_start=$((batch_end + 1))
        continue
    fi

    echo "Analyzing batch $batch_num / $total_batches ..."

    query=$(build_stats_query "$in_clause")
    read bf bn ba bu <<< $(run_query "$query")

    bf=${bf:-0}; bn=${bn:-0}; ba=${ba:-0}; bu=${bu:-0}
    bf=$(echo "$bf" | tr -d '[:space:]'); bn=$(echo "$bn" | tr -d '[:space:]')
    ba=$(echo "$ba" | tr -d '[:space:]'); bu=$(echo "$bu" | tr -d '[:space:]')
    [ "$bn" = "NULL" ] && bn=0; [ "$ba" = "NULL" ] && ba=0; [ "$bu" = "NULL" ] && bu=0

    total_found=$((total_found + bf))
    null_phone=$((null_phone + bn))
    already_prefixed=$((already_prefixed + ba))
    to_update=$((to_update + bu))

    batch_start=$((batch_end + 1))
done

not_found=$((total_lines - total_found))

echo ""
echo "========= DRY RUN REPORT ========="
echo "Matricules in file:            $total_lines"
echo "Farmers found in DB:           $total_found"
echo "Farmers NOT found in DB:       $not_found"
echo "Farmers with NULL/empty phone: $null_phone"
echo "Already have 99 prefix:        $already_prefixed"
echo "Will be updated (99 added):    $to_update"
echo "=================================="
echo ""

# Show sample from first batch
first_in=$(build_in_clause 1 "$BATCH_SIZE")
echo "--- Sample of rows to be updated (first 10) ---"
query=$(build_sample_query "$first_in")
run_query "$query" | column -t
echo ""

# -------- Ask for confirmation --------

read -p "Do you want to proceed with the update? (yes/no): " confirm
if [ "$confirm" != "yes" ]; then
    echo "Aborted. No changes were made."
    exit 0
fi

echo ""
echo "Running update..."

batch_start=1
batch_num=0
while [ "$batch_start" -le "$total_lines" ]; do
    batch_end=$((batch_start + BATCH_SIZE - 1))
    batch_num=$((batch_num + 1))

    in_clause=$(build_in_clause "$batch_start" "$batch_end")

    if [ -z "$in_clause" ]; then
        batch_start=$((batch_end + 1))
        continue
    fi

    query=$(build_update_query "$in_clause")
    result=$(run_query "$query")

    result=$(echo "$result" | tr -d '[:space:]')
    total_updated=$((total_updated + result))
    echo "Batch $batch_num / $total_batches done — $result rows updated"

    batch_start=$((batch_end + 1))
done

echo ""
echo "======== UPDATE COMPLETE ========="
echo "Total rows updated:            $total_updated"
echo "=================================="
