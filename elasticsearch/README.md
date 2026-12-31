# MarketSphere — Elasticsearch and Kibana

## Overview

This module documents the opt-in Elasticsearch search integration, catalog and
multi-tenant Kibana dashboards, and measured API comparison for the MarketSphere
DB102 capstone project. MySQL remains authoritative for transactional data.

MySQL remains the authoritative database for transactional operations.

## Environment

- Elasticsearch 8.17.0
- Kibana 8.17.0
- Docker Compose
- Single-node Elasticsearch cluster
- Persistent Docker volumes
- Authentication enabled
- Localhost-only port bindings

## Installation

From the elasticsearch directory, copy the environment template:

```bash
cp .env.example .env
```

Configure strong values for ELASTIC_PASSWORD and KIBANA_PASSWORD in the local .env file.

Start Elasticsearch:

```bash
docker compose up -d elasticsearch
```

Wait for Elasticsearch to finish initializing.

Configure the Kibana system account:

```bash
docker compose exec elasticsearch bin/elasticsearch-reset-password -u kibana_system -i
```

Enter the password configured as KIBANA_PASSWORD.

Start Kibana:

```bash
docker compose up -d kibana
```

## Service endpoints

- Elasticsearch: http://localhost:9200
- Kibana: http://localhost:5601

Log into Kibana using the elastic administrator account.

## Verification

```bash
docker compose ps
curl -u elastic "http://localhost:9200/_cluster/health?pretty"
docker stats --no-stream marketsphere-elasticsearch marketsphere-kibana
```

The initial environment verification produced a GREEN cluster status with one node, 31 active shards and zero unassigned shards.

## Product mapping and indexing

The version-controlled mapping is in `product-mapping.json`. The index name is
`marketsphere-full-products`; it uses one primary shard and zero replicas for
the current single-node cluster. The mapping explicitly covers the columns in
the MySQL `products` table: `id`, `tenant_id`, `store_id`, `sku`, `title`,
`category`, `price`, `stock_qty`, `is_active` and `created_at`.

MySQL's unsigned ID columns use Elasticsearch `unsigned_long`, preserving
their full numeric ranges. `title` is analyzed text with an exact-value
subfield, `sku` and `category` are keywords, `price` is a two-decimal
`scaled_float`, stock is an integer, active status is boolean, and creation
time is a date. Tenant and store IDs therefore support exact term filters.
Dynamic fields are disabled (`strict`) so accidental fields cannot enter
product documents.

When reusing an index, Laravel compares the complete mapping independent of
JSON object key order and keeps array/list order significant. Elasticsearch
returns `scaled_float.scaling_factor` as a floating-point number, so that
numeric setting is compared by value (`100` and `100.0` are equivalent);
other field definitions and scalar types remain strict.

### Configure Laravel

From the repository root, create the backend's local environment file:

```powershell
if (-not (Test-Path backend\.env)) {
  Copy-Item backend\.env.example backend\.env
}
```

Edit `backend\.env` locally. Set `DB_DATABASE=shopdb_full` and the valid
read-only-capable MySQL connection details for your environment. Set
`ELASTICSEARCH_USERNAME` to `elastic` and `ELASTICSEARCH_PASSWORD` to the
password configured in the local `elasticsearch\.env`. Never put credentials
in source code, terminal commands, React settings, or evidence. The index,
service URL, request timeout and default batch size can be configured with
`ELASTICSEARCH_PRODUCT_INDEX`, `ELASTICSEARCH_URL`, `ELASTICSEARCH_TIMEOUT`
and `ELASTICSEARCH_PRODUCT_BATCH_SIZE`.

### Run the initial import

From the repository root:

```powershell
## Optional, if PHP 8.3 is installed at C:\php83
$env:Path = 'C:\php83;' + $env:Path
Set-Location backend
php artisan config:clear
php artisan marketsphere:search-index
```

Run `php artisan`, not `artisan` by itself: PowerShell does not execute the
current-directory Artisan file as a command, and Laravel requires PHP to run it.

