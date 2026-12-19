#!/usr/bin/env bash
# Apply one numbered SQL migration to the RUNNING Docker database.
# No container reset and no data loss.
#
# Usage:
#   tools/apply_migration.sh db/init/06_mentor_features.sql
#   tools/apply_migration.sh 06
#
set -euo pipefail

cd "$(dirname "$0")/.."

if [ "$#" -lt 1 ] || [ -z "$1" ]; then
    echo "Usage: tools/apply_migration.sh <file.sql | number>" >&2
    exit 1
fi

input="$1"
file="$input"

if [ ! -f "$file" ]; then
    matches=(db/init/"${input}"_*.sql)
    if [ "${#matches[@]}" -eq 1 ] && [ -f "${matches[0]}" ]; then
        file="${matches[0]}"
    else
        echo "SQL file not found: $input" >&2
        exit 1
    fi
fi

case "$file" in
    *.sql) ;;
    *) echo "Not a .sql file: $file" >&2; exit 1 ;;
esac

echo "Applying $file to estatehub (running database)..."
docker compose exec -T db mysql -uroot -prootpass estatehub < "$file"
echo "Applied $file"
