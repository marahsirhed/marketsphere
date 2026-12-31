import json
import urllib.request
import urllib.error
import secrets
import subprocess

BASE = "http://127.0.0.1:8000/api"
STORE = "rodriguez-figueroa-and-sanchez-market-1"

def sql(query):
    return subprocess.check_output([
        "sudo", "mysql", "-N", "-B", "shopdb", "-e", query
    ], text=True).strip()

def check(name, condition):
    print(name + ": " + ("PASS" if condition else "FAIL"))
    assert condition, name

def api(method, path, body=None, token=None, key=None):
    headers = {
        "Accept": "application/json",
        "Content-Type": "application/json"
    }

    if token:
        headers["Authorization"] = "Bearer " + token
    if key:
        headers["Idempotency-Key"] = key

    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(
        BASE + path, data=data, headers=headers, method=method
    )

    try:
        with urllib.request.urlopen(req) as r:
            return r.status, json.load(r)
    except urllib.error.HTTPError as e:
        return e.code, json.load(e)

def product(label, price, stock):
    sku = "WAAD-TEST-" + secrets.token_hex(6)

    sql(f"""
    INSERT INTO products
    (tenant_id, store_id, sku, title, category,
     price, stock_qty, is_active, created_at)
    SELECT tenant_id, id, '{sku}', '{label}', 'Test',
           {price}, {stock}, 1, NOW()
    FROM stores WHERE id=1;
    """)

    pid = int(sql(
        f"SELECT id FROM products WHERE store_id=1 AND sku='{sku}'"
    ))

    status, result = api("GET", f"/stores/{STORE}/products/{pid}")
    assert status == 200 and result["sku"] == sku
    return pid

def account():
    email = "waad-order-" + secrets.token_hex(6) + "@example.com"
    password = "Waad!" + secrets.token_hex(10)

    status, result = api("POST", "/auth/register", {
        "store_slug": STORE,
        "first_name": "Waad",
        "last_name": "CheckoutTest",
        "email": email,
        "password": password,
        "country_code": "PS"
    })

    assert status == 201
    customer = int(result["customer_id"])

    status, result = api("POST", "/auth/login", {
        "store_slug": STORE,
        "email": email,
        "password": password,
        "role": "shopper"
    })

    assert status == 200
    return result["token"], customer

def stock(id):
    return int(sql(
        f"SELECT stock_qty FROM products WHERE id={id}"
    ))

def add(token, id, quantity):
    status, result = api("POST", "/cart/items", {
        "product_id": id,
        "quantity": quantity
    }, token)
    assert status == 200

def orders(customer):
    return int(sql(
        f"SELECT COUNT(*) FROM orders WHERE customer_id={customer}"
    ))


def main():
    print("=== SUCCESSFUL CHECKOUT ===")

    p = product("Waad Checkout Test", "12.50", 100)
    token, customer = account()
    add(token, p, 3)

    key = secrets.token_hex(16)

    status, result = api(
        "POST", "/checkout", {}, token, key
    )

    print(json.dumps(result, indent=2))

    check("Order created", status == 201)
    check("Correct total", result["order"]["total"] == "37.50")

    order_id = int(result["order"]["id"])

    check("Stock reduced from 100 to 97", stock(p) == 97)

    check("Order item inserted", sql(f"""
        SELECT COUNT(*) FROM order_items
        WHERE order_id={order_id}
          AND product_id={p}
          AND quantity=3
          AND unit_price=12.50
          AND line_total=37.50
    """) == "1")

    status, result = api("GET", "/cart/items", token=token)
    check("Cart cleared", status == 200 and not result["items"])

    print("\n=== DUPLICATE CHECKOUT ===")

    status, result = api(
        "POST", "/checkout", {}, token, key
    )

    check("Same order returned",
          status == 200 and result["replayed"]
          and int(result["order"]["id"]) == order_id)

    check("Only one order created", orders(customer) == 1)
    check("Stock not deducted twice", stock(p) == 97)

    print("\n=== ROLLBACK TEST ===")

    p1 = product("Waad Rollback A", "10.00", 10)
    p2 = product("Waad Rollback B", "15.00", 10)

    token2, customer2 = account()

    add(token2, p1, 2)
    add(token2, p2, 2)

    sql(f"UPDATE products SET stock_qty=1 WHERE id={p2}")

    status, result = api(
        "POST", "/checkout", {}, token2, secrets.token_hex(16)
    )

    print("Checkout returned HTTP", status)

    check("Insufficient stock rejected", status == 409)
    check("First product rollback successful", stock(p1) == 10)
    check("Second product unchanged", stock(p2) == 1)
    check("No incomplete order created", orders(customer2) == 0)

    status, result = api("GET", "/cart/items", token=token2)

    check("Cart preserved after failure",
          status == 200 and len(result["items"]) == 2)

    print("\nALL CHECKOUT TESTS PASSED")

if __name__ == "__main__":
    main()
