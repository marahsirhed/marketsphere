-- MarketSphere | DB102 Capstone | T02 Database Indexing
-- Step 03: events_by_type_store
-- Target: MySQL 8.0.46, shopdb_full
-- Execute sections individually. CREATE INDEX changes the shared database.
-- Coordinate with teammates and check disk space before index creation.
-- Baseline (Shahd): 2 executions, 2 timeouts, 60,165,970 rows examined.
-- Average attempted client latency: 18135.2 ms (not successful latency).
-- Average attempted server latency: 18971.1 ms.
-- Design: equality store_id, range occurred_at, covering event_type.
-- Compared with (store_id,event_type,occurred_at), this order prioritizes
-- the date range without requiring an event_type equality condition.
-- GROUP BY may still require temporary aggregation.

USE shopdb_full;

-- A. Verify current schema and indexes.
SHOW CREATE TABLE events;
SHOW INDEX FROM events;

-- B. Baseline plan. Save output before creating the index.
EXPLAIN
SELECT event_type, COUNT(*)
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

-- C. Create once only. Record DDL duration.
CREATE INDEX idx_events_store_occurred_type
ON events (store_id, occurred_at, event_type);

-- D. Verify index column order.
SHOW INDEX FROM events
WHERE Key_name = 'idx_events_store_occurred_type';

-- E. Optimized plan: look for range access and Using index.
EXPLAIN
SELECT event_type, COUNT(*)
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

-- F. Actual plan. Same sample and timeout hint as T01.
EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ event_type, COUNT(*)
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

-- G. Verify results and record duration.
SELECT /*+ MAX_EXECUTION_TIME(20000) */ event_type, COUNT(*) AS event_count
FROM events
WHERE store_id = 1
  AND occurred_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY event_type;

-- H. Final events index inventory.
SHOW INDEX FROM events;

-- Evidence to record: DDL duration, before/after access type, chosen key,
-- estimated rows, actual plan rows/time, result counts and temporary aggregation.
-- Actual improvement and workload timeout rate: pending measurement.
-- Optional rollback (only with team approval; do not run during experiment):
-- DROP INDEX idx_events_store_occurred_type ON events;
