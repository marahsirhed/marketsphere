import json
import getpass
import time
import math
from decimal import Decimal
import urllib.request
import urllib.error

BASE = "http://127.0.0.1:8000/api"

def call(method, path, data=None, token=None):
    headers = {"Accept": "application/json"}

    if token:
        headers["Authorization"] = "Bearer " + token

    body = None

    if data is not None:
        headers["Content-Type"] = "application/json"
        body = json.dumps(data).encode()

    req = urllib.request.Request(
        BASE + path, data=body,
        headers=headers, method=method
    )

    try:
        with urllib.request.urlopen(req, timeout=30) as res:
            return res.status, json.load(res)
    except urllib.error.HTTPError as e:
        return e.code, json.load(e)

password = getpass.getpass("Merchant password: ")

status, result = call("POST", "/auth/login", {
    "store_slug": "doyle-ltd-shop-2",
    "email": "merchant.test@example.com",
    "password": password,
    "role": "merchant"
})

if status != 200:
    raise SystemExit(f"Login failed: {status}")

token = result["token"]

try:
    path = "/merchant/dashboard"

    status, result = call("GET", path, token=token)
    assert status == 200, result
    assert result["store_id"] == 2

    summary = result["summary"]

    print("=== MERCHANT DASHBOARD ===")
    print("HTTP status:", status)
    print("Store ID:", result["store_id"])
    print("Currency:", result["currency"])
    print("Period:", result["from"], "to", result["to"])
    print("Total orders:", summary["total_orders"])
    print("Sales orders:", summary["sales_orders"])
    print("Total sales:", summary["sales_total"])
    print("Average order value:", summary["average_order_value"])
    print("Daily records:", len(result["daily_sales"]))
    print("Top products:", len(result["top_products"]))

    daily_total = sum(
        Decimal(str(row["sales_total"]))
        for row in result["daily_sales"]
    )

    assert daily_total == Decimal(str(summary["sales_total"]))

    print("Daily and total sales match: PASS")

    status, other = call(
        "GET", path + "?store_id=1", token=token
    )
    assert status == 200 and other["store_id"] == 2
    print("Store isolation: PASS")

    status, _ = call(
        "GET", path + "?from=2026-09-12&to=2026-09-01",
        token=token
    )
    assert status == 422
    print("Invalid date range: PASS")

    times = []

    for _ in range(20):
        start = time.perf_counter()
        status, _ = call("GET", path, token=token)
        elapsed = (time.perf_counter() - start) * 1000
        assert status == 200
        times.append(elapsed)

    p95 = sorted(times)[math.ceil(len(times) * 0.95) - 1]

    print("\n=== LAB PERFORMANCE ===")
    print("Requests:", len(times))
    print(f"Average: {sum(times)/len(times):.2f} ms")
    print(f"P95: {p95:.2f} ms")
    print(f"Maximum: {max(times):.2f} ms")
    print("DASHBOARD TESTS: PASS")

finally:
    call("POST", "/auth/logout", {}, token)