The default batch size is 500 products. Override it when needed:

```powershell
php artisan marketsphere:search-index --batch-size=250
```

The command reads the existing MySQL `products` columns in ascending primary
key order, creates the index if it is absent, and validates the mapping and
shard/replica settings before using an existing index. It writes documents
through the Elasticsearch Bulk API with the MySQL primary key as `_id`.
Individual Bulk API failures are reported and cause a nonzero command exit.
The command does not write to MySQL, delete an Elasticsearch index, or
automatically rebuild an index.

Repeated runs safely replace documents with matching IDs. This indexing
command is a full upsert pass, not the ongoing synchronization mechanism:
products removed while it runs may require reconciliation, and changes made
during a run may require another pass. Direct synchronization and periodic
reconciliation are documented in Checkpoint 4. Resolve mapping mismatches
explicitly; the command will not delete or recreate an index to resolve them.

### Checkpoint 2 verified results

On 2026-12-30, the live MySQL `shopdb_full.products` count was 60,001 before
and after indexing. The final captured 500-row run processed all 60,001
products in 6.32 seconds with zero failed documents; a further refreshed
Elasticsearch count was also 60,001. The user-reported 5.96-second run is
preserved separately with its provenance in
`evidence/elasticsearch/02_product_indexing/23_user_reported_import_result.txt`.
Other captured runs and their full output are in the same evidence directory.

Verification compared all 180 tenant totals, 200 store totals and 200
tenant/store pairs (each grouped total sums to 60,001), with no count
mismatches. It checked 11 fields for three sample products and confirmed exact
tenant 1 and tenant 1/store 1 filters return 2,619 and 2,543 products,
respectively. The index was GREEN with one node, one primary shard, zero
replicas and no unassigned shards. Its measured primary store size after the
final run was 12,418,262 bytes. One point-in-time Docker sample reported
Elasticsearch at 1.212 GiB / 1.5 GiB (1.32% CPU) and Kibana at 582.4 MiB /
1 GiB (91.96% CPU); CPU percentages are instantaneous and resource figures
vary by host and timing. Index storage can also vary after repeated upserts
as Elasticsearch merges segments.

The initial mapping-validation false mismatch was caused by PHP strict
comparison treating the JSON integer `100` and Elasticsearch's returned
float `100.0` for `price.scaling_factor` as different. The validator already
compared the correct `mappings` object and sorted associative keys. It now
recursively sorts associative keys, preserves list order and other scalar
types, and normalizes only numeric `scaled_float.scaling_factor` values for
comparison. Changed field definitions and incompatible values still fail
validation.

### Verify imported data

Run these PowerShell examples from the repository root. `Get-Credential`
prompts securely; do not paste the password into a command.

```powershell
$esCredential = Get-Credential -UserName elastic
Invoke-RestMethod -Method Post `
  -Uri 'http://localhost:9200/marketsphere-full-products/_refresh' `
  -Credential $esCredential
$esCount = (Invoke-RestMethod `
  -Uri 'http://localhost:9200/marketsphere-full-products/_count' `
  -Credential $esCredential).count
$esCount
```

Compare that count with MySQL:

```powershell
mysql -h 127.0.0.1 -u marketsphere_dev -p shopdb_full `
  -e 'SELECT COUNT(*) AS products FROM products;'
```

The MySQL client prompts for the password. For a stable parity check, pause
product writes while comparing the counts.

Inspect the actual mapping and a document (replace `PRODUCT_ID` with a MySQL
product ID):

```powershell
Invoke-RestMethod `
  -Uri 'http://localhost:9200/marketsphere-full-products/_mapping' `
  -Credential $esCredential
Invoke-RestMethod `
  -Uri 'http://localhost:9200/marketsphere-full-products/_doc/PRODUCT_ID' `
  -Credential $esCredential
```

Read the same row from MySQL and compare its indexed fields with `_source`:

```powershell
mysql -h 127.0.0.1 -u marketsphere_dev -p shopdb_full `
  -e 'SELECT id, tenant_id, store_id, sku, title, category, price, stock_qty, is_active, created_at FROM products WHERE id = PRODUCT_ID;'
```

