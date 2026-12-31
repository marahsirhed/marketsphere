import json
import getpass
import urllib.request
import urllib.error

BASE = "http://127.0.0.1:8000/api"

def call(path, data=None, token=None):
    headers = {"Accept": "application/json"}

    if token:
        headers["Authorization"] = "Bearer " + token

    body = None

    if data is not None:
        headers["Content-Type"] = "application/json"
        body = json.dumps(data).encode()

    req = urllib.request.Request(
        BASE + path, data=body, headers=headers
    )

    try:
        with urllib.request.urlopen(req) as res:
            return res.status, json.load(res)
    except urllib.error.HTTPError as e:
        return e.code, json.load(e)

def login(email, role, password):
    status, result = call("/auth/login", {
        "store_slug": "doyle-ltd-shop-2",
        "email": email,
        "password": password,
        "role": role
    })

    if status != 200:
        raise SystemExit(f"{role} login failed: {status}")

    return result["token"]

shopper_password = getpass.getpass("Shopper password: ")
merchant_password = getpass.getpass("Merchant password: ")

status, result = call("/merchant/store")
print("No token:", status, result["message"])
assert status == 401

shopper = login(
    "shopper.test@example.com",
    "shopper",
    shopper_password
)

merchant = login(
    "merchant.test@example.com",
    "merchant",
    merchant_password
)

try:
    status, result = call("/merchant/store", token=shopper)
    print("Shopper accessing merchant API:", status)
    assert status == 403

    status, result = call("/merchant/store", token=merchant)
    print("Merchant accessing own store:", status, result)
    assert status == 200 and result["id"] == 2

    status, result = call(
        "/merchant/store?store_id=1", token=merchant
    )

    print("Override store ID attempt:", result)
    assert status == 200 and result["id"] == 2

    print("AUTHORIZATION TESTS: PASS")

finally:
    call("/auth/logout", {}, shopper)
    call("/auth/logout", {}, merchant)
