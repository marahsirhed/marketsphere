#!/usr/bin/env bash
set -euo pipefail

BASE="$HOME/.local/share/marketsphere-shards"

for shard in 0 1; do
    dir="$BASE/shard$shard"
    config="$dir/client.cnf"

    case "${1:-status}" in
        start)
            if ! mysql --defaults-file="$config" \
                -N -e "SELECT 1" >/dev/null 2>&1; then

                mysqld --no-defaults \
                    --daemonize \
                    --datadir="$dir/data" \
                    --socket="$dir/mysql.sock" \
                    --pid-file="$dir/mysql.pid" \
                    --log-error="$dir/mysql.log" \
                    --server-id="$((101 + shard))" \
                    --skip-networking \
                    --mysqlx=OFF \
                    --innodb-buffer-pool-size=128M
            fi
            ;;

        stop)
            mysqladmin --defaults-file="$config" shutdown
            echo "Shard $shard stopped"
            continue
            ;;

        status)
            ;;

        *)
            echo "Usage: manage.sh [start|stop|status]"
            exit 1
            ;;
    esac

    echo "=== SHARD $shard ==="

    mysql --defaults-file="$config" \
        marketsphere_shard -N -e "
        SELECT @@server_id, @@server_uuid;
        SELECT 'Tenants', COUNT(*) FROM tenants;
        SELECT 'Stores', COUNT(*) FROM stores;
        SELECT 'Orders', COUNT(*) FROM orders;
    "
done
