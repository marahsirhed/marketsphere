# Checkpoint 6 — API Benchmarking and Search Quality

This evidence compares the existing MySQL search path with the existing
Elasticsearch path. It does not change application code, `.env`, indexes,
mappings, schema, or records.

## Requirements before running

1. Run from Windows PowerShell in this repository.
2. Ensure PHP 8.3 is available at `C:\php83\php.exe` (or pass `-PhpExe`).
3. Ensure Laravel, MySQL (`shopdb_full`), Redis, and the configured
   Elasticsearch product/store indexes are available.
4. Pause the Laravel scheduler temporarily. The script requires
   `-SchedulerPaused` and independently refuses to run if a PHP
   `artisan schedule:run` or `schedule:work` process is detected. It never
   terminates the scheduler.
5. Ensure ports `18111` and `18112` are unused, or pass other unused ports.

## Ports

These are the ports used by the recorded local setup. The benchmark requires
the backend dependencies; the existing Laravel, Vite, and Kibana interfaces
are not used by the timed requests.

| Service/process | Address | Notes |
|---|---|---|
| MySQL | `127.0.0.1:3307` | Windows-forwarded database port; match `DB_PORT` in the backend environment. |
| Redis | `127.0.0.1:6379` | Backend cache/session service. |
| Elasticsearch | `127.0.0.1:9200` | Existing product/store indexes. |
| Kibana | `127.0.0.1:5601` | Optional for this benchmark; not queried by the script. |
| Laravel development API | `127.0.0.1:8000` | Existing app endpoint; the benchmark starts separate temporary API processes. |
| Vite development server | `127.0.0.1:5173` | Frontend only; not required for API measurements. |
| Temporary MySQL-configured API | `127.0.0.1:18111` | Default `-MysqlPort`; this is not the MySQL database port. |
| Temporary Elasticsearch-configured API | `127.0.0.1:18112` | Default `-ElasticsearchPort`; this is not the Elasticsearch service port. |

The script checks its runtime database/index/feature-flag configuration using
read-only Laravel queries. It starts two temporary PHP built-in API processes,
with process-only `ELASTICSEARCH_SEARCH_ENABLED=false` and `true` overrides.
Both use the same configured database and Elasticsearch endpoint. Each server
uses an isolated temporary Laravel storage path and existing single-file log
channel; fallback messages are read from those temporary logs so an HTTP 200
returned through MySQL fallback is not counted as a successful Elasticsearch
request. `variables_order=EGPCS` is a process-only PHP override for Laravel to
see that storage-path environment variable; it is identical for both server
processes and does not change repository configuration. Temporary files are
removed after the server processes stop.

## Run

From the repository root:

```powershell
$env:Path = 'C:\php83;' + $env:Path
.\evidence\elasticsearch\06_performance_benchmarking\benchmark.ps1 -SchedulerPaused
```

Default execution performs 5 sequential warm-ups and 30 sequential measured
requests for each of the 8 scenarios and each engine. No requests are run
concurrently. The parameters can be changed without editing the script:

```powershell
.\evidence\elasticsearch\06_performance_benchmarking\benchmark.ps1 `
  -SchedulerPaused -WarmupRequests 5 -MeasuredRequests 30 `
  -MysqlPort 18111 -ElasticsearchPort 18112
```

The default fixtures were verified by read-only queries: product 59433,
`SKU-190-00001`, “Signature Silk Planter”, store 190 in tenant 10, and inactive
product 47, `SKU-001-00047`. Search-quality expectations were also checked:
product 749 is “Signature Silk Planter” for the partial-title query, and
product 32 is “Signature Linen Candle” in the global “Signature” query. If the
dataset changes, pass the matching
`ProductTitle`, `ProductSku`, `ProductId`, `PartialExpectedId`,
`GlobalExpectedId`, `GlobalExpectedName`, `StoreSlug`, `StoreId`, `TenantId`,
`StoreName`, `StoreSearchTerm`, `ProductCategory`, `MinimumPrice`,
`MaximumPrice`, `InactiveProductSku`, and `InactiveProductId` values.

## Scenarios and comparison

| ID | Scenario | Endpoint |
|---|---|---|
| B01 | Exact product title | `/api/search/products` |
| B02 | Partial product title | `/api/search/products` |
| B03 | Misspelled product title | `/api/search/products` |
| B04 | Exact SKU | `/api/search/products` |
| B05 | Category and price filters | `/api/search/products` |
| B06 | Store-specific product search | `/api/stores/{slug}/products` |
| B07 | Global marketplace product search | `/api/search/products` |
| B08 | Store-name search | `/api/search/stores` |

Product latency requests use the same explicit `price_asc` ordering and page
size. Search quality is checked separately with default ranking (no explicit
sort). Store-name search has no sort parameter in its existing endpoint.
Statistics exclude HTTP failures from successful-request latency samples;
the comparison CSV records failures, error rates, result counts, and
Elasticsearch fallback counts separately. P95 uses nearest-rank:
`ceil(0.95 × number of successful requests)`.

## Generated files

- `01_benchmark_environment.txt` — actual runtime versions, health, dataset
  counts, index parity, mapping field types, and the fixture values.
- `02_mysql_results.csv` — actual per-request MySQL-configured measurements.
- `03_elasticsearch_results.csv` — actual per-request Elasticsearch-configured
  measurements, including engine attribution and fallback detection.
- `04_performance_comparison.csv` — scenario-level latency, failure, error-rate,
  returned-count, P95-target, fallback, and speedup statistics.
- `05_search_quality_comparison.txt` — default-ranking results, first five
  identifiers/names, expected-result positions, inactive-product exclusion,
  and store-scope evidence.
- `06_benchmark_summary.md` — generated run summary and methodology.

No credentials are written to these files. Each temporary API process is
stopped at script exit; only those process IDs are stopped. The scheduler is
not stopped or restarted by the script.
