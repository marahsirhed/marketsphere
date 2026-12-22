# MarketSphere — T01 Query Performance (Shahd Daas)

## Scope and method

Local MySQL 8.0.46 on Ubuntu 24.04 / WSL. Full dataset: 200 stores, 6,000,000 orders and 44,000,003 events during the final comparison. The generated dataset had 43,999,992 events; an earlier mixed workload inserted 11 events. The final before/after workload was read-only, with the same 20 eligible query shapes, 4 threads, seed 42, and 120-second requested duration. The runner waits for outstanding work to finish, so actual wall times differ. The eight indexes supplied by Marah (T02) were applied locally: five on orders in 244.3811 s, three on events in 1314.3436 s. No application rows were modified by the final comparison.

The initial shared-server baseline was separate and is not used for the local before/after numerical comparison. MySQL was restarted after the first local run, which lost its digest counters; the final baseline was rerun with an open WSL shell and recorded before adding the indexes.

## Workload result

| Metric | Before | After |
|---|---:|---:|
| Statements | 281 | 35,614 |
| Actual wall time (s, displayed by runner) | 128 | 123 |
| Statements/s (calculated) | 2.20 | 289.54 |
| Timeouts | 9 | 0 |
| Other errors | 0 | 0 |

Throughput increased approximately 132 times on this measured workload. The query mix and counts actually executed varied with runtime and query cost, so compare averages or per-execution row counts, not raw cumulative totals. The test is not a controlled cold-cache experiment or a guarantee of identical future timings.

## Ten slowest baseline digests

Ranked by total server statement time from performance_schema.events_statements_summary_by_digest. The baseline digest file contains complete normalized SQL for all ten.

| Rank | Query | Before calls | Before total s | Before rows examined | After calls | After total s | After rows examined |
|---:|---|---:|---:|---:|---:|---:|
| 1 | order_by_number | 24 | 163.4344 | 144,000,000 | 1,918 | 1.0944 | 1,918 |
| 2 | events_for_session | 7 | 142.3276 | 90,142,105 | 1,056 | 1.3020 | 4,758 |
| 3 | recent_orders_store | 24 | 55.5858 | 3,739,861 | 2,891 | 11.0481 | 77,925 |
| 4 | store_orders_by_status | 15 | 40.8904 | 2,912,840 | 1,629 | 2.9113 | 74,426 |
| 5 | product_view_funnel | 2 | 40.0199 | 26,247,242 | 312 | 0.9903 | 79,526 |
| 6 | store_dashboard_kpis | 13 | 20.9330 | 1,911,495 | 1,283 | 30.9215 | 6,040,948 |
| 7 | order_search_by_city | 5 | 18.3163 | 1,316,469 | 672 | 7.8265 | 28,597 |
| 8 | top_products_store | 6 | 7.8448 | 391,175 | 653 | 121.3908 | 21,869,950 |
| 9 | customer_search_lastname | 9 | 1.3067 | 34,292 | 1,027 | 23.1745 | 3,209,813 |
| 10 | order_items_for_order | 34 | 0.2257 | 152 | 4,646 | 7.5342 | 22,266 |

## Server averages and examined rows per execution

Calculated from the totals above (including timed-out baseline attempts for Q02 and Q05; their averages are attempted latency, not successful completion latency).

| Query | Before avg ms | After avg ms | Before rows/call | After rows/call |
|---|---:|---:|---:|---:|
| order_by_number | 6,809.767 | 0.571 | 6,000,000.00 | 1.00 |
| events_for_session | 20,332.514 | 1.233 | 12,877,443.57 | 4.51 |
| recent_orders_store | 2,316.075 | 3.822 | 155,827.54 | 26.95 |
| store_orders_by_status | 2,726.027 | 1.787 | 194,189.33 | 45.69 |
| product_view_funnel | 20,009.950 | 3.174 | 13,123,621.00 | 254.89 |
| store_dashboard_kpis | 1,610.231 | 24.101 | 147,038.08 | 4,708.46 |
| order_search_by_city | 3,663.260 | 11.647 | 263,293.80 | 42.56 |
| top_products_store | 1,307.467 | 185.897 | 65,195.83 | 33,491.50 |
| customer_search_lastname | 145.189 | 22.565 | 3,810.22 | 3,125.43 |
| order_items_for_order | 6.638 | 1.622 | 4.47 | 4.79 |

