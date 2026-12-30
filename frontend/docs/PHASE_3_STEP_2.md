# Phase 3 - Step 2: API services and authentication

## Completed

- Centralized HTTP adapter for `/api` same-origin requests.
- Normalized network, cancellation, validation and server errors.
- Session cookie credentials and CSRF/XSRF token support.
- Automatic one-time retry after HTTP 419 CSRF expiry.
- Optional endpoint overrides through Vite environment variables.
- Domain API service modules for auth, stores, products, cart, orders, merchant and admin.
- Authentication context for session boot, login, registration, logout and profile updates.
- Cart context for customer cart state and mutations.
- Protected routes for shopper orders/profile, merchant and administrator areas.
- Frontend role navigation and route guards, clearly separated from backend authorization.
- Abort signals for catalog, store detail and reusable data-loading requests.

## Confirmed by the supplied checkpoint

The isolated demo adapter demonstrates the following route shapes:

- `/csrf`
- `/auth/me`, `/auth/login`, `/auth/register`, `/auth/logout`
- `/profile`
- `/stores`, `/stores/:slug`
- `/products`
- `/cart`, `/cart/items/:id`
- `/orders`, `/orders/:id/cancel`
- `/checkout`
- `/merchant/*`
- `/admin/*`

These are implementation-reference routes, not proof that teammates' Laravel backend implements the same paths or response structures.

## Unconfirmed integration dependencies

The team must confirm:

- Actual Laravel routes and HTTP methods.
- JSON response shapes and pagination metadata.
- Session/cookie configuration and CORS or same-origin deployment.
- Whether `/csrf` or Sanctum's `/sanctum/csrf-cookie` mechanism is used.
- Whether authentication uses sessions, bearer tokens or another mechanism.
- User roles and tenant/store ownership fields.
- Validation status codes and conflict codes.
- Multi-store checkout behavior and idempotency keys.

## Frontend security decision

Route protection and role-based navigation improve UX but do not grant authority. Every merchant, administrator, cart, checkout and order endpoint must enforce authentication and tenant authorization in Laravel. The frontend must handle 401/403 responses and must not infer database security from hidden navigation.
