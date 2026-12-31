> **Integration update:** The live frontend and backend have now been
> integrated and tested on Lab and Full. See the
> [main project README](../README.md) for current setup, supported
> features and verified results. Older checkpoint notes below are
> retained as historical development documentation.

# MarketSphere frontend — development checkpoint

**Status:** Phase 3, step 1 (foundation). This working copy is not the final GitHub delivery.

## Local setup

Use Node.js 20.19+ or 22.12+ (Node 24 was used for this checkpoint), and npm.

```sh
npm ci
cp .env.example .env.local
npm run dev
```

The default app is live mode. Set `VITE_API_PROXY_TARGET` to the team Laravel/Nginx HTTP origin. The browser calls the same-origin `/api` path; the Vite development/preview proxy forwards it to Laravel. Keep secrets and MySQL credentials out of all frontend configuration.

```sh
npm run build
npm run preview
npm test
```

The existing demo is deliberately isolated and remains available **only** for development regression checks:
```sh
npm run dev:demo
npm run test:demo
npm run build:demo
```
It uses synthetic browser-local data and is not evidence of backend integration. The production build excludes the synthetic adapter/catalog.

## Phase 3, step 2 status

Step 2 centralizes live/demo HTTP access and authentication:

- `src/services/api.js` provides normalized API errors, same-origin session credentials, CSRF/XSRF handling, 419 retry, abort signals and explicit 401 notification.
- `authService`, `storeService`, `productService`, `cartService`, `orderService`, `merchantService` and `adminService` contain the domain endpoints.
- `AuthProvider` owns boot/session, login, registration, logout, profile and 401 session invalidation.
- `CartProvider` owns customer cart loading and mutations.
- `ProtectedRoute` blocks unauthenticated and wrong-role routes in the frontend. Backend authorization remains mandatory.
- API paths can be overridden with the optional `VITE_*_PATH` variables in `.env.example`.

The demo adapter's routes are an initial reference contract only. Team Laravel routes and response shapes remain unconfirmed until exercised against the real backend.

## Phase 3, step 3 status

Step 3 strengthens the existing shared component system:

- Shared loading, skeleton, error, empty, field, button, dialog, toast and pagination patterns.
- Accessible dialog labels and descriptions.
- Associated form labels, hints and inline errors.
- Skip navigation and `aria-current` route indication.
- Mobile navigation expanded-state semantics.
- Reduced-motion support and accessible busy/error notifications.

## Phase 3, step 4 status

Step 4 improves the shopper marketplace flow:

- Direct `/stores/:slug` store resolution reuses the existing store catalog view.
- Catalog filtering and sorting use server-side query parameters.
- Catalog pagination is page-based using the shared Pagination component.
- Catalog, store-detail and order requests support cancellation and failure handling.
- Checkout validates delivery fields before submission and preserves the replay key for safe retry.
- Profile updates validate names, email, password length and password confirmation.
- Shopper order history uses the centralized order service.

Live backend compatibility remains unconfirmed until the real Laravel routes are exercised.

## Phase 3, step 5 status

Step 5 improves the merchant workspace:

- All dashboard, product, order and category requests use `merchantService`.
- Product search is debounced and resets pagination.
- Product create/edit forms validate name, SKU, price and stock.
- Product edits include the existing version field for stale-write conflict handling.
- Merchant order status and store-specific data use the existing role/tenant boundaries.
- Loading, error and pagination states remain reusable and store-scoped.

Tenant isolation and live merchant authorization remain unconfirmed until tested against the real Laravel backend.

## Phase 3, step 6 status

Step 6 improves the administrator and T09 operations dashboard:

- Health, store and user screens use centralized `adminService` methods.
- Partial health responses are normalized before rendering.
- Missing counts, latency, telemetry and sample data are displayed as unavailable.
- Demo health is explicitly labeled as synthetic and not connected to live services.
- Store and account controls remain role-protected and backend-authorized.
- New-store/merchant forms validate names, slugs, emails and password length.
- No fabricated health, record, latency or error-rate values are produced by the frontend.

Real T09 metrics, record counts and alert evidence remain unverified until supplied by the Laravel/MySQL environment.

## Phase 3, step 7 status

Step 7 verification passed for the available frontend checks:

- Clean `npm ci` installation completed.
- 19 automated DOM/API tests passed.
- Demo behavior regression checks passed.
- Production and demo builds passed.
- Production output contains no demo-only identifiers.
- Runtime dependency audit reported zero production vulnerabilities.
- Development dependencies reported five audit findings; no forced dependency upgrade was applied.

Browser automation, real Laravel integration, responsive screenshots and full-dataset performance remain unavailable or unverified.

## Phase 4 status

Backend integration preparation is documented in
[API_INTEGRATION.md](./API_INTEGRATION.md) and [docs/PHASE_4.md](./docs/PHASE_4.md).

The contract lists frontend-confirmed paths/payloads and explicitly marks Laravel
routes, authentication, tenant authorization and live T09 fields as unconfirmed.
No backend or database files were modified.

## Phase 5 status

The available QA suite passed. The full classification is recorded in
[docs/PHASE_5.md](./docs/PHASE_5.md).

- 19 mocked DOM/API tests passed.
- Demo regression behavior passed.
- Clean install passed.
- Production and demo builds passed.
- Production bundle excludes demo-only identifiers.
- Runtime dependency audit reported zero vulnerabilities.

Real Laravel integration, browser/responsive testing and full-dataset performance
could not be verified in this environment.

## Structure

- `src/pages/`: shopper, merchant, administrator and authentication feature pages/forms.
- `src/components/`: shared UI, layout and shopping components.
- `src/hooks/`: reusable data-loading hook.
- `src/services/`: existing API adapter, moved to a central service directory.
- `src/assets/` and `src/styles/`: reusable illustrations and styles.
- `src/utils/`: formatting and shared constants.
- `src/demo/`: isolated, optional development-only fixture adapter.
- `tests/`: DOM integration and demo behavior tests.

## Integration notes

The existing six page routes use React Router. Production hosting must serve the frontend index for non-API URLs and send `/api/*` to Laravel, preserving same-origin cookies. Historical hash URLs for the six existing pages redirect to clean URLs.

The team backend contract is not yet verified. The supplied demo's five remaining major development stages and final API documentation are pending. Do not run a demo seed, migration or database reset against the team's database.

## Phase 6 final-delivery status

Phase 6 prepares the final source package without changing team backend or
database work:

- `MarketSphere-Frontend-Final.zip` contains frontend source only.
- `node_modules`, `dist`, `dist-demo`, generated coverage and actual environment files
  are excluded.
- Browser-only synthetic demo files are excluded from the final source package.
- Laravel/vendor dependencies and database artifacts are not included.
- The ZIP includes setup documentation, API integration documentation and test
  verification reports.

The live backend contract and full-dataset behavior remain unverified until the
team provides and operates the Laravel/MySQL environment.
