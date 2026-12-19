-- MarketSphere | DB102 Capstone
-- T01: Query Performance - BEFORE optimization
-- Shahd Daas
-- MySQL 8.0.46 | shared full-scale database (shopdb_full)
-- Reconstructed from the SQL and baseline outputs recorded during the session.
-- The workload was run separately from the SQL editor.
-- Run individual statements, not the entire script at once.
-- No data or schema changes are included. EXPLAIN ANALYZE executes the SELECT.

USE shopdb_full;

-- 1. Connection, database and configuration checks
SELECT USER(), CURRENT_USER(), @@version, DATABASE();

SHOW TABLES;

SELECT COUNT(*) FROM orders;
SELECT COUNT(*) FROM products;

SHOW GRANTS;

SHOW GLOBAL VARIABLES
WHERE Variable_name IN (
    'innodb_buffer_pool_size',
    'long_query_time',
    'performance_schema',
    'slow_query_log'
);

-- 2. Existing indexes (before optimization)
SELECT TABLE_NAME,
       INDEX_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = 'shopdb_full'
GROUP BY TABLE_NAME, INDEX_NAME
ORDER BY TABLE_NAME, INDEX_NAME;

-- 3. Check access to the statement digest table
SELECT COUNT(*)
FROM performance_schema.events_statements_summary_by_digest;

-- 4. Top 10 workload SELECT statements (digest analysis before)
-- Performance Schema counters are cumulative; use the captured baseline
-- outputs for the original measurements. Do not reset shared counters here.
SELECT COUNT_STAR AS exec_count,
       ROUND(SUM_TIMER_WAIT / 1000000000000, 4) AS total_sec,
       ROUND(AVG_TIMER_WAIT / 1000000000000, 4) AS avg_sec,
       SUM_ROWS_EXAMINED AS rows_examined,
       SUM_ROWS_SENT AS rows_sent,
       DIGEST_TEXT
FROM performance_schema.events_statements_summary_by_digest
WHERE SCHEMA_NAME = 'shopdb_full'
  AND DIGEST_TEXT LIKE 'SELECT /*+ MAX_EXECUTION_TIME%'
ORDER BY SUM_TIMER_WAIT DESC
LIMIT 10;

-- 5. Query efficiency before optimization
SELECT COUNT_STAR AS calls,
       SUM_ROWS_EXAMINED AS examined,
       SUM_ROWS_SENT AS sent,
       ROUND(SUM_ROWS_EXAMINED / NULLIF(SUM_ROWS_SENT, 0), 1) AS ratio,
       SUM_NO_INDEX_USED AS no_index,
       SUM_CREATED_TMP_TABLES AS tmp_tables,
       SUM_CREATED_TMP_DISK_TABLES AS disk_tmp,
       SUM_SORT_ROWS AS sorted_rows,
       DIGEST_TEXT
FROM performance_schema.events_statements_summary_by_digest
WHERE SCHEMA_NAME = 'shopdb_full'
  AND DIGEST_TEXT LIKE 'SELECT /*+ MAX_EXECUTION_TIME%'
ORDER BY SUM_TIMER_WAIT DESC
LIMIT 10;

-- 6. Sample parameters for the execution plans
SELECT id, session_id
FROM events
WHERE id = 1;

SELECT id, store_id, sku
FROM products
WHERE id = 1;

SELECT id, store_id, order_number
FROM orders
WHERE id = 1;

SELECT MAX(created_at) AS latest_order
FROM orders;

SELECT shipping_city
FROM orders
WHERE id = 1;

-- 7. Q1: events_for_session
-- Baseline: full table scan, no usable index, filesort.
EXPLAIN
SELECT id, event_type, product_id, occurred_at
FROM events
WHERE session_id = '0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

-- The original execution was interrupted near the 20-second limit.
EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       id, event_type, product_id, occurred_at
FROM events
WHERE session_id = '0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

SHOW WARNINGS;

-- 8. Q2: product_view_funnel
-- Baseline: full table scan, no usable index.
EXPLAIN
SELECT COUNT(DISTINCT session_id)
FROM events
WHERE product_id = 1
  AND event_type = 'product_view';

-- The original execution was interrupted near the 20-second limit.
EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       COUNT(DISTINCT session_id)
FROM events
WHERE product_id = 1
  AND event_type = 'product_view';

-- 9. Q3: events_by_type_store
-- Baseline: full table scan and temporary aggregation.
-- The date literal matches the recorded EXPLAIN sample.
EXPLAIN
SELECT event_type, COUNT(*)
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       event_type, COUNT(*)
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

-- 10. Q4: order_by_number
-- Attempted before the shared-server connection was lost (error 2013).
-- No completed execution plan was captured for this statement.
EXPLAIN
SELECT id, store_id, status, total, created_at
FROM orders
WHERE order_number = 'S032-00000001';

-- End of recorded shared-server baseline work.
-- Remaining plans and AFTER measurements are not included because they
-- have not been verified for this baseline session.
