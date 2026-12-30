#!/usr/bin/env bash
set -euo pipefail
umask 077

BASE="$HOME/.local/share/marketsphere-shards"
SCHEMA="$(dirname "$(realpath "$0")")/schema.sql"

if [ -e "$BASE" ]; then
    echo "STOP: Shard directory already exists."
    exit 1
fi

mkdir -p "$BASE"

for shard in 0 1; do
    port=$((3307 + shard * 2))
    dir="$BASE/shard$shard"

    mkdir -p "$dir/data"

    password=$(python3 -c \
        'import secrets; print(secrets.token_hex(24))')

    mysqld --no-defaults \
        --initialize-insecure \
        --datadir="$dir/data" \
        --log-error="$dir/init.log"

    mysqld --no-defaults \
        --daemonize \
        --datadir="$dir/data" \
        --socket="$dir/mysql.sock" \
        --pid-file="$dir/mysql.pid" \
        --log-error="$dir/mysql.log" \
        --port="$port" \
        --server-id="$((101 + shard))" \
        --skip-networking \
        --mysqlx=OFF \
        --innodb-buffer-pool-size=128M

    {
        echo "CREATE DATABASE marketsphere_shard;"
        echo "USE marketsphere_shard;"
        cat "$SCHEMA"
        echo "ALTER TABLE tenants ADD CONSTRAINT chk_shard CHECK (MOD(id, 2) = $shard);"
        echo "ALTER USER 'root'@'localhost' IDENTIFIED BY '$password';"
    } | mysql --no-defaults \
        --socket="$dir/mysql.sock" -u root

    cat > "$dir/client.cnf" <<EOF
[client]
user=root
password=$password
socket=$dir/mysql.sock
EOF

    mysql --defaults-file="$dir/client.cnf" \
        -N -e "SELECT @@server_id, @@port, @@server_uuid;"

    echo "SHARD $shard SETUP: PASS"
done

echo "SHARD SETUP: PASS"
