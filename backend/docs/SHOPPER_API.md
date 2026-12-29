# MarketSphere - Shopper Backend

Developer: Waad Dweikat

Database: shopdb (Scale 0.2)
Stack: Laravel, PHP, MySQL, Redis, Raw SQL.

## API Endpoints

| Method | Endpoint |
|---|---|
| GET | /api/stores |
| GET | /api/stores/{slug}/products |
| GET | /api/stores/{slug}/products/{id} |
| GET | /api/cart/items |
| POST | /api/cart/items |
| PATCH | /api/cart/items/{id} |
| DELETE | /api/cart/items/{id} |
| POST | /api/checkout |
| GET | /api/orders |
| GET | /api/orders/{id} |

## Catalog

Supports q, category, min_price, max_price,
page and per_page.

Catalog endpoints are public.

## Cart

Protected by shopper authentication using Bearer tokens.

POST body: {"product_id": 2, "quantity": 2}
PATCH body: {"quantity": 3}

Redis carts are isolated by database, tenant, store and account.

Cart changes do not deduct stock.

## Checkout

Requires Bearer authentication and an Idempotency-Key header.

Optional body: {"shipping_city": "Nablus"}

Creates orders and order items and updates inventory atomically.

Uses row locking, consistent product order,
conditional inventory updates and bounded retries
for MySQL errors 1205 and 1213.

Duplicate checkout keys return the existing order.

## Order History

Customers can access only their own orders and details.

## Local Tests

Postman: docs/Shopper.postman_collection.json

Manual tests:
- tests/manual/shopper_checkout.py
- tests/manual/shopper_concurrency.py
- tests/manual/shopper_orders.py

Concurrency requires multiple PHP server workers.

Prepare the Postman test product:
sudo mysql shopdb < tests/manual/postman_fixture.sql

## Limitations

Orders are pending; real payment is not implemented.
Shipping fees and discounts are zero.
Redis cart clearing occurs after the MySQL commit.
Use separate Redis prefixes for development and full-scale testing.
Full-scale and frontend integration testing are pending.
