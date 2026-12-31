"""Live, read-only admin API checks (only login/logout creates or removes session tokens)."""
import argparse
import getpass
import json
import urllib.error
import urllib.request
from urllib.parse import urlsplit

parser = argparse.ArgumentParser()
parser.add_argument("--base", default="http://127.0.0.1:8000/api")
parser.add_argument("--store", default="doyle-ltd-shop-2")
parser.add_argument("--admin", default="admin.full@example.com")
parser.add_argument("--merchant", default="merchant.full@example.com")
parser.add_argument("--shopper", default="shopper.full@example.com")
args = parser.parse_args()
assert urlsplit(args.base).hostname in ("127.0.0.1", "localhost"), "Use your local test API"

def call(method, path, token=None, data=None):
    headers = {"Accept": "application/json", "Content-Type": "application/json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    req = urllib.request.Request(args.base.rstrip("/") + path, headers=headers,
                                 data=json.dumps(data).encode() if data is not None else None,
                                 method=method)
    try:
        with urllib.request.urlopen(req, timeout=30) as response:
            return response.status, json.load(response)
    except urllib.error.HTTPError as exc:
        return exc.code, {}

def login(role, email, password):
    data = {"email": email, "password": password, "role": role}
    if role != "admin":
        data["store_slug"] = args.store
    status, result = call("POST", "/auth/login", data=data)
    assert status == 200 and result["user"]["role"] == role, f"{role} login: {status}"
    return result["token"]

tokens = {}
try:
    for role, email in (("merchant", args.merchant), ("shopper", args.shopper), ("admin", args.admin)):
        tokens[role] = login(role, email, getpass.getpass(role + " password: "))

    for path in ("/admin/health", "/admin/stores", "/admin/users"):
        assert call("GET", path)[0] == 401, path
        for role in ("merchant", "shopper"):
            assert call("GET", path, tokens[role])[0] == 403, (role, path)
        code, result = call("GET", path, tokens["admin"])
        assert code == 200, (path, code)
        if path != "/admin/health":
            assert isinstance(result["data"], list) and len(result["data"]) <= 20
            assert all("password_hash" not in row for row in result["data"])
            assert "total" in result and "last_page" in result
        else:
            assert "counts" in result and "services" in result
        print(path, "no token 401 | merchant 403 | shopper 403 | admin 200: PASS")

    code, result = call("GET", "/auth/me", tokens["admin"])
    assert code == 200 and result["user"]["role"] == "admin"
    assert result["user"]["store_id"] is None
    assert call("GET", "/merchant/store", tokens["admin"])[0] == 403
    assert call("GET", "/orders", tokens["admin"])[0] == 403
    assert call("GET", "/merchant/store", tokens["merchant"])[0] == 200
    assert call("GET", "/orders", tokens["shopper"])[0] == 200
    print("Session reload, role isolation and existing roles: PASS")
    assert call("POST", "/auth/logout", tokens["admin"], {})[0] == 200
    assert call("GET", "/admin/health", tokens["admin"])[0] == 401
    tokens.pop("admin")
    print("Admin logout: PASS")
    print("ADMIN ISOLATION TEST: PASS")
finally:
    for token in tokens.values():
        call("POST", "/auth/logout", token, {})
