# Checkpoint 3 — Elasticsearch Search API Integration

## Implementation

`GET /api/stores/{slug}/products` keeps its existing response structure and
uses the existing trusted MySQL store lookup to resolve `tenant_id` and
`store_id`. Product browsing without a non-empty `q` remains on MySQL.

When `ELASTICSEARCH_SEARCH_ENABLED=true`, a text search uses the existing
Elasticsearch product index. Every search includes exact `tenant_id`,
`store_id`, and `is_active=true` filters. The endpoint supports fuzzy title
matching, boosted exact SKU matches, substring SKU wildcard matching, exact
category filtering, price ranges, explicit `newest`/`price_asc`/`price_desc`
sorts, relevance sorting when a text query has no explicit sort, pagination,
and exact Elasticsearch hit totals.

The existing MySQL implementation is the fallback when search is disabled,
Elasticsearch is unavailable or times out, the response is invalid, the
Elasticsearch page would exceed the configured result window, or returned
hits do not pass MySQL validation. Search hits are reloaded from MySQL with
the resolved tenant/store and active-status constraints, and returned fields
come from MySQL. Fallback logs include only a reason or exception class, not
the search phrase or credentials.

The frontend sends `category_id`; the endpoint now accepts it as an alias for
the existing `category` parameter. If both are supplied with conflicting
values, it returns 422. Client-supplied `tenant_id` and `store_id` are ignored.

## Configuration

The Laravel environment template documents:

- `ELASTICSEARCH_SEARCH_ENABLED` (default `false`)
- `ELASTICSEARCH_SEARCH_TIMEOUT` (default 3 seconds)
- `ELASTICSEARCH_SEARCH_CONNECT_TIMEOUT` (default 1 second)
- `ELASTICSEARCH_SEARCH_MAX_RESULT_WINDOW` (default 10,000)

Existing Elasticsearch endpoint and credentials remain server-side in
`backend/.env`. Do not overwrite or commit `.env` files. Enable the flag in
the Laravel process/environment to use Elasticsearch; disabling the flag
restores MySQL search without changing the API contract.

## Reproduction

From a PowerShell terminal, run the Laravel server in one window. This
process-only setting does not edit `.env`:

```powershell
Set-Location backend
$env:Path = 'C:\php83;' + $env:Path
$env:ELASTICSEARCH_SEARCH_ENABLED = 'true'
php artisan serve --host=127.0.0.1 --port=8000
```

In another window, run the evidence script:

```powershell
Set-Location evidence\elasticsearch\03_search_integration
.\reproduce.ps1 -BaseUrl http://127.0.0.1:8000
```

It calls the live store and product API, asserts the search behavior, and
captures request/response JSON and a summary in this directory. The checked-in
capture was made against the actual `shopdb_full` database and Elasticsearch
index; the script defaults to that sampled store/product. Update its
parameters if the local dataset changes.

To exercise an unavailable Elasticsearch fallback without changing `.env`,
start a separate Laravel process with a deliberately unreachable local URL:

```powershell
Set-Location backend
$env:Path = 'C:\php83;' + $env:Path
$env:ELASTICSEARCH_SEARCH_ENABLED = 'true'
$env:ELASTICSEARCH_URL = 'http://127.0.0.1:1'
$env:ELASTICSEARCH_SEARCH_TIMEOUT = '2'
$env:ELASTICSEARCH_SEARCH_CONNECT_TIMEOUT = '1'
php artisan serve --host=127.0.0.1 --port=8001
```

Then issue a search against that process and verify the MySQL-backed response:

```powershell
Invoke-RestMethod `
  -Uri 'http://127.0.0.1:8001/api/stores/abbott-munoz-kids-190/products?q=Signature%20Silk%20Planter'
```

The failed connection is logged as a fallback event using the exception
class only. Do not inspect or print credentials while troubleshooting.

## Actual verification

The sampled live store was `abbott-munoz-kids-190` (store 190, tenant 10).
MySQL returned 63 active products for its empty-query browse. Product
59433 (`SKU-190-00001`, “Signature Silk Planter”, price `20.39`) was found by
title, a misspelling, exact SKU, and partial SKU. Category and price filters,
explicit ascending-price sort, pagination, no-result behavior, inactive
product exclusion, and forged tenant/store query parameters were exercised
against the running API. The separate unreachable-ES process returned the
same product through MySQL fallback.

The live requests and full responses are in
`03_live_api_requests_responses.json`; assertion summary is in
`04_live_api_assertions.txt`; automated test output is in
`05_automated_test_results.txt`; the unavailable-ES API fallback response and
safe fallback log entry are in `06_mysql_fallback_response.json` and
`07_mysql_fallback_log.txt`.

The final automated runs passed **20 backend PHPUnit tests / 94 assertions**
and **30 frontend Vitest tests**. The frontend suite was run without changing
frontend files. On this Windows PHP install, PHPUnit was invoked directly
with the bundled SQLite extensions; the temporary test-only application key
was set only in the test process because the unrelated root-route example
test requires one:

```powershell
Set-Location backend
$env:Path = 'C:\php83;' + $env:Path
$env:APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
php -d extension=php_sqlite3.dll -d extension=php_pdo_sqlite.dll `
  vendor\phpunit\phpunit\phpunit
Remove-Item Env:APP_KEY

Set-Location ..\frontend
npm test
```

## Limitations

There is not yet automatic MySQL-to-Elasticsearch synchronization. MySQL
validates every returned hit's current scope and active status and supplies
the response fields, but the Elasticsearch result set/total can be stale if
products are added, renamed, repriced, recategorized, deactivated, or deleted
after the last indexing pass. Re-run the existing indexing command after
catalog changes until synchronization is implemented in a later checkpoint.

Elasticsearch's default 10,000-result window is respected. Deeper pages use
the existing MySQL path rather than risking an Elasticsearch error. Leading
and trailing wildcard SKU matching preserves the prior substring behavior
but may be more expensive than exact SKU lookup; formal performance
comparisons belong to Checkpoint 6.

No frontend code, MySQL data/schema, existing index, or Docker volume was
changed for this checkpoint.
