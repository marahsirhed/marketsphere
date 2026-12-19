-- MarketSphere | DB102 Capstone
-- T02: Database Indexing - Experiment 01
-- Target: shopdb_full, MySQL 8.0.46
-- Run sections individually; do not rerun CREATE INDEX if already applied.
-- Coordinate with teammates before DDL on the shared database.
USE shopdb_full;

-- 1. Verify schema and current indexes.
SHOW CREATE TABLE events;
SHOW INDEX FROM events;

-- 2. BEFORE: capture estimated execution plan.
-- T01 baseline: 12/12 timeouts, 341090117 total rows examined.
EXPLAIN
SELECT id, event_type, product_id, occurred_at
FROM events
WHERE session_id = '0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

-- 3. Equality first, sort last. Avoid full scan and filesort.
CREATE INDEX idx_events_session_occurred
ON events (session_id, occurred_at);

-- 4. Verify index column order.
SHOW INDEX FROM events
WHERE Key_name = 'idx_events_session_occurred';

-- 5. AFTER: same query and parameters.
EXPLAIN
SELECT id, event_type, product_id, occurred_at
FROM events
WHERE session_id = '0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */
       id, event_type, product_id, occurred_at
FROM events
WHERE session_id = '0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

-- 6. Record measured results in evidence/indexing/.
-- Access type: pending
-- Selected index: pending
-- Actual rows and time: pending
-- Rollback only if explicitly needed and coordinated:
-- DROP INDEX idx_events_session_occurred ON events;
