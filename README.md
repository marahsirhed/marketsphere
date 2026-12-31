# MarketSphere

Multi-tenant eCommerce platform — DB102 Advanced Database Systems.

## Technology stack

- React and Vite
- Laravel 13 and PHP 8.3
- MySQL and Raw SQL
- Redis for carts, sessions and caching

## Implemented features

- Shopper registration, authentication and order history
- Store browsing, product search, filtering and pagination
- Redis shopping cart and transactional checkout
- Merchant product and stock management
- Store-specific sales dashboard
- Tenant isolation and role-based authorization
- Checkout idempotency and transaction rollback

The integrated marketplace was tested with both the course Lab
(shopdb) and Full (shopdb_full) databases.

## Local setup

Requirements: PHP 8.3, Composer, Node.js 22, npm, MySQL and Redis.
The course database must already be loaded.
Start MySQL and Redis before running the application.

### Service ports

These are the ports for the local development setup. Elasticsearch and Kibana
are bound to loopback by the supplied Docker Compose configuration.

| Component | Address | Purpose |
|---|---|---|
| Frontend (Vite) | `http://127.0.0.1:5173` | Shopper and merchant web app |
| Backend (Laravel) | `http://127.0.0.1:8000` | API server |
| Elasticsearch | `http://127.0.0.1:9200` | Search and product index |
| Kibana | `http://127.0.0.1:5601` | Administrative analytics UI |
| MySQL | `127.0.0.1:3307` | Windows-forwarded database port; match `DB_PORT` in `backend/.env` |
| Redis | `127.0.0.1:6379` | Cache, sessions and cart support |

Run each numbered setup section from the repository root,
unless a different working directory is explicitly stated.

### 1. Database

Choose either shopdb or shopdb_full.
Create the additional application accounts table once.

```bash
cd backend
mysql -u root -p shopdb_full < database/sql/001_accounts.sql
```

Use shopdb instead for Lab testing.

Configure a dedicated local MySQL user with the required
SELECT, INSERT and UPDATE permissions on the intended database.

Do not run migrate:fresh against the course database.

### 2. Backend setup

```bash
cd backend
composer install --no-scripts
test -f .env || cp .env.example .env
```

Configure DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env.

For Full testing, configure separate Redis namespaces:

```dotenv
DB_DATABASE=shopdb_full
REDIS_DB=2
REDIS_CACHE_DB=3
REDIS_PREFIX=marketsphere-full:
CACHE_PREFIX=marketsphere-full-cache:
SESSION_COOKIE=marketsphere_full_session
```

For a new installation only, generate the application key:

```bash
php artisan key:generate
```

Then run:

```bash
php artisan package:discover
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

### 3. Frontend setup

In another terminal:

```bash
cd frontend
npm ci

VITE_DATABASE_LABEL=full VITE_API_PROXY_TARGET=http://127.0.0.1:8000 npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Use VITE_DATABASE_LABEL=lab when the backend uses shopdb.

Open http://localhost:5173

### 4. Test accounts

From the backend directory, create a merchant:

```bash
php artisan marketsphere:merchant doyle-ltd-shop-2 merchant.test@example.com
```

Choose a local test password at the prompt.

Create a shopper through the frontend registration form.
Use the store slug doyle-ltd-shop-2 for both accounts.

Accounts and passwords must not be committed to Git.

### 5. Verify backend connectivity

```bash
curl -fsS http://127.0.0.1:8000/api/health
```

## Testing

Frontend:

```bash
cd frontend
npm test
npm run build
npm run test:demo
```

The integrated frontend passed 31 automated tests and the production build.
The separate demo behavior tests also pass.

Backend manual tests are in backend/tests/manual/.
Review their database target and test account configuration
before execution. Some legacy tests target Lab explicitly.

Demo mode is synthetic and is not evidence of live database behavior.

## Elasticsearch and Kibana

Elasticsearch provides opt-in product and store search; MySQL remains the
authoritative transactional database. Local setup, mappings, safe indexing,
synchronization and reconciliation behavior, Kibana dashboard import, and
verification instructions are in the
[Elasticsearch and Kibana guide](elasticsearch/README.md).

The guide covers the existing `marketsphere-full-products` and
`marketsphere-full-stores` indexes, two administrative catalog/tenant
dashboards, and the reproducible API benchmark. The benchmark compares
MySQL-configured and Elasticsearch-configured API processes; its actual
measurements and limitations are documented in the
[Checkpoint 6 summary](evidence/elasticsearch/06_performance_benchmarking/06_benchmark_summary.md).
Do not treat the Elasticsearch/Kibana analytics filters as access controls.

## Full database performance

Measured locally using live Laravel APIs:

| Operation | Average latency | P95 |
|---|---:|---:|
| Store directory | 10.88 ms | 15.65 ms |
| Store page API sequence | 24.38 ms | 31.57 ms |
| Product search | 18.70 ms | 30.77 ms |
| Merchant dashboard | 309.69 ms | 399.06 ms |

One successful checkout was measured at 31.97 ms.

Dashboard average latency improved from 1687.77 ms to 309.69 ms
after rewriting the latest-order query, with no additional index.

These are local sequential API measurements, not browser-render
times or guarantees under concurrent production load.

## Evidence and documentation

- [API documentation](backend/docs/API.md)
- [Full dashboard evidence](evidence/integration/full-dashboard/)
- [Full commerce tests](evidence/integration/full-commerce/)

Checkout creates a pending order and does not process real
electronic payments. Live administrator authentication and read-only
platform operations are supported. Store/account availability changes
and merchant-order management remain unsupported.

See the [Administrator setup guide](backend/docs/ADMIN.md).

## Course objectives

- [T01 Query Performance](T01_README.md)
- [T02 Indexing](indexing/README.md)
- [T04 Transactions](T04_Transactions_Recovery.sql)
- [T05 Concurrency](T05_README.md)
- [T06 Partitioning](partitioning/partition_01_DEPLOYMENT.md)
- [T06 Sharding Bonus](sharding/README.md) — optional
- [T07 Backup and Recovery](T07_README.md)
- [T08 Replication and HA](T08_README.md) — optional
- [T09 Operations and Alerts](T09_README.md)
- [Database schema](database/schema/schema.sql)
- [Entity Relationship Diagram](database/schema/ERD.md)

Team scripts and historical evidence are integrated in this branch.
Their original measurements were taken in the respective team
environments. Review and verify deployment prerequisites before
running any database-changing script.

Never commit local `.env` files, credentials, Redis tokens, database dumps,
`vendor`, or `node_modules`. Tracked environment templates and the
credential-free frontend demo-mode toggle are not local credential files.
