from shopper_checkout import *

print("=== ORDER HISTORY TEST ===")

pid = product("Waad Order History Test", "12.50", 50)

token, customer = account()
other_token, other_customer = account()

add(token, pid, 2)

status, result = api(
    "POST", "/checkout", {}, token, secrets.token_hex(16)
)

check("Checkout successful", status == 201)
order_id = int(result["order"]["id"])

status, result = api("GET", "/orders", token=token)

print("\nCustomer order history:")
print(json.dumps(result, indent=2))

check("Order appears in history",
      status == 200 and
      any(int(o["id"]) == order_id for o in result["data"]))

status, result = api(
    "GET", f"/orders/{order_id}", token=token
)

print("\nOrder details:")
print(json.dumps(result, indent=2))

check("Order details available", status == 200)
check("Correct order total", result["order"]["total"] == "25.00")
check("Correct order status", result["order"]["status"] == "pending")

check("Correct order item",
      len(result["items"]) == 1
      and result["items"][0]["quantity"] == 2
      and result["items"][0]["unit_price"] == "12.50")

print("\n=== ORDER ACCESS CONTROL ===")

status, result = api("GET", "/orders", token=other_token)
check("Other shopper cannot list this order",
      status == 200 and not result["data"])

status, result = api(
    "GET", f"/orders/{order_id}", token=other_token
)

check("Other shopper cannot read order details", status == 404)

status, result = api("GET", "/orders")
check("Unauthenticated access rejected", status == 401)

print("\nALL ORDER HISTORY TESTS PASSED")
