#!/usr/bin/env bash
set -euo pipefail

BASE=/var/lib/mysql-t08

primary() {
    mysql --no-defaults \
      --socket=/var/run/mysqld/mysqld.sock "$@"
}

replica() {
    mysql --no-defaults \
      --socket="$BASE/replica.sock" "$@"
}

boot_replica() {
    /usr/sbin/mysqld --no-defaults \
      --user=mysql \
      --daemonize \
      --datadir="$BASE/replica" \
      --socket="$BASE/replica.sock" \
      --pid-file="$BASE/replica.pid" \
      --log-error="$BASE/replica.log" \
      --port=3308 \
      --bind-address=127.0.0.1 \
      --server-id=2 \
      --log-bin="$BASE/replica-bin" \
      --relay-log="$BASE/replica-relay" \
      --gtid-mode=ON \
      --enforce-gtid-consistency=ON \
      --persisted-globals-load=OFF \
      --innodb-buffer-pool-size=512M \
      --mysqlx=OFF \
      --event-scheduler=OFF \
      --skip-replica-start
}

status() {
    replica -e "SHOW REPLICA STATUS\G" |
    grep -E 'Source_Port:|Replica_IO_Running:|Replica_SQL_Running:|Seconds_Behind_Source:|Executed_Gtid_Set:|Auto_Position:|Last_IO_Error:|Last_SQL_Error:'
}

case "${1:-status}" in

setup)
    if [ -e "$BASE/replica" ]; then
        echo "Replica already exists. Setup aborted."
        exit 1
    fi

    if [ "$(primary -N -e 'SELECT @@port,@@server_id')" != $'3306\t1' ]; then
        echo "Unexpected primary server."
        exit 1
    fi

    mode=$(primary -N -e "SELECT @@gtid_mode")

    if [ "$mode" = "OFF" ]; then
        if [ "$(primary -N -e 'SELECT @@enforce_gtid_consistency')" != "WARN" ]; then
            echo "Review GTID compatibility in WARN mode first."
            exit 1
        fi
        primary -e "
        SET GLOBAL enforce_gtid_consistency=ON;
        SET GLOBAL gtid_mode=OFF_PERMISSIVE;
        SET GLOBAL gtid_mode=ON_PERMISSIVE;
        "
    elif [ "$mode" != "ON" ]; then
        echo "Unexpected GTID transition state."
        exit 1
    fi

    anonymous=$(primary -N -e "
    SHOW GLOBAL STATUS LIKE
    'Ongoing_anonymous_transaction_count';" |
    cut -f2)

    [ "$anonymous" = "0" ]

    primary -e "
    SET PERSIST enforce_gtid_consistency=ON;
    SET PERSIST gtid_mode=ON;
    FLUSH BINARY LOGS;

    CREATE TABLE shopdb_full.t08_replication_probe (
        id INT PRIMARY KEY,
        message VARCHAR(80) NOT NULL
    ) ENGINE=InnoDB;

    INSERT INTO shopdb_full.t08_replication_probe
    VALUES (1,'Initial replication test');

    FLUSH BINARY LOGS;
    "

    if [ "$(primary -N -e "
    SELECT COUNT(*) FROM information_schema.PLUGINS
    WHERE PLUGIN_NAME='clone';")" = "0" ]; then
        primary -e "INSTALL PLUGIN clone SONAME 'mysql_clone.so';"
    fi

    install -d -o mysql -g mysql -m 750 "$BASE"

    baseline=$(primary -N -e "SELECT @@GLOBAL.gtid_executed;")

    primary -e "
    CLONE LOCAL DATA DIRECTORY='$BASE/replica';
    "

    boot_replica

    [ "$(replica -N -e "
    SELECT GTID_SUBSET('$baseline',@@GLOBAL.gtid_executed);
    ")" = "1" ]

    pw="Aa9!$(openssl rand -hex 12)"

    primary -e "
    CREATE USER 't08_repl'@'127.0.0.1'
    IDENTIFIED BY '$pw';
    GRANT REPLICATION SLAVE ON *.*
    TO 't08_repl'@'127.0.0.1';
    "

    replica -e "
    CHANGE REPLICATION SOURCE TO
        SOURCE_HOST='127.0.0.1',
        SOURCE_PORT=3306,
        SOURCE_USER='t08_repl',
        SOURCE_PASSWORD='$pw',
        SOURCE_AUTO_POSITION=1,
        SOURCE_SSL=1;

    SET GLOBAL super_read_only=ON;
    START REPLICA;
    "

    sleep 3
    status
    ;;

start)
    boot_replica
    replica -e "
    SET GLOBAL super_read_only=ON;
    START REPLICA;
    "
    sleep 3
    status
    ;;

status)
    status
    ;;

test)
    echo "=== PRIMARY UPDATE ==="

    primary --table -e "
    UPDATE shopdb_full.t08_replication_probe
    SET message=CONCAT('Primary update ',NOW(6))
    WHERE id=1;

    SELECT * FROM shopdb_full.t08_replication_probe;
    "

    gtid=$(primary -N -e "SELECT @@GLOBAL.gtid_executed;")

    result=$(replica -N -e "
    SELECT WAIT_FOR_EXECUTED_GTID_SET('$gtid',10);
    ")

    echo "GTID wait result: $result"
    [ "$result" = "0" ]

    replica --table -e "
    SELECT * FROM shopdb_full.t08_replication_probe;

    SELECT GTID_SUBSET('$gtid',@@GLOBAL.gtid_executed)
    AS all_transactions_replicated;
    "

    status
    ;;

outage)
    trap 'service mysql start' EXIT

    service mysql stop

    if mysqladmin --protocol=socket \
      --socket=/var/run/mysqld/mysqld.sock \
      ping >/dev/null 2>&1; then
        echo "Primary still online."
        exit 1
    fi

    echo "Primary: OFFLINE"

    replica --table -e "
    SELECT @@port,@@server_id,@@super_read_only;
    SELECT COUNT(*) AS total_orders
    FROM shopdb_full.orders;
    SELECT * FROM shopdb_full.t08_replication_probe;
    "

    service mysql start
    trap - EXIT

    replica -e "
    STOP REPLICA IO_THREAD;
    START REPLICA IO_THREAD;
    "

    sleep 3
    status
    ;;

*)
    echo "Usage: sudo bash $0 {setup|start|status|test|outage}"
    exit 1
    ;;

esac