Test mandatory tenant/store exact-match filters (replace the IDs with a real
tenant/store pair):

```powershell
$tenantId = 1
$storeId = 1
$filterQuery = @{
  size = 10
  query = @{
    bool = @{
      filter = @(
        @{ term = @{ tenant_id = $tenantId } }
        @{ term = @{ store_id = $storeId } }
      )
    }
  }
} | ConvertTo-Json -Depth 8
$filtered = Invoke-RestMethod -Method Post `
  -Uri 'http://localhost:9200/marketsphere-full-products/_search' `
  -Credential $esCredential -ContentType 'application/json' -Body $filterQuery
$filtered.hits.hits | ForEach-Object { $_._source.tenant_id; $_._source.store_id }
```

Compare grouped counts using MySQL:

```powershell
mysql -h 127.0.0.1 -u marketsphere_dev -p shopdb_full `
  -e 'SELECT tenant_id, store_id, COUNT(*) AS products FROM products GROUP BY tenant_id, store_id ORDER BY tenant_id, store_id;'
```

and a nested Elasticsearch aggregation:

```powershell
$groupQuery = @{
  size = 0
  aggs = @{
    by_tenant = @{
      terms = @{ field = 'tenant_id'; size = 1000 }
      aggs = @{
        by_store = @{ terms = @{ field = 'store_id'; size = 1000 } }
      }
    }
  }
} | ConvertTo-Json -Depth 8
Invoke-RestMethod -Method Post `
  -Uri 'http://localhost:9200/marketsphere-full-products/_search' `
  -Credential $esCredential -ContentType 'application/json' -Body $groupQuery
