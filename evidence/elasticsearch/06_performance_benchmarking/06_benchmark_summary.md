# Checkpoint 6 - Benchmark Summary

Captured UTC: 2026-12-31T14:35:28Z

## Method

Sequential GET requests; 5 warm-ups and 30 measured requests per engine/scenario; 8 timed scenarios; 30-second per-request timeout.
Warm-ups excluded from CSV statistics. Stopwatch covers the complete HTTP request and JSON response handling. Percentiles use nearest-rank: sorted successful latencies, rank = ceiling(p * n). Failed HTTP requests/timeouts are excluded from latency statistics and reported separately.
Latency samples are end-to-end API timings, not raw database or Elasticsearch query times. Explicit `price_asc` sorting is used for timed product searches; store-name search uses its existing API sort behavior. Search quality is measured separately with default ranking and no explicit product sort.

## Execution counts

- Measured requests: 480 total (240 MySQL-configured, 240 Elasticsearch-configured).
- MySQL-configured HTTP successes/failures: 240/0.
- Elasticsearch-configured HTTP successes/failures: 240/0; verified Elasticsearch requests: 240; MySQL fallbacks: 0.
- Additional quality requests: 18 (not included in measured latency CSVs).

## Scenario comparison

| ID | Scenario | MySQL median ms | MySQL P95 ms | ES-config median ms | Verified ES median ms | Speedup | Fallbacks |
|---|---|---:|---:|---:|---:|---:|---:|
| B01 | Exact product title | 412.88 | 579.435 | 361.864 | 361.864 | 1.141 | 0 |
| B02 | Partial product title | 337.152 | 440.451 | 261.608 | 261.608 | 1.289 | 0 |
| B03 | Misspelled product title | 343.12 | 508.608 | 279.145 | 279.145 | 1.229 | 0 |
| B04 | Exact SKU | 383.912 | 585.548 | 299.351 | 299.351 | 1.282 | 0 |
| B05 | Category and price filters | 513.709 | 644.799 | 466.254 | 466.254 | 1.102 | 0 |
| B06 | Store-specific product search | 329.629 | 509.253 | 285.618 | 285.618 | 1.154 | 0 |
| B07 | Global marketplace product search | 349.779 | 441.679 | 264.536 | 264.536 | 1.322 | 0 |
| B08 | Store-name search | 281.891 | 447.357 | 255.332 | 255.332 | 1.104 | 0 |

ES-config median includes successful HTTP responses even if the application logged a MySQL fallback. Verified ES median and speedup use only requests attributed to Elasticsearch; speedup is blank when any fallback prevents a valid per-scenario comparison. See the comparison CSV for full statistics and result counts.

## P95 target

- MySQL-configured measured P95 under 2 seconds in all scenarios with samples: True.
MySQL P95 coverage for all scenarios: True.
- Verified Elasticsearch measured P95 under 2 seconds in all scenarios with samples: True.
Verified Elasticsearch P95 coverage for all scenarios: True. A missing verified sample is not counted as meeting the target. Individual P95 values and coverage are in the comparison CSV.

## Search quality and limitations

Default-ranking output, first five identifiers/names, expected-result position, inactive SKU exclusion, and live store scope are recorded in `05_search_quality_comparison.txt`. MySQL substring matching and Elasticsearch fuzzy relevance are not identical algorithms; result differences are reported, not treated automatically as quality wins.
These are local sequential measurements on the recorded dataset and services. They are sensitive to OS/database/Elasticsearch caches, background activity, connection startup, and machine load. No concurrent or stress test was performed. Engine attribution uses the feature flag plus per-process Laravel fallback logs; any fallback is identified separately.

Reproduction: follow `README.md`; the script requires operator confirmation that the Laravel scheduler is paused and verifies that no `schedule:run`/`schedule:work` PHP process is active. It stops only the temporary PHP server processes it starts.
