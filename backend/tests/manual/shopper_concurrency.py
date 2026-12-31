from shopper_checkout import *
from concurrent.futures import ThreadPoolExecutor
from threading import Barrier
import time

print("=== CONCURRENT CHECKOUT ===")

pid = product("Waad Concurrent Test", "10.00", 100)

accounts = [account() for _ in range(4)]

for token, customer in accounts:
    add(token, pid, 30)

barrier = Barrier(4)

def checkout(pair):
    token, customer = pair
    barrier.wait()

    start = time.perf_counter()

    status, result = api(
        "POST", "/checkout", {},
        token, secrets.token_hex(16)
    )

    elapsed = time.perf_counter() - start

    return status, customer, elapsed

holder = subprocess.Popen([
    "sudo", "mysql", "-N", "-B", "--unbuffered",
    "shopdb", "-e",
    f"""START TRANSACTION;
    SELECT id FROM products WHERE id={pid} FOR UPDATE;
    DO SLEEP(3);
    ROLLBACK;"""
], stdout=subprocess.PIPE, text=True)

assert holder.stdout.readline().strip() == str(pid)

peak_waits = 0

try:
    with ThreadPoolExecutor(max_workers=4) as pool:
        jobs = [pool.submit(checkout, pair) for pair in accounts]

        for _ in range(5):
            time.sleep(0.25)

            waits = int(sql("""
                SELECT COUNT(DISTINCT w.REQUESTING_ENGINE_TRANSACTION_ID)
                FROM performance_schema.data_lock_waits w
                JOIN performance_schema.data_locks l
                  ON l.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID
                WHERE l.OBJECT_SCHEMA='shopdb'
                  AND l.OBJECT_NAME='products'
            """))

            peak_waits = max(peak_waits, waits)

        results = [job.result() for job in jobs]
finally:
    holder.wait()

accepted = sum(status == 201 for status, _, _ in results)
rejected = sum(status == 409 for status, _, _ in results)

for status, customer, elapsed in results:
    print(f"Customer {customer}: HTTP {status}")

print("Initial stock: 100")
print("Concurrent requests: 4")
print("Units per request: 30")
print("Peak concurrent lock waiters:", peak_waits)
print("Accepted:", accepted)
print("Rejected:", rejected)
print("Remaining stock:", stock(pid))

check("Concurrent lock waits observed", peak_waits >= 2)
check("Correct accepted count", accepted == 3)
check("Correct rejected count", rejected == 1)
check("No overselling", stock(pid) == 10)

check("Correct order count",
      sum(orders(customer) for _, customer in accounts) == 3)

print("\nCONCURRENT CHECKOUT TEST PASSED")
