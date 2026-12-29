# MarketSphere API Integration

## Purpose and status

This document describes the endpoints currently consumed by the frontend. It is an
integration specification, not proof that the Laravel team has implemented these
routes or response shapes.

Status labels:

- **Reference**: observed in the supplied isolated browser demo adapter.
- **Frontend-required**: the frontend sends or expects this route/payload today.
- **Unconfirmed**: teammates must confirm or implement it.
- **Backend-required**: Laravel must enforce this rule; frontend checks are not sufficient.

The frontend never seeds, migrates or resets a real database.

## Deployment and base URL

### Frontend request behavior

- Production and development use `VITE_API_BASE=/api`.
- The browser sends same-origin requests to `/api/...`.
- Vite development and preview proxy `/api` to `VITE_API_PROXY_TARGET`.
- Production hosting must proxy `/api/*` to Laravel and serve the React index for
  frontend routes.

The browser uses `credentials: "same-origin"` and sends JSON unless a request has no body.

### Authentication mechanism

**Unconfirmed.** The initial implementation expects one of these session mechanisms:

1. Laravel session cookies plus `/csrf` or a compatible CSRF bootstrap.
2. Laravel Sanctum with `/sanctum/csrf-cookie`, adapted to a frontend CSRF bootstrap.
3. Bearer-token authentication, only if teammates add a frontend token mechanism.

Do not place credentials or tokens in frontend environment variables.

The frontend can read an `XSRF-TOKEN` cookie and sends both `X-CSRF-TOKEN` and
`X-XSRF-TOKEN`. Configure Laravel CORS/cookie settings only when the frontend and
backend are cross-origin.

## Common response and error format

### Pagination

Paginated endpoints are expected to return:

```json
{
  "data": [],
  "current_page": 1,
  "last_page": 1,
  "per_page": 12,
  "total": 0
}
```

Status: **Reference/Frontend-required/Unconfirmed response shape**.

### Error response

```json
{
  "message": "Human-readable summary",
  "code": "machine_readable_code",
  "errors": {
    "field_name": ["Validation message"]
  }
}
```

Expected frontend handling:

| Status | Frontend behavior |
|---|---|
| 401 | Clears the frontend user session and opens authenticated flows as signed out |
| 403 | Shows authorization failure; never shows unauthorized data |
| 419 | Refreshes CSRF once and retries the original mutation once |
| 422 | Displays `message` and `errors` validation details |
| 409 | Displays conflict code/message; some flows reload changed state |
| 0/network | Displays server-unavailable state; no demo fallback |

## 1. Authentication

### `GET /csrf`

Purpose: obtain CSRF state and optionally current session user.

Reference response:

```json
{
  "csrf_token": "opaque-token",
  "user": null
}
```

The frontend's `authService.session()` calls this endpoint at boot.

Status: **Reference; mechanism unconfirmed**.

Laravel must confirm whether this endpoint exists or whether it should use a CSRF
cookie endpoint such as `/sanctum/csrf-cookie`.

### `GET /auth/me`

Authenticated session response:

```json
{
  "user": {
    "id": 1,
    "name": "Alex Morgan",
    "email": "alex@example.test",
    "role": "customer",
    "store_id": null,
    "active": true
  }
}
```

Without a session, return 401.

Status: **Reference/Frontend-required/Unconfirmed**.

### `POST /auth/login`

Payload:

```json
{
  "email": "alex@example.test",
  "password": "secret"
}
```

Expected success:

```json
{
  "user": {
    "id": 1,
    "name": "Alex Morgan",
    "email": "alex@example.test",
    "role": "customer",
    "store_id": null
  },
  "csrf_token": "optional-opaque-token"
}
```

After login, the frontend calls `/auth/me` and requires matching user IDs.

Status: **Reference/Frontend-required/Unconfirmed**.

### `POST /auth/register`

Payload:

