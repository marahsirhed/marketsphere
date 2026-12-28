import json
import getpass
import uuid
import sys
import urllib.request
import urllib.error

BASE = "http://127.0.0.1:8000/api"
foreign_id = int(sys.argv[1])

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
        with urllib.request.urlopen(req) as res:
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
product_id = None

try:
    status, result = call(
        "GET", "/merchant/products?limit=5", token=token
    )
    assert status == 200, result
    assert result["products"]
    assert all(p["store_id"] == 2 for p in result["products"])
    print("List own products:", status, "PASS")

    status, result = call(
        "GET", f"/merchant/products/{foreign_id}", token=token
    )
    print("Read another store's product:", status)
    assert status == 404, result

    data = {
        "sku": "TEST-" + uuid.uuid4().hex[:12],
        "title": "Test Product",
        "category": "Testing",
        "price": "12.50",
        "stock_qty": 10,
        "store_id": 1
    }

    status, result = call(
        "POST", "/merchant/products", data, token
    )
    assert status == 201, result

    product_id = result["id"]
    assert result["store_id"] == 2
    print("Create product:", status, "Store:", result["store_id"])

    path = f"/merchant/products/{product_id}"

    status, result = call("GET", path, token=token)
    assert status == 200, result
    print("Read own product:", status)

    status, result = call(
        "POST", "/merchant/products", data, token
    )
    assert status == 409, result
    print("Duplicate SKU:", status)

    status, result = call("PATCH", path, {
        "title": "Updated Test Product",
        "price": "15.00"
    }, token)
    assert status == 200, result
    assert result["title"] == "Updated Test Product"
    print("Update product:", status)

    status, result = call("PATCH", path + "/stock", {
        "adjustment": 5
    }, token)
    assert status == 200, result
    assert result["stock_qty"] == 15
    print("Increase stock: 10 ->", result["stock_qty"])

    status, result = call("PATCH", path + "/stock", {
        "adjustment": -100
    }, token)
    assert status == 409, result
    print("Prevent negative stock:", status)

    status, result = call("GET", path, token=token)
    assert status == 200 and result["stock_qty"] == 15
    print("Stock after rejected update:", result["stock_qty"])

    print("MERCHANT PRODUCT TESTS: PASS")

finally:
    if product_id is not None:
        status, result = call(
            "PATCH", f"/merchant/products/{product_id}",
            {"is_active": False}, token
        )
        print("Deactivate test product:", status)

    call("POST", "/auth/logout", {}, token)
