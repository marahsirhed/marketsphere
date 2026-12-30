import getpass
from collections import defaultdict
from decimal import Decimal
import pymysql
from router import connect_shard, shard_for

source = pymysql.connect(
    unix_socket="/var/run/mysqld/mysqld.sock",
    user="root",
    password=getpass.getpass("MySQL root password: "),
    database="shopdb_full"
)


def fetch(conn, sql, args=None):
    with conn.cursor() as cur:
        cur.execute(sql, args)
        return cur.fetchall()


def insert(conn, sql, rows):
    if rows:
        with conn.cursor() as cur:
            cur.executemany(sql, rows)


with source, connect_shard(0) as a, connect_shard(1) as b:
    shards = {0: a, 1: b}

    for conn in shards.values():
        for table in ("tenants", "stores", "orders"):
            assert fetch(conn, f"SELECT COUNT(*) FROM {table}")[0][0] == 0

    with source.cursor() as cur:
        cur.execute(
            "START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY"
        )

    tenants = fetch(source, "SELECT id, name FROM tenants")
    stores = fetch(source,
        "SELECT id, tenant_id, name, currency FROM stores")

    orders = []

    for store_id, tenant_id, _, _ in stores:
        orders.extend(fetch(source, """
            SELECT id, tenant_id, store_id, status,
                   currency, total, created_at
            FROM orders
            WHERE store_id=%s AND tenant_id=%s
            ORDER BY created_at DESC
            LIMIT 100
        """, (store_id, tenant_id)))

    source.rollback()

    print("=== SOURCE SAMPLE ===")
    print("Tenants:", len(tenants))
    print("Stores:", len(stores))
    print("Orders:", len(orders))

    for shard, conn in shards.items():
        insert(conn, "INSERT INTO tenants VALUES (%s,%s)",
            [t for t in tenants if shard_for(t[0]) == shard])

        insert(conn, "INSERT INTO stores VALUES (%s,%s,%s,%s)",
            [s for s in stores if shard_for(s[1]) == shard])

        insert(conn,
            "INSERT INTO orders VALUES (%s,%s,%s,%s,%s,%s,%s)",
            [o for o in orders if shard_for(o[1]) == shard])

        conn.commit()

    combined = set()
    totals = defaultdict(lambda: Decimal("0"))

    for shard, conn in shards.items():
        print(f"\n=== SHARD {shard} ===")

        for table in ("tenants", "stores", "orders"):
            count = fetch(conn, f"SELECT COUNT(*) FROM {table}")[0][0]
            print(f"{table}: {count}")

        actual = set(fetch(conn, "SELECT * FROM orders"))
        expected = {o for o in orders if shard_for(o[1]) == shard}

        assert actual == expected
        assert not combined.intersection(actual)
        combined.update(actual)

        for currency, total in fetch(conn, """
            SELECT currency, SUM(total)
            FROM orders GROUP BY currency
        """):
            totals[currency] += total

        print("Correct shard placement: PASS")
        print("Exact order data match: PASS")

    assert combined == set(orders)

    expected_totals = defaultdict(lambda: Decimal("0"))

    for order in orders:
        expected_totals[order[4]] += order[5]

    assert dict(totals) == dict(expected_totals)

    print("\n=== CROSS-SHARD TOTALS ===")

    for currency, total in sorted(totals.items()):
        print(currency, total)

    print("No duplicated or missing orders: PASS")
    print("Cross-shard totals match source sample: PASS")

    print("\nSHARDING DATA TEST: PASS")