```json
{
  "name": "Alex Morgan",
  "email": "alex@example.test",
  "password": "at-least-8-characters",
  "password_confirmation": "at-least-8-characters"
}
```

Success: return the same `{ "user": ... }` shape as login.

Status: **Reference/Frontend-required/Unconfirmed**.

### `POST /auth/logout`

Payload: `{}`.

Expected success:

```json
{
  "message": "Signed out."
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

### `PATCH /profile`

Payload:

```json
{
  "name": "Alex Morgan",
  "email": "alex@example.test",
  "password": "",
  "password_confirmation": ""
}
```

Return:

```json
{
  "user": {
    "id": 1,
    "name": "Alex Morgan",
    "email": "alex@example.test",
    "role": "customer",
    "store_id": null,
    "active": true
  }
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

## 2. Public store and product catalog

### `GET /stores?page={page}`

Returns active stores. The frontend expects paginated `data`.

Reference store fields:

```json
{
  "id": 1,
  "tenant_id": 1,
  "name": "Studio North",
  "slug": "studio-north",
  "description": "Objects for a better workday",
  "currency": "ILS",
  "theme_color": "#176b5b",
  "status": "active",
  "products_count": 12
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /stores/{slug}`

Returns store detail and categories:

```json
{
  "store": {
    "id": 1,
    "name": "Studio North",
    "slug": "studio-north"
  },
  "categories": [
    {
      "id": 10,
      "store_id": 1,
      "name": "Desk essentials",
      "slug": "desk-essentials"
    }
  ]
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /products`

Query parameters sent by the frontend:

| Parameter | Example | Meaning |
|---|---|---|
| `page` | `2` | Page number |
| `store_id` | `1` | Filter to one store |
| `category_id` | `10` | Filter to one category |
| `q` | `lamp` | Search text |
| `sort` | `price_asc` | `newest`, `price_asc` or `price_desc` |

Expected product fields:

```json
{
  "id": 101,
  "store_id": 1,
  "category_id": 10,
  "name": "Desk Lamp",
  "sku": "SN-LAMP-1",
  "description": "A considered desk light.",
  "price": "149.00",
  "stock": 24,
  "active": true,
  "image_key": "lamp",
  "version": 3,
  "store": {
    "id": 1,
    "name": "Studio North",
    "slug": "studio-north"
  },
  "category": {
    "id": 10,
    "name": "Desk essentials"
  }
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /products/{id}`

Returns one public product with `store` and `category`.
Use 404 for missing or inactive/unavailable products.

Status: **Reference/Frontend-required/Unconfirmed**.

## 3. Customer cart

All cart endpoints require an authenticated customer.

**Backend-required:** cart ownership must come from the authenticated customer,
not an email or user ID supplied by the browser.

### `GET /cart`

Expected response:

```json
{
  "quote": "opaque-cart-version-quote",
  "store": {
    "id": 1,
    "name": "Studio North"
  },
  "items": [
    {
      "product": {
        "id": 101,
        "store_id": 1,
        "name": "Desk Lamp",
        "price": "149.00",
        "stock": 24,
        "image_key": "lamp"
      },
      "quantity": 2,
      "line_total": "298.00"
    }
  ],
  "item_count": 2,
  "subtotal": "298.00",
  "total": "298.00"
}
```

Status: **Reference/Frontend-required/Unconfirmed**.

### `POST /cart/items`

Payload:

```json
{
  "product_id": 101,
  "quantity": 1
}
```

Returns the cart response above.

Required conflict codes:

- `cart_store_conflict` for items from another store.
- `stock_unavailable` when quantity exceeds stock.

Status: **Reference/Frontend-required/Unconfirmed**.

### `PATCH /cart/items/{itemId}`

Payload:

```json
{
  "quantity": 0
}
```

`quantity = 0` removes the item. Accept integer quantities only.

Returns the cart response.

Status: **Reference/Frontend-required/Unconfirmed**.

### `DELETE /cart`

Clears the authenticated customer's cart and returns the empty cart shape.

Status: **Reference/Frontend-required/Unconfirmed**.

## 4. Checkout and customer orders

### `POST /checkout`

Payload:

```json
{
  "request_key": "uuid-generated-by-the-browser",
  "shipping_address": {
    "full_name": "Alex Morgan",
    "phone": "0501234567",
    "city": "Ramallah",
    "address_line": "12 Main Street, Apt 4"
  },
  "quote": "opaque-cart-version-quote"
}
```

Backend dependencies:

- Require authenticated customer role.
- Atomically check cart, stock and prices.
- Check and store the request key for idempotent replay.
- Create order and payment state.
- Decrement stock and return the order.
- Keep all mutations in one transaction.
- Retry or lock safely under concurrent checkout.

Success:

```json
{
  "order": {
    "id": 500,
    "store_id": 1,
    "customer_id": 1,
    "order_number": "MS-000500",
    "request_key": "uuid-generated-by-the-browser",
    "status": "pending",
    "subtotal": "298.00",
    "total": "298.00",
    "shipping_address": {
      "full_name": "Alex Morgan",
      "phone": "0501234567",
      "city": "Ramallah",
      "address_line": "12 Main Street, Apt 4"
    },
    "created_at": "2026-12-29T21:15:18Z",
    "items": [
      {
        "id": 1,
        "store_id": 1,
        "product_id": 101,
        "product_name": "Desk Lamp",
        "quantity": 2,
        "unit_price": "149.00",
        "line_total": "298.00"
      }
    ],
    "payment": {
      "method": "cash_on_delivery",
      "status": "pending",
      "amount": "298.00"
    }
  },
  "replayed": false
}
```

Required conflict codes:

- `price_changed`: prices or quantities changed since quote generation.
- `stock_unavailable`: stock changed or is insufficient.
- `idempotency_conflict`: replay key reused with different address or quote.

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /orders?page={page}`

Returns orders for the authenticated customer only.

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `GET /orders/{id}`

Returns one order only if it belongs to the authenticated customer.

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `POST /orders/{id}/cancel`

Payload: `{}`.

The backend must:

- Verify order ownership.
- Allow cancellation only for an allowed state.
- Restock all order items atomically.
- Return conflict 409 for invalid state or already-cancelled state.

Status: **Reference/Frontend-required/Backend-required**.

## 5. Merchant workspace

All merchant endpoints require `role=merchant`.
The backend must derive the store from the authenticated merchant, never trust a
browser-supplied `store_id`.

### `GET /merchant/dashboard?days=30`

Expected:

```json
{
  "store": {
    "id": 1,
    "name": "Studio North"
  },
  "stats": {
    "orders": 24,
    "total_sales": "1250.00",
    "products": 83,
    "low_stock": 4
  },
  "recent_orders": [],
  "low_stock_products": []
}
```

The frontend interprets `total_sales` as booked non-cancelled order value, not
collected revenue. It must receive an explicit backend field or label if semantics differ.

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /merchant/products?page={page}&q={q}`

Paginated store-owned products, including active and archived products.
The frontend debounces `q` by 300 ms.

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `POST /merchant/products`

Payload:

```json
{
  "category_id": 10,
  "name": "Desk Lamp",
  "sku": "SN-LAMP-1",
  "description": "A considered desk light.",
  "price": "149.00",
  "stock": 24,
  "active": true,
  "image_key": "lamp"
}
```

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `PATCH /merchant/products/{id}`

Payload adds `version`:

```json
{
  "category_id": 10,
  "name": "Desk Lamp",
  "sku": "SN-LAMP-1",
  "description": "A considered desk light.",
  "price": "149.00",
  "stock": 25,
  "active": true,
  "image_key": "lamp",
  "version": 3
}
```

Required conflict:

- 409 with `code: "version_conflict"` when the version is stale.

Status: **Reference/Frontend-required/Backend-required concurrency check**.

### `DELETE /merchant/products/{id}`

Archives rather than physically deleting the product. Existing order records must remain intact.

Status: **Reference/Frontend-required/Backend-required**.

### `GET /merchant/categories`

Returns the merchant store categories. The demo returns `{"data":[...]}`.

Status: **Reference/Frontend-required/Unconfirmed shape**.

### `POST /merchant/categories`

Payload:

```json
{
  "name": "Desk essentials",
  "slug": "desk-essentials"
}
```

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `DELETE /merchant/categories/{id}`

Reject 409 if the category is still used by products.

Status: **Reference/Frontend-required/Backend-required**.

### `GET /merchant/orders?page={page}&status={status}`

Returns only the authenticated merchant store's orders.
`status` is optional and uses `pending`, `paid`, `processing`, `shipped` or `cancelled`.

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `GET /merchant/orders/{id}`

Returns one order only if it belongs to the merchant's store.

Status: **Reference/Frontend-required/Backend-required tenant scope**.

### `PATCH /merchant/orders/{id}`

Payload:

```json
{
  "status": "processing"
}
```

Allowed transitions are backend-defined. The frontend reference allows:

- pending -> paid or processing
- pending -> cancelled
- paid -> processing
- processing -> shipped

Status: **Reference/Frontend-required/Backend-required transition validation**.

## 6. Administrator dashboard

All administrator endpoints require `role=admin`.

### `GET /admin/health`

Reference response:

```json
{
  "status": "healthy",
  "checked_at": "2026-12-29T21:15:18Z",
  "counts": {
    "stores": 50,
    "products": 500000,
    "orders": 1000000,
    "events": 100000
  },
  "counts_are_estimates": false,
  "counts_source": "SELECT COUNT(*) against primary tables",
  "services": {
    "database": {
      "status": "ok",
      "latency_ms": 12.4
    },
    "redis": {
      "status": "ok",
      "latency_ms": 1.2
    }
  },
  "metrics": {
    "available": true,
    "requests": 10000,
    "error_rate": 0.8,
    "p95_ms": 420,
    "window_minutes": 15,
    "sample_size": 10000,
    "percentile_sampled": false
  },
  "alerts": [
    {
      "severity": "warning",
      "title": "Database latency elevated",
      "message": "p95 latency exceeded the configured threshold."
    }
  ]
}
```

The frontend displays em dashes when counts or metrics are unavailable. It does not
produce or estimate values client-side.

Status: **Proposed/live shape/Unconfirmed**.

Required live dashboard evidence for T09:

- real checked timestamp;
- database/service availability;
- real latency;
- real request/error metrics or unavailable;
- real record counts or explicit estimate;
- alert threshold/source;
- no demo or synthetic status in live mode.

### `GET /admin/stores?page={page}`

Returns paginated stores.

Status: **Reference/Frontend-required/Unconfirmed**.

### `POST /admin/stores`

Payload:

```json
{
  "name": "Studio North",
  "slug": "studio-north",
  "description": "Objects for a better workday",
  "merchant_name": "North Merchant",
  "merchant_email": "merchant@example.test",
  "merchant_password": "at-least-8-characters"
}
```

The backend must create the store and merchant atomically and scope the merchant
to the new store.

Status: **Reference/Frontend-required/Unconfirmed/Atomic backend required**.

### `PATCH /admin/stores/{id}`

Payload:

```json
{
  "status": "active"
}
```

Only `active` and `inactive` are used by the frontend.

Status: **Reference/Frontend-required/Unconfirmed**.

### `GET /admin/users?page={page}`

Returns paginated user records.

Status: **Reference/Frontend-required/Unconfirmed**.

### `PATCH /admin/users/{id}`

Payload:

```json
{
  "active": false
}
```

The backend must reject self-deactivation and unauthorized role changes.

Status: **Reference/Frontend-required/Backend-required**.

## 7. Backend dependencies for teammate implementation

The frontend expects teammates to confirm or implement:

- `/api` routing and reverse proxy.
- Session or Sanctum authentication.
- CSRF bootstrap and cookie configuration.
- Customer, merchant and administrator roles.
- Store/tenant ownership in users, products, categories and orders.
- Tenant-scoped query constraints in every merchant and customer endpoint.
- Product search, sort and pagination.
- Cart quote generation and price-change conflict detection.
- Atomic checkout with stock, payment and order creation.
- Checkout replay key and conflict handling.
- Transaction/lock strategy for stock and order updates.
- Product version field and 409 stale-update response.
- Merchant order status transition rules.
- Admin health/telemetry endpoint.
- Real record counts and metric sources.
- Operational alert conditions.
- 401, 403, 404, 422, 409 and 419 response formats.

## 8. Original demo and modified database differences

The original browser demo database and catalog must not be assumed to match the
team's modified `shopdb_full`.

Potential differences include:

- store IDs, slugs and names;
- product IDs and SKUs;
- category IDs;
- user/role fields;
- stock and version fields;
- order statuses;
- partitioned/aliased table names;
- pagination size;
- response field names;
- authentication mechanism;
- health endpoint availability;
- real row counts and telemetry;
- modified schema columns and constraints.

All differences must be tested against the actual Laravel backend. Do not copy
synthetic records or demo values into MySQL.

## 9. Exact requested endpoint inventory

| Method | Endpoint | Frontend service |
|---|---|---|
| POST | `/auth/register` | `authService.register` |
| POST | `/auth/login` | `authService.login` |
| POST | `/auth/logout` | `authService.logout` |
| GET | `/auth/me` | `authService.me` |
| GET | `/merchant/store` | `merchantService.store` |
| GET | `/merchant/products` | `merchantService.products` |
| POST | `/merchant/products` | `merchantService.createProduct` |
| GET | `/merchant/products/{id}` | `merchantService.getProduct` |
| PATCH | `/merchant/products/{id}` | `merchantService.updateProduct` |
| PATCH | `/merchant/products/{id}/stock` | `merchantService.updateStock` |
| GET | `/merchant/dashboard` | `merchantService.dashboard` |
| GET | `/merchant/orders` | `merchantService.orders` |
| GET | `/merchant/orders/{id}` | `merchantService.getOrder` |
| PATCH | `/merchant/orders/{id}/status` | `merchantService.updateOrderStatusPath` |
| GET | `/health` | `healthService.get` |
| GET | `/stores` | `storeService.list` |
| GET | `/stores/{slug}/products` | `storeService.products` |
| GET | `/stores/{slug}/products/{id}` | `storeService.product` |
| GET | `/stores/{slug}/products?q=...` | `storeService.products(..., { q })` |
| GET | `/cart/items` | `cartService.listItems` |
| POST | `/cart/items` | `cartService.addItem` |
| PATCH | `/cart/items/{id}` | `cartService.updateItem` |
| DELETE | `/cart/items/{id}` | `cartService.removeItem` |
| GET | `/cart` | `cartService.get` (compatibility alias) |
| POST | `/checkout` | `orderService.checkout` |
| GET | `/orders` | `orderService.list` |
| GET | `/orders/{id}` | `orderService.get` |

The store/product, cart and merchant routes also have corresponding demo-adapter
routes for isolated browser testing. Live Laravel compatibility remains unconfirmed.

## 10. Frontend integration checklist

For a teammate integrating Laravel:

1. Set `VITE_API_PROXY_TARGET` to the backend origin during local development.
2. Keep `VITE_API_BASE=/api`.
3. Confirm session cookie and CSRF mechanism.
4. Implement the route methods and payloads above.
5. Use `{ "message", "code", "errors" }` for frontend errors.
6. Protect every role and tenant boundary on the server.
7. Return pagination fields in the documented shape.
8. Implement checkout and product conflict codes.
9. Confirm T09 health response fields before presenting live metrics.
10. Test with real Laravel fixtures before changing endpoint environment variables.