```

Index size and cluster health are available from
`GET /marketsphere-full-products/_stats/store` and `GET /_cluster/health`;
Docker memory/CPU can be sampled with:

```powershell
docker stats --no-stream marketsphere-elasticsearch marketsphere-kibana
```

Expected results are one indexed document per MySQL product, matching
tenant/store values, successful filter isolation, and a GREEN single-node
cluster. The exact counts and resource measurements depend on the local data
and Docker host; do not treat the checked-in baseline snapshot as a live
indexing result.

### Troubleshooting

- **401/403 from Elasticsearch:** confirm the local Laravel username/password,
  then run `php artisan config:clear`; never print either value while debugging.
- **Connection refused:** start the Elasticsearch service with
  `docker compose up -d elasticsearch` from `elasticsearch\`.
- **Missing Composer dependencies or PHP version error:** run `composer install`
  from `backend\` with PHP 8.3 or newer, as required by `composer.json`.
- **Database connection or missing table:** confirm `DB_DATABASE`,
  `DB_HOST`, `DB_PORT` and the local MySQL account, then run the command again.
- **Mapping mismatch:** inspect the live mapping and the versioned JSON file.
  The importer intentionally stops instead of mutating an existing index.
- **Bulk item failures:** inspect the reported document ID and error type,
  correct the source/configuration issue, and rerun; successful documents are
  safe to upsert again.

## Checkpoint 3 — shopper search integration

The existing `GET /api/stores/{slug}/products` endpoint can use Elasticsearch
for non-empty text searches. The opt-in
`ELASTICSEARCH_SEARCH_ENABLED` feature flag defaults to `false`; set it to
`true` in the Laravel process/environment to enable search. Search requests
have independent connect/request timeouts and respect
`ELASTICSEARCH_SEARCH_MAX_RESULT_WINDOW` (default 10,000). The API uses MySQL
for ordinary browsing without a search term and as a fallback for disabled,
unavailable, timed-out, invalid, or out-of-window Elasticsearch searches.

Search supports fuzzy title matches, exact and substring SKU matches,
category/price filters, the existing explicit sort modes, relevance ordering
when a text search has no explicit sort, pagination and exact indexed hit
totals. Every query applies server-resolved tenant/store and active-status
filters. Hits are then revalidated and hydrated from MySQL before being
returned. Client-supplied tenant/store IDs do not change the resolved scope.
The frontend's existing `category_id` parameter is supported alongside
`category`.

The API uses MySQL-backed validation to protect the current page's
tenant/store scope and active status. Product changes are synchronized after
commit and periodic reconciliation repairs stale or missing documents; totals
can still be briefly stale between a source change and synchronization.
Deeper pages fall back to MySQL instead of exceeding the Elasticsearch result
window. Text-query default ordering is intentionally relevance-based;
explicit `newest`, `price_asc`, and `price_desc` ordering is preserved.

Actual requests, responses, fallback output, automated tests and reproduction
instructions are in
[`../evidence/elasticsearch/03_search_integration/`](../evidence/elasticsearch/03_search_integration/).
The live verification used
store `abbott-munoz-kids-190` (store 190, tenant 10), found product 59433 by
title, typo, exact SKU and partial SKU, and confirmed category/price filters,
sorting, pagination, inactive exclusion, and resistance to forged tenant/store
parameters. A separate process with an unreachable Elasticsearch URL
returned the same actual product via MySQL fallback. Checkpoint 4 below adds
ongoing after-commit synchronization and periodic reconciliation.

## Checkpoint 3.1 — global discovery

The store directory now has a separate Elasticsearch index named
`marketsphere-full-stores`, defined in `store-mapping.json`. It indexes only
the public store-directory fields (`id`, `name`, `slug`, `currency`, and
`created_at`) plus `tenant_id` for internal record integrity. Search responses
are hydrated from MySQL and omit the tenant identifier. The existing public
store directory exposes all stores and the schema has no visibility column, so
global discovery follows that same current public-store rule.

Create and populate the store index from the backend directory:

```powershell
Set-Location backend
php artisan marketsphere:store-index --batch-size=100
```

The command creates the index if missing, otherwise strictly validates the
mapping and shard/replica settings, then upserts each MySQL store using its
primary key as the deterministic Elasticsearch document ID. Re-running it is
safe and does not create duplicate documents. It never deletes or recreates an
index and does not synchronize removals or later changes automatically.

`ELASTICSEARCH_STORE_INDEX` and `ELASTICSEARCH_STORE_BATCH_SIZE` configure the
index name and batch size. `ELASTICSEARCH_SEARCH_ENABLED` controls both
Elasticsearch shopper search and global discovery; it remains opt-in by
default. Search timeouts and the maximum result window use the existing
`ELASTICSEARCH_SEARCH_TIMEOUT`,
`ELASTICSEARCH_SEARCH_CONNECT_TIMEOUT`, and
`ELASTICSEARCH_SEARCH_MAX_RESULT_WINDOW` settings.

The global APIs are:

```text
GET /api/search/products?q=lamp&page=1&per_page=20
GET /api/search/stores?q=north&page=1&per_page=20
```

Global product search uses fuzzy title matches, exact and substring SKU
matches, relevance scoring, optional category and price filters, and bounded
pagination. Store search uses fuzzy store-name matching. Both preserve the
existing `data`, `page`, `per_page`, and `total` response shape. MySQL remains
authoritative: product results are restricted to active records and current
product/store rows, and store results are checked against current store rows.
Changed or missing indexed match fields trigger the MySQL fallback. If search
is disabled, Elasticsearch is unavailable/invalid, or a request exceeds the
configured result window, the relevant MySQL `LIKE` implementation is used.
The MySQL fallback is substring-based and cannot reproduce Elasticsearch
fuzzy matching. Product and store writes that use the existing synchronization
paths are indexed after commit; see Checkpoint 4 for the remaining write-path
and race limitations.

The live marketplace offers a "This store / All stores" product-search scope.
The store directory has a debounced search field and paginates matching stores.
Ordinary browsing and the existing store-specific API remain on their prior
paths; a global product query returns the store summary needed by existing
product cards and uses the existing cart/store restrictions.

Automated coverage and reproducible commands are in
[`../evidence/elasticsearch/03_1_global_discovery/`](../evidence/elasticsearch/03_1_global_discovery/).
Live index creation and production-data verification are recorded separately
there; do not treat mocked tests as live Elasticsearch or MySQL evidence.

## Checkpoint 4 — synchronization and reconciliation

Initial product indexing includes every product, including inactive records;
inactive documents retain `is_active=false` and shopper search excludes them.
Direct product changes and successful checkout stock changes synchronize after
the MySQL transaction commits. A missing MySQL product is removed from the
index. Elasticsearch failures are logged and do not roll back an already
committed MySQL write. `ELASTICSEARCH_SYNC_ENABLED` controls synchronization
independently of the search feature flag.

The scheduled `marketsphere:search-reconcile --batch-size=500` command runs
every 15 minutes when Laravel's scheduler is active. Reconciliation uses
`Cache::lock` on the configured Redis cache store with a 900-second command
lock; scheduler overlap protection is 30 minutes. The verified production
dry-run completed in 5.96 seconds without writes or deletions. The former
2,923 obsolete candidates were inactive products, not deleted records. After
eligibility was corrected, all 60,001 MySQL products matched Elasticsearch
and the read-only dry-run found zero obsolete candidates.

Isolated SQLite and temporary-index tests also verified creation, updates,
activation/deactivation, after-commit stock changes, rollback, failure
handling, missing/stale/deleted document reconciliation, idempotency, and
tenant/store/active filters. These are isolated integration tests, not a
production write reconciliation. Full production reconciliation writes were
not run. The existing application has no store mutation endpoints, so store
mutation synchronization could not be exercised through an application API.

Direct synchronization and reconciliation are not version-serialized. An
older in-flight deterministic-ID write can temporarily replace newer indexed
fields; a later synchronization or reconciliation converges the index. Strict
stale-write prevention would require versioning or an outbox.

Checkpoint 4 evidence and reproduction instructions:
[`../evidence/elasticsearch/04_synchronization/`](../evidence/elasticsearch/04_synchronization/).
The isolated regression run recorded 38 backend tests and 181 assertions
(zero failures or skips), 31 frontend tests, and a successful production
build. The full backend test database was forced to in-memory SQLite and did
not use `shopdb_full`.

## Checkpoint 5 — Kibana dashboards

The `MarketSphere Products` data view uses
`marketsphere-full-products` without a time field. The verified index mapping
supports aggregations on product, tenant, store, category, price, stock,
active-status and creation-time fields. The dashboards are intended for
authorized administrative analytics; dashboard controls are not tenant
security boundaries.

Two dashboards load from live Elasticsearch data:

- [MarketSphere — Product Catalog Analytics](http://localhost:5601/app/dashboards#/view/marketsphere-product-catalog-analytics)
- [MarketSphere — Multi-Tenant Analytics](http://localhost:5601/app/dashboards#/view/marketsphere-multi-tenant-analytics)

The captured live values were 60,001 products, 57,078 active, 2,923 inactive,
average price 37.594, total stock 22,031,620 and 4,726 out-of-stock products.
The multi-tenant dashboard showed 180 tenants and 200 stores. MySQL parity was
verified; Elasticsearch cardinality aggregations are approximate, while the
authoritative MySQL distinct counts are exact. Tenant and store controls
updated the dashboard counts when selected. The current saved visualizations
are Kibana classic visualization objects (16 panels across the dashboards),
not Lens visualizations.

Import the saved objects in Kibana 8.17.0 using **Stack Management → Saved
Objects → Import**, select
[`kibana/marketsphere-dashboards.ndjson`](kibana/marketsphere-dashboards.ndjson),
and enable overwrite only when intentionally replacing these objects. The
export contains both dashboards, all 16 referenced visualizations, and the
data view. Dashboard and export verification are recorded in
[`../evidence/elasticsearch/05_kibana_dashboards/`](../evidence/elasticsearch/05_kibana_dashboards/).
No search-performance or synchronization-monitoring dashboard was created.

## Checkpoint 6 — API benchmark and search quality

The reproducible sequential benchmark is
[`../evidence/elasticsearch/06_performance_benchmarking/benchmark.ps1`](../evidence/elasticsearch/06_performance_benchmarking/benchmark.ps1).
It starts two temporary Laravel processes with process-only feature-flag
overrides, uses the same MySQL database and API parameters, verifies
Elasticsearch attribution from the fallback logs, and stops only the
temporary processes it started. Pause the scheduler before running it; the
script requires `-SchedulerPaused` and independently refuses to run while a
Laravel scheduler process is active. It performs no concurrent or stress
testing and does not modify `.env`, indexes, mappings, schema, or records.

The captured run used PHP 8.3.38, Laravel, MySQL `shopdb_full`, Redis and
Elasticsearch 8.17.0 with 60,001 products. For each of eight scenarios and
each engine it ran five warm-ups followed by 30 sequential measured requests:
480 measured requests total, all successful, with zero verified Elasticsearch
fallbacks. P95 uses nearest-rank (`ceil(0.95 × n)`) over successful requests.
The table gives measured API medians/P95 and median speedup; detailed
per-request data and result counts are in the evidence directory.

| Scenario | MySQL median / P95 ms | Elasticsearch median / P95 ms | Speedup |
|---|---:|---:|---:|
| Exact title | 412.880 / 579.435 | 361.864 / 608.149 | 1.141× |
| Partial title | 337.152 / 440.451 | 261.608 / 428.075 | 1.289× |
| Misspelled title | 343.120 / 508.608 | 279.145 / 442.793 | 1.229× |
| Exact SKU | 383.912 / 585.548 | 299.351 / 609.763 | 1.282× |
| Category and price filters | 513.709 / 644.799 | 466.254 / 692.206 | 1.102× |
| Store-specific product search | 329.629 / 509.253 | 285.618 / 484.106 | 1.154× |
| Global product search | 349.779 / 441.679 | 264.536 / 462.145 | 1.322× |
| Store-name search | 281.891 / 447.357 | 255.332 / 360.458 | 1.104× |

Elasticsearch had lower median latency in all eight captured scenarios; the
observed reductions were 9.24%–24.37%. All measured P95 values were below the
2-second project target. Elasticsearch P95 was nevertheless higher than
MySQL's in four scenarios (exact title, exact SKU, filters, and global
product search). The measured gains are local sequential API results, not a
production-load guarantee.

Search quality was checked separately using default relevance ordering. Both
engines found the exact-title and SKU fixtures and matched the category/price,
store-specific, global-search, and store-name checks. MySQL `LIKE` returned no
misspelled-title match while Elasticsearch fuzzy matching returned the
expected product. Elasticsearch also returned more partial/exact-title hits;
this is an algorithm difference, not by itself proof of higher quality.
Both engines excluded the tested inactive product and preserved the verified
store/tenant scope.

See the
[benchmark run instructions](../evidence/elasticsearch/06_performance_benchmarking/README.md),
[comparison CSV](../evidence/elasticsearch/06_performance_benchmarking/04_performance_comparison.csv),
[search-quality results](../evidence/elasticsearch/06_performance_benchmarking/05_search_quality_comparison.txt),
and [summary](../evidence/elasticsearch/06_performance_benchmarking/06_benchmark_summary.md).

## Stop services

```bash
docker compose stop
```

## Restart services

```bash
docker compose start
```

## Security

Actual credentials must never be committed to GitHub.

This configuration is intended for local development and academic demonstration. HTTP TLS is disabled, and services are bound to localhost. Production deployment requires additional security configuration.

## Evidence

Environment verification results are stored in:

`evidence/elasticsearch/01_environment/`

Checkpoint 2 product-indexing evidence is stored in:

`evidence/elasticsearch/02_product_indexing/`

## Implementation status

Checkpoints 1–6 are documented and have captured verification evidence in the
linked directories. Measurements describe the recorded local run and should
be repeated for a different dataset or deployment environment.
