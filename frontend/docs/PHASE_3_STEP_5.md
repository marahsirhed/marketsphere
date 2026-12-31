# Phase 3 - Step 5: Merchant workspace

## Completed

- Store sales dashboard uses the centralized merchant dashboard service.
- Product collection uses debounced search, pagination and cancellation.
- Product creation and editing use centralized merchant product mutations.
- Product form validates name, SKU, non-negative price and whole-number stock.
- Product edits send the existing `version` field for optimistic concurrency.
- Version conflicts are presented as stale-write errors requiring a refresh.
- Order filtering and pagination use centralized merchant order requests.
- Merchant order status changes use centralized service mutations.
- Category creation validates a non-empty name and uses store-scoped category endpoints.
- Category removal and product archiving remain store-scoped operations.
- Existing dashboard, table, loading, error and empty states are preserved.

## Store and security boundary

Frontend role checks improve navigation but do not grant tenant authority. Laravel must:

- Derive the merchant's store from the authenticated session.
- Reject attempts to access or mutate another store's products, categories or orders.
- Validate product versions and return a conflict response when stale.
- Validate allowed order-status transitions.
- Return tenant-safe 403/404 responses.

## Verified

- 17 automated DOM/API tests passed.
- Merchant workspace navigation test passed.
- Product form validation test passed.
- Demo tenant product-scope assertion passed.
- Demo stale-product version conflict assertion passed.
- Production build passed.
- Demo behavior tests passed.
- Demo build passed.

## Not verified

- Real Laravel merchant routes and payloads.
- Real tenant isolation.
- Real concurrent merchant edits.
- Live dashboard records and latency.
