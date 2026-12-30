-- MarketSphere | DB102 Capstone | T02 | Index 8
-- daily_revenue_platform: covering date-range index
-- Run sections individually; coordinate DDL with teammates.
-- Representative parameters: verify statuses and date against workload.
-- Keep identical parameters before and after; do not rerun CREATE blindly.
-- Baseline workload: 2 executions, 2702.1 ms mean client latency,
-- 12000050 total rows examined. Incremental baseline may differ.
USE shopdb_full;
SHOW CREATE TABLE orders;
SHOW INDEX FROM orders;
-- Check status definition and actual values before choosing parameters.
SHOW COLUMNS FROM orders LIKE 'status';
SELECT status, COUNT(*) AS n FROM orders GROUP BY status;

-- BEFORE: save EXPLAIN and EXPLAIN ANALYZE separately.
EXPLAIN
SELECT DATE(created_at) AS d,
       COUNT(*) AS orders,
       SUM(total) AS revenue
FROM orders
WHERE created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
  AND status IN ('paid', 'shipped', 'delivered')
GROUP BY d
ORDER BY d;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ DATE(created_at) AS d,
       COUNT(*) AS orders,
       SUM(total) AS revenue
FROM orders
WHERE created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
  AND status IN ('paid', 'shipped', 'delivered')
GROUP BY d
ORDER BY d;

-- CREATE: date range first; status and total cover filtering and aggregation.
-- status-first is an alternative to benchmark, not an additional permanent index.
CREATE INDEX idx_orders_created_status_total
ON orders (created_at, status, total);

SHOW INDEX FROM orders WHERE Key_name = 'idx_orders_created_status_total';

-- AFTER: same query and parameters; optimizer chooses access path.
EXPLAIN
SELECT DATE(created_at) AS d,
       COUNT(*) AS orders,
       SUM(total) AS revenue
FROM orders
WHERE created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
  AND status IN ('paid', 'shipped', 'delivered')
GROUP BY d
ORDER BY d;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ DATE(created_at) AS d,
       COUNT(*) AS orders,
       SUM(total) AS revenue
FROM orders
WHERE created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
  AND status IN ('paid', 'shipped', 'delivered')
GROUP BY d
ORDER BY d;

-- Verify actual results.
SELECT /*+ MAX_EXECUTION_TIME(20000) */ DATE(created_at) AS d,
       COUNT(*) AS orders,
       SUM(total) AS revenue
FROM orders
WHERE created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
  AND status IN ('paid', 'shipped', 'delivered')
GROUP BY d
ORDER BY d;

-- Record index creation duration, chosen key, access type, estimated rows,
-- actual scan rows/loops, root execution time, and returned daily totals.
-- GROUP BY DATE(created_at) may still need temporary aggregation/sorting.
-- Optional rollback, only if coordinated and index is not needed:
-- DROP INDEX idx_orders_created_status_total ON orders;
