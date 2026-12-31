-- MarketSphere | DB102 Capstone | T02 Index 6
-- Target: shopdb_full, MySQL 8.0
-- Run statements individually. Capture results before creating the index.
-- Coordinate DDL with teammates; do not rerun CREATE INDEX if already present.
-- Representative fixed parameters; original workload parameters not verified.
-- Baseline is incremental: Index 5 already exists.
-- Justification: equality on store_id and status, then date range/order.
-- Retain Index 5 for chronological queries without a status filter.
-- This is not a covering index for order_number and total.

USE shopdb_full;
SHOW INDEX FROM orders;

-- A. Before: record plan and actual timing (milliseconds).
EXPLAIN
SELECT id, order_number, total, created_at
FROM orders
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at
FROM orders
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

-- B. Create once; record DDL duration.
CREATE INDEX idx_orders_store_status_created
ON orders (store_id, status, created_at);

-- C. Verify.
SHOW INDEX FROM orders
WHERE Key_name = 'idx_orders_store_status_created';

-- D. After: same parameters, same projection and limit.
EXPLAIN
SELECT id, order_number, total, created_at
FROM orders
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at
FROM orders
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

-- E. Verify query results.
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at
FROM orders
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

-- F. Leftmost prefix demonstrations (optimizer may choose other indexes).
EXPLAIN SELECT COUNT(*) FROM orders WHERE store_id = 1;
EXPLAIN SELECT COUNT(*) FROM orders WHERE store_id = 1 AND status = 'paid';
EXPLAIN SELECT COUNT(*) FROM orders WHERE status = 'paid';
EXPLAIN SELECT COUNT(*) FROM orders WHERE created_at >= '2026-08-13';

-- Optional controlled comparison after creation: force Index 5 vs Index 6.
-- Run individually, repeat under similar cache/load conditions.
EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at
FROM orders FORCE INDEX (idx_orders_store_created)
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, total, created_at
FROM orders FORCE INDEX (idx_orders_store_status_created)
WHERE store_id = 1
  AND status = 'paid'
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
ORDER BY created_at DESC
LIMIT 50;

-- Evidence: chosen key, access type, estimated rows, actual iterator rows/loops,
-- root execution time, result count, DDL duration. Record timeouts as such.
-- No measured improvements claimed until the experiment is run.
