"""DB102 - T05: concurrent worker comparison on isolated test data only."""
from concurrent.futures import ThreadPoolExecutor
from collections import Counter
from getpass import getpass
from threading import Barrier, Event
from time import perf_counter, sleep

import pymysql

DB = "shopdb_t05_test"
WORKERS = 8
ROUNDS = 50
IDS = (1, 2, 3)
INITIAL_STOCK = 1000
DELAY = 0.002
UPDATE = (
    "UPDATE shopdb_t05_test.products SET stock_qty=stock_qty-1 "
    "WHERE id=%s AND stock_qty>=1"
)
password = ""


def connect():
    return pymysql.connect(
        unix_socket="/var/run/mysqld/mysqld.sock",
        user="root", password=password, database=DB,
        autocommit=True, connect_timeout=10,
    )


def stock():
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT id,stock_qty FROM shopdb_t05_test.products "
                "WHERE id IN (1,2,3) ORDER BY id"
            )
            return tuple(cur.fetchall())


def reset():
    if tuple(row[0] for row in stock()) != IDS:
        raise RuntimeError("Expected three product IDs in the test database.")
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute(
                "UPDATE shopdb_t05_test.products SET stock_qty=%s "
                "WHERE id IN (1,2,3)", (INITIAL_STOCK,)
            )


def worker(number, fixed_order, barrier):
    order = IDS if fixed_order or number % 2 == 0 else IDS[::-1]
    counts = Counter()
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute("SET SESSION innodb_lock_wait_timeout=5")
            barrier.wait(timeout=20)
            for _ in range(ROUNDS):
                counts["attempts"] += 1
                try:
                    conn.begin()
                    for index, pid in enumerate(order):
                        cur.execute(UPDATE, (pid,))
                        if cur.rowcount != 1:
                            raise RuntimeError("Missing product or insufficient stock")
                        if index < len(order) - 1:
                            sleep(DELAY)
                    conn.commit()
                    counts["commits"] += 1
                except pymysql.MySQLError as exc:
                    conn.rollback()
                    code = exc.args[0]
                    if code == 1213:
                        counts["deadlocks"] += 1
                    elif code == 1205:
                        counts["timeouts"] += 1
                    else:
                        raise
                except Exception:
                    conn.rollback()
                    raise
    return counts


def benchmark(fixed_order):
    reset()
    barrier = Barrier(WORKERS)
    started = perf_counter()
    with ThreadPoolExecutor(max_workers=WORKERS) as pool:
        futures = [pool.submit(worker, n, fixed_order, barrier)
                   for n in range(WORKERS)]
        counts = Counter()
        for future in futures:
            counts.update(future.result())
    elapsed = perf_counter() - started
    final = stock()
    expected = INITIAL_STOCK - counts["commits"]
    balanced = all(qty == expected for _, qty in final)
    if counts["attempts"] != sum(counts[k] for k in
                                ("commits", "deadlocks", "timeouts")):
        raise RuntimeError("Attempt count mismatch")
    return counts, elapsed, final, balanced


def call_retry(ready):
    with connect() as conn:
        with conn.cursor() as cur:
            cur.execute("SET SESSION innodb_lock_wait_timeout=1")
            ready.set()
            cur.execute("CALL shopdb_t05_test.safe_update_stock_v2(2,1,1,1)")
            rows = cur.fetchall()
            while cur.nextset():
                cur.fetchall()
            return rows


def retry_test():
    # Hold product 1 long enough for a timeout, then release it.
    # The existing procedure should retry and commit both updates.
    before = dict(stock())
    ready = Event()
    with connect() as holder:
        with holder.cursor() as cur:
            holder.begin()
            try:
                cur.execute("SELECT id FROM shopdb_t05_test.products "
                            "WHERE id=1 FOR UPDATE")
                with ThreadPoolExecutor(max_workers=1) as pool:
                    future = pool.submit(call_retry, ready)
                    try:
                        if not ready.wait(10):
                            raise RuntimeError("Retry worker did not start")
                        sleep(1.5)
                    finally:
                        holder.rollback()
                    result = future.result()
            finally:
                holder.rollback()
    after = dict(stock())
    verified = (
        len(result) == 1 and len(result[0]) == 2
        and result[0][0] == "SUCCESS" and result[0][1] >= 1
        and after[1] == before[1] - 1
        and after[2] == before[2] - 1
        and after[3] == before[3]
    )
    print("\n=== RETRY UNDER LOCK CONTENTION ===")
    print("Procedure result (status, retries):", result)
    print("Stock before:", before)
    print("Stock after: ", after)
    print("Retry verification:", "PASS" if verified else "NOT VERIFIED")


def main():
    global password
    password = getpass("Local MySQL root password: ")
    print("Database:", DB)
    print("Workers:", WORKERS, "| Transactions per worker:", ROUNDS)
    print("Running BEFORE (mixed lock order)...", flush=True)
    before = benchmark(False)
    print("Running AFTER (fixed lock order)...", flush=True)
    after = benchmark(True)
    print("\n=== T05 CONCURRENCY BENCHMARK ===")
    print(f"{'Metric':<26}{'Before':>14}{'After':>14}")
    for key, label in (("attempts", "Attempts"), ("commits", "Committed"),
                       ("deadlocks", "Deadlocks (1213)"),
                       ("timeouts", "Lock timeouts (1205)")):
        print(f"{label:<26}{before[0][key]:>14}{after[0][key]:>14}")
    print(f"{'Elapsed seconds':<26}{before[1]:>14.3f}{after[1]:>14.3f}")
    print(f"{'Stock check':<26}{('PASS' if before[3] else 'FAIL'):>14}"
          f"{('PASS' if after[3] else 'FAIL'):>14}")
    print("Before final stock (id, qty):", before[2])
    print("After final stock (id, qty): ", after[2])
    print("Benchmark: no automatic retries in either mode.")
    retry_test()


if __name__ == "__main__":
    main()
