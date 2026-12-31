"""DB102 T05 - hot row test on isolated test database."""
from concurrent.futures import ThreadPoolExecutor
from threading import Barrier
from getpass import getpass
from time import perf_counter
import pymysql

password = getpass("Local MySQL root password: ")
WORKERS = 8
ROUNDS = 100
PRODUCT_ID = 1
INITIAL_STOCK = 10000
barrier = Barrier(WORKERS)

def connect():
    return pymysql.connect(unix_socket="/var/run/mysqld/mysqld.sock",
                           user="root", password=password,
                           database="shopdb_t05_test", autocommit=True,
                           connect_timeout=10)

def worker():
    ok = 0
    with connect() as conn:
        with conn.cursor() as cur:
            barrier.wait(timeout=20)
            for _ in range(ROUNDS):
                cur.execute("UPDATE shopdb_t05_test.products "
                            "SET stock_qty=stock_qty-1 "
                            "WHERE id=%s AND stock_qty>=1", (PRODUCT_ID,))
                ok += cur.rowcount
    return ok

with connect() as conn:
    with conn.cursor() as cur:
        cur.execute("SELECT stock_qty FROM shopdb_t05_test.products WHERE id=%s", (PRODUCT_ID,))
        row = cur.fetchone()
        if row is None:
            raise RuntimeError("Required product is missing from test database")
        old_stock = row[0]
        cur.execute("UPDATE shopdb_t05_test.products SET stock_qty=%s WHERE id=%s",
                    (INITIAL_STOCK, PRODUCT_ID))

try:
    start = perf_counter()
    with ThreadPoolExecutor(max_workers=WORKERS) as pool:
        futures = [pool.submit(worker) for _ in range(WORKERS)]
        committed = sum(f.result() for f in futures)
    elapsed = perf_counter() - start
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute("SELECT stock_qty FROM shopdb_t05_test.products WHERE id=%s", (PRODUCT_ID,))
            stock = cur.fetchone()[0]
    expected = INITIAL_STOCK - WORKERS * ROUNDS
    print("\n=== T05 HOT ROW TEST ===")
    print("Test database: shopdb_t05_test")
    print("Hot product ID:", PRODUCT_ID)
    print("Workers:", WORKERS)
    print("Updates per worker:", ROUNDS)
    print("Attempted updates:", WORKERS * ROUNDS)
    print("Committed updates:", committed)
    print("Initial stock:", INITIAL_STOCK)
    print("Expected final stock:", expected)
    print("Actual final stock:", stock)
    print(f"Elapsed seconds: {elapsed:.3f}")
    print("Stock verification:", "PASS" if stock == expected and committed == WORKERS * ROUNDS else "FAIL")
finally:
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute("UPDATE shopdb_t05_test.products SET stock_qty=%s WHERE id=%s",
                        (old_stock, PRODUCT_ID))
    print("Test stock restored to:", old_stock)
