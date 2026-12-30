-- MarketSphere | DB102 Capstone | T02 Index 7
-- MySQL 8.0 | shopdb_full | order_search_by_city
-- Run statements individually. Coordinate DDL with teammates.
-- Incremental baseline: indexes 1-6 already installed.
-- Equality columns first, then date for backward ordered scan.
-- Non-covering: order_number and total require table-row lookups.
USE shopdb_full;
SHOW CREATE TABLE orders;
SHOW INDEX FROM orders;

-- A. Choose a real city for store 1; preferably >= 50 orders.
SELECT shipping_city, COUNT(*) AS order_count
FROM orders WHERE store_id = 1 AND shipping_city IS NOT NULL
GROUP BY shipping_city ORDER BY order_count DESC LIMIT 10;
-- New Stevenport is the city with highest number of orders for store 1. Use this city for the benchmark.
-- same verified city before running any benchmark. Keep limit fixed.

-- B. BEFORE: capture estimated and actual execution plans.
EXPLAIN
SELECT id, order_number, total, created_at FROM orders
WHERE store_id = 1 AND shipping_city = 'New Stevenport'
ORDER BY created_at DESC LIMIT 50;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at FROM orders
WHERE store_id = 1 AND shipping_city = 'New Stevenport'
ORDER BY created_at DESC LIMIT 50;

-- C. Create only once, after checking existing indexes and disk space.
CREATE INDEX idx_orders_store_city_created
ON orders (store_id, shipping_city, created_at);
-- Record DDL duration.

-- D. Verify column order.
SHOW INDEX FROM orders WHERE Key_name = 'idx_orders_store_city_created';

-- E. AFTER: identical query and parameters.
EXPLAIN
SELECT id, order_number, total, created_at FROM orders
WHERE store_id = 1 AND shipping_city = 'New Stevenport'
ORDER BY created_at DESC LIMIT 50;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at FROM orders
WHERE store_id = 1 AND shipping_city = 'New Stevenport'
ORDER BY created_at DESC LIMIT 50;

-- F. Verify result and record client duration.
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at FROM orders
WHERE store_id = 1 AND shipping_city = 'New Stevenport'
ORDER BY created_at DESC LIMIT 50;

-- Expected: targeted store/city lookup, backward scan, no filesort.
-- Actual optimizer choice and timings must be recorded, not assumed.
-- Compare repeated runs under similar cache/load conditions.
-- Baseline workload: 6 executions, 1599.8 ms average client latency,
-- 5510.6 ms p95, 1282889 total rows examined. Not the incremental baseline.
-- Rollback only if coordinated and needed; verify FK-supporting indexes first:
-- DROP INDEX idx_orders_store_city_created ON orders;
