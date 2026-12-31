# MarketSphere — Elasticsearch and Kibana

## Overview

This module introduces Elasticsearch for product searching and Kibana for catalog and search-performance analytics within the MarketSphere DB102 capstone project.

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

Repeated runs safely replace documents with matching IDs. This is a full
upsert pass, not ongoing synchronization: products removed from MySQL are not
removed from Elasticsearch, and changes made while a run is in progress may
require another pass. Resolve mapping mismatches explicitly; the command will
not delete or recreate an index to resolve them.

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

There is not yet automatic synchronization. MySQL-backed validation protects
the current page's tenant/store scope and active status, but indexed matches
and totals can become stale after product changes until the indexing command
is rerun. Deeper pages fall back to MySQL instead of exceeding the
Elasticsearch result window. Text-query default ordering is intentionally
relevance-based; explicit `newest`, `price_asc`, and `price_desc` ordering is
preserved.

Actual requests, responses, fallback output, automated tests and reproduction
instructions are in
[`../evidence/elasticsearch/03_search_integration/`](../evidence/elasticsearch/03_search_integration/).
The live verification used
store `abbott-munoz-kids-190` (store 190, tenant 10), found product 59433 by
title, typo, exact SKU and partial SKU, and confirmed category/price filters,
sorting, pagination, inactive exclusion, and resistance to forged tenant/store
parameters. A separate process with an unreachable Elasticsearch URL
returned the same actual product via MySQL fallback. Formal search-performance
comparisons remain for Checkpoint 6.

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
fuzzy matching. As with Checkpoint 3, changes are not synchronized into the
index automatically; re-run the store and product indexing commands after
source changes.

The live marketplace offers a "This store / All stores" product-search scope.
The store directory has a debounced search field and paginates matching stores.
Ordinary browsing and the existing store-specific API remain on their prior
paths; a global product query returns the store summary needed by existing
product cards and uses the existing cart/store restrictions.

Automated coverage and reproducible commands are in
[`../evidence/elasticsearch/03_1_global_discovery/`](../evidence/elasticsearch/03_1_global_discovery/).
Live index creation and production-data verification are recorded separately
there; do not treat mocked tests as live Elasticsearch or MySQL evidence.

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

Checkpoint 1: Elasticsearch and Kibana environment setup verified.

Checkpoint 2: product mapping, Laravel bulk indexing and verification are
implemented.

Checkpoint 3: opt-in Elasticsearch shopper search with MySQL fallback,
authoritative result validation and tenant/store isolation is implemented.
Checkpoint 3.1: store indexing and global product/store discovery are
implemented. Product/store synchronization, formal performance benchmarking
and analytics dashboards remain future checkpoints.