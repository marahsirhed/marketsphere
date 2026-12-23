-- MarketSphere | P01 evidence | run BEFORE and AFTER on same selected schema
-- mysql --database=shopdb_full --table < partition_01_evidence.sql
-- No data mutation; ANALYZE refreshes optimizer statistics.
-- Full counts and benchmarks can take several minutes on full dataset.
-- For valid before/after comparisons: freeze writes, same parameters, same
-- server configuration, same indexes, no competing load, record both logs.
SELECT NOW() AS captured_at, DATABASE() AS schema_name,
       @@hostname AS server, @@version AS mysql_version,
       @@GLOBAL.innodb_buffer_pool_size AS buffer_pool_bytes,
       @@GLOBAL.log_bin AS binary_logging;
SHOW CREATE TABLE events;
SHOW INDEX FROM events;
ANALYZE TABLE events;
SET SESSION information_schema_stats_expiry=0;
SELECT COUNT(*) AS exact_rows, COUNT(DISTINCT id) AS distinct_ids,
       MIN(id) AS min_id, MAX(id) AS max_id,
       MIN(occurred_at) AS earliest, MAX(occurred_at) AS latest
FROM events;
SELECT DATE_FORMAT(occurred_at,'%Y-%m') AS event_month,
       COUNT(*) AS exact_rows FROM events GROUP BY event_month ORDER BY event_month;
SELECT TABLE_NAME, TABLE_ROWS AS estimated_rows,
       ROUND(DATA_LENGTH/1048576,2) AS data_mib,
       ROUND(INDEX_LENGTH/1048576,2) AS index_mib,
       ROUND((DATA_LENGTH+INDEX_LENGTH)/1048576,2) AS total_mib
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events';
SELECT COUNT(PARTITION_NAME) AS total_partitions
FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events';
SELECT PARTITION_NAME,PARTITION_METHOD,PARTITION_EXPRESSION,PARTITION_DESCRIPTION,
       TABLE_ROWS AS estimated_rows
FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
ORDER BY PARTITION_ORDINAL_POSITION;

-- One plan, one measured execution, one result per workload.
-- The historical B07 four-row variant is included for comparison with CSV.
-- The optional inclusive session test at the end corrects that upper boundary.
-- B01: Store activity, 31 days
SELECT 'B01 EXPLAIN' AS benchmark;
EXPLAIN SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-13' AND occurred_at < '2026-09-13'
GROUP BY event_type;
SELECT 'B01 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-13' AND occurred_at < '2026-09-13'
GROUP BY event_type;
SELECT 'B01 result' AS benchmark;
SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-13' AND occurred_at < '2026-09-13'
GROUP BY event_type;

-- B02: Store activity, one day
SELECT 'B02 EXPLAIN' AS benchmark;
EXPLAIN SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;
SELECT 'B02 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;
SELECT 'B02 result' AS benchmark;
SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;

-- B03: Store activity, six months
SELECT 'B03 EXPLAIN' AS benchmark;
EXPLAIN SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-03-01' AND occurred_at < '2026-09-01'
GROUP BY event_type;
SELECT 'B03 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-03-01' AND occurred_at < '2026-09-01'
GROUP BY event_type;
SELECT 'B03 result' AS benchmark;
SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE store_id=1 AND occurred_at >= '2026-03-01' AND occurred_at < '2026-09-01'
GROUP BY event_type;

-- B04: Daily analytics, all stores
SELECT 'B04 EXPLAIN' AS benchmark;
EXPLAIN SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;
SELECT 'B04 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;
SELECT 'B04 result' AS benchmark;
SELECT event_type, COUNT(*) AS total_events
FROM events
WHERE occurred_at >= '2026-08-25' AND occurred_at < '2026-08-26'
GROUP BY event_type;

-- B05: Session timeline, no date
SELECT 'B05 EXPLAIN' AS benchmark;
EXPLAIN SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;
SELECT 'B05 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;
SELECT 'B05 result' AS benchmark;
SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e'
ORDER BY occurred_at;

-- B06: Unique product views, no date
SELECT 'B06 EXPLAIN' AS benchmark;
EXPLAIN SELECT COUNT(DISTINCT session_id) AS unique_views
FROM events
WHERE product_id=1 AND event_type='product_view'
;
SELECT 'B06 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT COUNT(DISTINCT session_id) AS unique_views
FROM events
WHERE product_id=1 AND event_type='product_view'
;
SELECT 'B06 result' AS benchmark;
SELECT COUNT(DISTINCT session_id) AS unique_views
FROM events
WHERE product_id=1 AND event_type='product_view'
;

-- B07: Date-filtered session, historical exclusive upper bound
-- Historical benchmark returned four of five events. The earlier lower
-- bound is reconstructed from MIN; the original upper bound excluded MAX.
SELECT MIN(occurred_at),MAX(occurred_at) INTO @b07_start,@b07_end
FROM events WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e';
SELECT @b07_start AS start_inclusive,@b07_end AS end_exclusive;
SELECT 'B07 EXPLAIN' AS benchmark;
EXPLAIN SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e' AND occurred_at >= @b07_start AND occurred_at < @b07_end
ORDER BY occurred_at;
SELECT 'B07 EXPLAIN ANALYZE' AS benchmark;
EXPLAIN ANALYZE SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e' AND occurred_at >= @b07_start AND occurred_at < @b07_end
ORDER BY occurred_at;
SELECT 'B07 result' AS benchmark;
SELECT id,event_type,product_id,occurred_at
FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e' AND occurred_at >= @b07_start AND occurred_at < @b07_end
ORDER BY occurred_at;


-- Optional corrected B07 (includes the fifth event on original snapshot).
SELECT id,event_type,product_id,occurred_at FROM events
WHERE session_id='0d95edfdd5c4361d0fecd2383ee2587e'
  AND occurred_at BETWEEN @b07_start AND @b07_end
ORDER BY occurred_at;
-- Fixed historical query dates/product/session ID may not have records on
-- a different generated snapshot. Report counts and choose identical
-- populated values BEFORE both executions if the data differs.
