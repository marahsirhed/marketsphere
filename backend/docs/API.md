# MarketSphere Backend API

## Base URL

http://127.0.0.1:8000/api

## Local database setup

Use the course shopdb database during development.

Create the authentication table using:

mysql -u root -p shopdb < database/sql/001_accounts.sql

Start MySQL and Redis before running Laravel.

Do not run migrate:fresh on the course database.

## Authentication APIs

| Method | Endpoint | Access |
|---|---|---|
| GET | /health | Public |
| POST | /auth/register | Public |
| POST | /auth/login | Public |
| POST | /auth/logout | Authenticated |

### Register

Required JSON fields:

- store_slug
- first_name
- last_name
- email
- password
- country_code

Registration creates a shopper account only.
Successful registration returns HTTP 201.
Duplicate registration returns HTTP 409.

### Login

Required JSON fields:

- store_slug
- email
- password
- role: shopper or merchant

A successful login returns:

- token
- token_type
- expires_in
- user

The session expires after 3600 seconds.

Use the following HTTP header for protected endpoints:

Authorization: Bearer YOUR_TOKEN

Send Accept: application/json with API requests.

### Logout

Send a POST request with the Bearer token.
Logout removes the session from Redis.

### Merchant account creation

Merchant accounts cannot be created through public registration.

Use the Laravel command:

php artisan marketsphere:merchant STORE_SLUG EMAIL

The command requests a password without displaying it.

## Merchant APIs

All merchant endpoints require a merchant Bearer token.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /merchant/store | Current merchant store |
| GET | /merchant/products | List products |
| GET | /merchant/products/{id} | Product details |
| POST | /merchant/products | Create product |
| PATCH | /merchant/products/{id} | Update product |
| PATCH | /merchant/products/{id}/stock | Adjust stock |
| GET | /merchant/dashboard | Sales dashboard |

### Product list

Optional query parameters:

- limit: 1 to 100, default 20
- after_id: cursor for the next page

Response fields:

- products
- next_after_id

### Create product

Required JSON fields:

- sku
- title
- category
- price
- stock_qty

The store and tenant IDs come from the authenticated account.

### Update product

Allowed JSON fields:

- sku
- title
- category
- price
- is_active

Set is_active to false to deactivate a product.

### Stock adjustment

Send an adjustment integer.

Example: adjustment = 5 adds five units.
Example: adjustment = -3 removes three units.

Negative final stock is rejected.

### Sales dashboard

Optional query parameters:

- from: YYYY-MM-DD
- to: YYYY-MM-DD

Both dates must be provided when selecting a custom period.

Default period: 30 days ending on the latest order date
of the current store.

Response fields:

- store_id
- currency
- from
- to
- summary
- daily_sales
- top_products

Sales include paid, fulfilled, shipped and delivered orders.
Sales totals are based on order values, not net profit
or confirmed payment settlements.

## Shared authorization for shopper APIs

Use:

App\Http\Middleware\AccountAuth::class . ':shopper'

The authenticated account is available through:

$request->attributes->get('account')

Account fields include id, role, store_id, customer_id
and tenant_id.

Protected queries must use the authenticated identity
instead of trusting IDs supplied by the client.

## HTTP status codes

- 200: Successful request
- 201: Resource created
- 401: Unauthenticated or invalid credentials
- 403: Forbidden role
- 404: Resource not found or outside the merchant store
- 409: Conflict
- 422: Invalid input
- 429: Rate limit exceeded

## Manual tests

Run Laravel before running the tests.

python3 tests/manual/auth_isolation.py
python3 tests/manual/merchant_products.py OTHER_STORE_PRODUCT_ID
python3 tests/manual/merchant_dashboard.py

The test scripts require the local test shopper and merchant
accounts for doyle-ltd-shop-2.

All completed tests so far were performed on shopdb (Lab).
Full database performance testing is still required.

## Live frontend integration additions

- GET /api/auth/me: existing Bearer session, returns {user: account}.
- GET /api/stores/{slug}: public store details plus categories (active products in this store).
- Catalog products accepts optional sort=newest, price_asc, price_desc; existing default preserved.
- GET /api/merchant/products accepts optional page and q (title/SKU) for store-scoped page navigation; when page is supplied response also contains page, per_page, total. Original cursor mode remains unchanged.
- DELETE /api/cart: existing shopper authorization plus existing Redis cart lock; returns empty cart snapshot.
- The live UI hides unsupported cancellation, profile editing, admin and merchant-order/category management routes. T09 is separate. No payment is processed.
- These changes do not modify the course schema, checkout transaction or stock adjustment logic. Test on Lab and repeat Full verification. Set distinct REDIS_PREFIX, CACHE_PREFIX and frontend VITE_DATABASE_LABEL for Lab and Full.
