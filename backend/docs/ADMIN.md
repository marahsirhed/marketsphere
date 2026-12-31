# Live administrator: read-only operations
This additive change retains the existing frontend admin workspace and the
synthetic demo. Live administrators are separate from store-scoped accounts.
Existing shopper and merchant tokens retain the same format and authorization.
Admin tokens use a tagged Redis value; the role is retrieved from the database
on each request. Admin accounts can only be provisioned by an operator, not
public registration. The three live routes are admin-only:
- GET /api/admin/health: MySQL/Redis connection checks, exact store count,
  estimated products/orders/events from information_schema. No large scans.
- GET /api/admin/stores?page=1: paginated store directory.
- GET /api/admin/users?page=1: paginated application account directory.
  No password hashes or private customer records.
The existing store-create, store-pause and account-disable controls remain in
demo. In live mode they are explicitly disabled: the existing shared schema
does not model store availability or account disabling. Do not confuse this
dashboard with the standalone T09 collector or claim request telemetry.
## Local test setup
Follow the normal backend README. After reviewing the additive SQL, run
`mysql -u root -p shopdb_full < database/sql/002_admin_accounts.sql` from backend
(or choose shopdb for Lab). This creates one new table only, does not modify or
drop existing rows. Ensure the backend database connection is the intended
database; it needs SELECT and INSERT on the new table.
`php artisan marketsphere:admin admin.full@example.com` prompts interactively
for a password and confirmation. No fixed/default admin credentials exist.
Start the existing backend/frontend, choose Administrator in Sign in.
Run `python3 tests/manual/admin_isolation.py` from backend with Full test
accounts (or pass explicit account names). Run the existing auth isolation,
frontend tests and build as regression checks. Never commit passwords or
tokens. Do not run migrate:fresh.
