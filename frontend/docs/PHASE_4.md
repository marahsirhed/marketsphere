# Phase 4 - Backend integration preparation

## Objective

Document the frontend API contract and missing backend dependencies without
changing Laravel, SQL schema or database evidence.

## Deliverable

The comprehensive contract is in
[API_INTEGRATION.md](../API_INTEGRATION.md).

## Confirmed

The frontend implementation is confirmed to send:

- Same-origin JSON requests under `/api`.
- Session-cookie credentials.
- CSRF/XSRF headers for mutations.
- Abort signals for cancellable reads.
- Normalized `message`, `errors` and `code` error fields.
- Optional relative endpoint overrides.

The frontend services and domain routes are confirmed by source code.

## Unconfirmed

The following require teammate and live-backend confirmation:

- Laravel route existence and path prefix.
- Authentication mechanism and CSRF bootstrap.
- JSON response field names and pagination shape.
- User/store role fields.
- Real health and metrics response.
- Order and product conflict behavior.
- Tenant isolation behavior.
- Full-dataset performance.

## Backend work list

The Laravel team must implement or confirm authentication, tenant authorization,
checkout transaction rules, product concurrency checks, merchant order scoping,
admin health data and real record/telemetry endpoints.

No backend or database files were modified in this phase.