## Fixed-parameter EXPLAIN ANALYZE

Run T01_Explain_Top10.sql before and after applying the team indexes. These times are the final actual time of the root plan node, in milliseconds, not the concurrent workload averages. Both runs used order ID 2, order number S001-00000001, city East Danielmouth, session 0d95edfdd5c4361d0fecd2383ee2587e, customer surname prefix Gil%, store 1, product 1, delivered status and a 30-day window ending 2026-09-13.

| Query | Before ms | After ms | Baseline cause | Observed after plan |
|---|---:|---:|---|---|
| order_by_number | 3972 | 0.17 | Full scan of 6M orders; no order_number index | idx_orders_order_number |
| events_for_session | 49081 | 0.0818 | Full event scan and filesort; all baseline workload calls timed out | idx_events_session_occurred |
| recent_orders_store | 8059 | 13.8 | Store-only index scanned many rows and sorted by date | idx_orders_store_created |
| store_orders_by_status | 2699 | 20.7 | Store-only index, residual status/date filtering and filesort | idx_orders_store_status_created |
| product_view_funnel | 50719 | 336 | Full events scan and distinct aggregation; both baseline workload calls timed out | idx_events_product_type_session (covering) |
| store_dashboard_kpis | 5238 | 491 | Store-only index scanned 719,310 rows to filter the date range | idx_orders_store_created |
| order_search_by_city | 2571 | 58.8 | Store-only index, city filter and filesort | idx_orders_store_city_created |
| top_products_store | 4991 | 1769 | Wide order scan plus joins, temporary aggregation and sorting | idx_orders_store_created (covering orders range); aggregation remains |
| customer_search_lastname | 581 | 563 | Store prefix of email index, last_name residual filter | Existing uq_customers_store_email; no new index |
| order_items_for_order | 1.11 | 0.901 | Already efficient: order foreign-key index and product primary-key join | Existing fk_items_order and products.PRIMARY |

The two largest changes were the full scans for order number and event session, replaced by selective index lookups. Q08 still performs joins and aggregation. Q09 and Q10 have no newly targeted indexes; their single-run timing differences are not proof of an optimization. In the concurrent workload, customer_order_history increased from 1.7 ms to 3.3 ms client average; differing execution counts, parameters and cache conditions make this a candidate for further controlled diagnosis, not evidence that an index should be dropped.

## Reproduce

Use the same MySQL instance and keep the WSL terminal open. Workload command from the capstone directory:

```bash
.venv/bin/python workload/run_workload.py --target full --threads 4 --duration 120 --seed 42 --only order_by_id,order_items_for_order,payments_for_order,store_by_slug,product_by_sku,customer_by_email,customer_order_history,order_by_number,recent_orders_store,store_orders_by_status,order_search_by_city,customer_search_lastname,store_dashboard_kpis,top_products_store,daily_revenue_platform,refunds_report,events_for_session,events_by_type_store,product_view_funnel,abandoned_checkouts
```

Retrieve digest metrics (local root password entered at the prompt):

```sql
SELECT COUNT_STAR AS exec_count,
       ROUND(SUM_TIMER_WAIT/1e12,4) AS total_sec,
       ROUND(AVG_TIMER_WAIT/1e12,4) AS avg_sec,
       SUM_ROWS_EXAMINED AS rows_examined, SUM_ROWS_SENT AS rows_sent,
       DIGEST_TEXT
FROM performance_schema.events_statements_summary_by_digest
WHERE SCHEMA_NAME='shopdb_full'
  AND DIGEST_TEXT LIKE 'SELECT /*+ MAX_EXECUTION_TIME%'
ORDER BY SUM_TIMER_WAIT DESC LIMIT 20;
```

Preserve the before counters before resetting them. On the local test instance only, use TRUNCATE TABLE performance_schema.events_statements_summary_by_digest to reset statement telemetry before the after workload; it does not delete application rows. Run the fixed-parameter plans separately from the workload counters. For an already indexed database, do not drop team indexes just to rerun the baseline; use an independent unindexed copy if necessary.

Evidence: T01_Digests_Before.txt, T01_Digests_After.txt, T01_Explain_Before.txt, T01_Explain_After.txt, and workload/build screenshots. T02 index definitions and storage/write-cost analysis are maintained by the team member responsible for indexing.
