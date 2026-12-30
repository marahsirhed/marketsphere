#!/bin/bash
set -euo pipefail
umask 077

dir="$HOME/db102-capstone-kit/t07_backups"
mkdir -p "$dir"

exec 9>"$dir/backup.lock"
flock -n 9 || exit 1

name="shopdb_full_$(date +%Y%m%d_%H%M%S)"
options=()

if [[ "${1:-}" == "--check" ]]; then
    name="schema_check_$(date +%Y%m%d_%H%M%S)"
    options+=(--no-data)
fi

file="$dir/$name.sql.gz"
start=$(date +%s)

mysqldump --login-path=t07_backup \
    --single-transaction --quick \
    --source-data=2 --set-gtid-purged=OFF \
    --no-tablespaces "${options[@]}" \
    shopdb_full | gzip -1 > "$file.partial"

gzip -t "$file.partial"
mv "$file.partial" "$file"

echo "$(date) BACKUP PASS: $file"
echo "Duration: $(($(date +%s)-start)) seconds"
ls -lh "$file"
sha256sum "$file"
