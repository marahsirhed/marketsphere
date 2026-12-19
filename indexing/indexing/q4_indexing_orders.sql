-- MarketSphere | DB102 Capstone | T02 Indexing
-- Index 4: order_by_number
-- Target: MySQL 8.0.46, shopdb_full
-- Run sections individually. Coordinate DDL with teammates.
-- Baseline workload: 11 executions, 0 timeouts, 66,000,000 rows
-- examined, 11 rows sent, client average 2479.8 ms.
-- Shahd's original EXPLAIN was not captured due to connection loss.
-- Justification: equality lookup on order_number; a narrow nonunique
-- index avoids full scans without imposing an unverified uniqueness rule.
-- This is not a covering index; matching table rows must be retrieved.

USE shopdb_full;

-- A. Verify schema and existing indexes. Stop if equivalent index exists.
SHOW CREATE TABLE orders;
SHOW INDEX FROM orders;

-- B. Capture baseline plans before creating the index.
EXPLAIN
SELECT id, store_id, status, total, created_at
FROM orders WHERE order_number = 'S032-00000001';

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       id, store_id, status, total, created_at
FROM orders WHERE order_number = 'S032-00000001';

-- C. Create once; record duration. DDL commits implicitly.
CREATE INDEX idx_orders_order_number ON orders (order_number);

-- D. Verify index.
SHOW INDEX FROM orders WHERE Key_name = 'idx_orders_order_number';

-- E. Capture optimized estimated plan.
EXPLAIN
SELECT id, store_id, status, total, created_at
FROM orders WHERE order_number = 'S032-00000001';

-- F. Capture optimized actual plan.
EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       id, store_id, status, total, created_at
FROM orders WHERE order_number = 'S032-00000001';

-- G. Verify query result and record duration.
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       id, store_id, status, total, created_at
FROM orders WHERE order_number = 'S032-00000001';

-- Record measured results separately; expected access is ref, not ALL.
-- Optional rollback ONLY if agreed with team:
-- DROP INDEX idx_orders_order_number ON orders;
