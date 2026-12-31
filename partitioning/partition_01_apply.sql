-- MarketSphere DB102 T06 | P01 deployment candidate | MySQL 8.0
-- Apply to an EXISTING local database (events), not a laboratory copy.
-- Select the schema with mysql --database=<database>.
-- IMPORTANT: backup and stop app writes before running. DDL rebuilds the
-- table, can lock it, needs disk space, and cannot be undone via ROLLBACK.
-- Explicit opt-in required: SET @p01_accept_composite_pk = 1;
-- This relaxes uniqueness of id alone. AUTO_INCREMENT remains, but the
-- database permits the same id at different timestamps.
-- Abort if application/ORM requires id-only uniqueness or foreign keys.
-- Do not run mysql with --force. No database or data is dropped.

SELECT DATABASE() AS target_schema, @@hostname AS server, @@version AS mysql_version;
SHOW CREATE TABLE events;
SHOW INDEX FROM events;

-- The helper routine exists only to enforce preconditions before DDL.
-- Its unique name is reserved for this migration. It is removed on success.
DROP PROCEDURE IF EXISTS marketsphere_p01_apply_range;
DELIMITER $$
CREATE PROCEDURE marketsphere_p01_apply_range()
BEGIN
    DECLARE v_n INT DEFAULT 0;
    DECLARE v_pk VARCHAR(255);
    IF COALESCE(@p01_accept_composite_pk,0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Explicit composite-PK approval required';
    END IF;
    IF DATABASE() IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Select the intended local database';
    END IF;
    SELECT COUNT(*) INTO v_n
      FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
        AND TABLE_TYPE='BASE TABLE' AND ENGINE='InnoDB';
    IF v_n<>1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Expected an InnoDB events table';
    END IF;
    SELECT COUNT(*) INTO v_n FROM information_schema.PARTITIONS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
        AND PARTITION_NAME IS NOT NULL;
    IF v_n<>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Events is already partitioned; inspect existing design';
    END IF;
    SELECT COUNT(*) INTO v_n FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
        AND ((COLUMN_NAME='occurred_at' AND DATA_TYPE='datetime' AND IS_NULLABLE='NO')
          OR (COLUMN_NAME='id' AND DATA_TYPE='bigint' AND IS_NULLABLE='NO'
              AND EXTRA LIKE '%auto_increment%'));
    IF v_n<>2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected occurred_at/id definitions';
    END IF;
    SELECT COUNT(*) INTO v_n FROM information_schema.KEY_COLUMN_USAGE
      WHERE REFERENCED_TABLE_NAME IS NOT NULL AND
       ((TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events')
       OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='events'));
    IF v_n<>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Foreign key dependency blocks InnoDB partitioning';
    END IF;
    SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) INTO v_pk
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events' AND INDEX_NAME='PRIMARY';
    IF v_pk IS NULL OR v_pk<>'id' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Expected current primary key (id)';
    END IF;
    SELECT COUNT(*) INTO v_n FROM (
      SELECT INDEX_NAME FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
        AND NON_UNIQUE=0 AND INDEX_NAME<>'PRIMARY'
      GROUP BY INDEX_NAME
      HAVING SUM(CASE WHEN COLUMN_NAME='occurred_at' AND SUB_PART IS NULL THEN 1 ELSE 0 END)=0
    ) AS incompatible_unique_keys;
    IF v_n<>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Another unique index lacks occurred_at';
    END IF;
    SELECT COUNT(*) INTO v_n FROM (
       SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
       FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events' AND IS_VISIBLE='YES'
       GROUP BY INDEX_NAME,NON_UNIQUE
    ) AS i
    WHERE (INDEX_NAME='idx_events_session_occurred' AND NON_UNIQUE=1 AND cols='session_id,occurred_at')
       OR (INDEX_NAME='idx_events_product_type_session' AND NON_UNIQUE=1 AND cols='product_id,event_type,session_id')
       OR (INDEX_NAME='idx_events_store_occurred_type' AND NON_UNIQUE=1 AND cols='store_id,occurred_at,event_type');
    IF v_n<>3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Apply T02 event indexes before P01';
    END IF;

    -- One ALTER statement; no intermediate unpartitioned composite-PK rebuild.
    ALTER TABLE events
        DROP PRIMARY KEY,
        ADD PRIMARY KEY (id, occurred_at)
        PARTITION BY RANGE COLUMNS (occurred_at) (
            PARTITION p_history VALUES LESS THAN ('2024-09-01'),
            PARTITION p2024_09 VALUES LESS THAN ('2024-10-01'),
            PARTITION p2024_10 VALUES LESS THAN ('2024-11-01'),
            PARTITION p2024_11 VALUES LESS THAN ('2024-12-01'),
            PARTITION p2024_12 VALUES LESS THAN ('2025-01-01'),
            PARTITION p2025_01 VALUES LESS THAN ('2025-02-01'),
            PARTITION p2025_02 VALUES LESS THAN ('2025-03-01'),
            PARTITION p2025_03 VALUES LESS THAN ('2025-04-01'),
            PARTITION p2025_04 VALUES LESS THAN ('2025-05-01'),
            PARTITION p2025_05 VALUES LESS THAN ('2025-06-01'),
            PARTITION p2025_06 VALUES LESS THAN ('2025-07-01'),
            PARTITION p2025_07 VALUES LESS THAN ('2025-08-01'),
            PARTITION p2025_08 VALUES LESS THAN ('2025-09-01'),
            PARTITION p2025_09 VALUES LESS THAN ('2025-10-01'),
            PARTITION p2025_10 VALUES LESS THAN ('2025-11-01'),
            PARTITION p2025_11 VALUES LESS THAN ('2025-12-01'),
            PARTITION p2025_12 VALUES LESS THAN ('2026-01-01'),
            PARTITION p2026_01 VALUES LESS THAN ('2026-02-01'),
            PARTITION p2026_02 VALUES LESS THAN ('2026-03-01'),
            PARTITION p2026_03 VALUES LESS THAN ('2026-04-01'),
            PARTITION p2026_04 VALUES LESS THAN ('2026-05-01'),
            PARTITION p2026_05 VALUES LESS THAN ('2026-06-01'),
            PARTITION p2026_06 VALUES LESS THAN ('2026-07-01'),
            PARTITION p2026_07 VALUES LESS THAN ('2026-08-01'),
            PARTITION p2026_08 VALUES LESS THAN ('2026-09-01'),
            PARTITION p2026_09 VALUES LESS THAN ('2026-10-01'),
            PARTITION p_future VALUES LESS THAN (MAXVALUE)
        );

END$$
DELIMITER ;
CALL marketsphere_p01_apply_range();
DROP PROCEDURE marketsphere_p01_apply_range;

ANALYZE TABLE events;
SET SESSION information_schema_stats_expiry=0;
SHOW CREATE TABLE events;
SHOW INDEX FROM events;
SELECT PARTITION_ORDINAL_POSITION, PARTITION_NAME, PARTITION_METHOD,
       PARTITION_EXPRESSION, PARTITION_DESCRIPTION, TABLE_ROWS AS estimated_rows,
       ROUND(DATA_LENGTH/1048576,2) AS data_mib,
       ROUND(INDEX_LENGTH/1048576,2) AS index_mib
FROM information_schema.PARTITIONS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events'
ORDER BY PARTITION_ORDINAL_POSITION;
SELECT COUNT(PARTITION_NAME) AS total_partitions
FROM information_schema.PARTITIONS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='events';

-- Rollback requires a reviewed recovery plan and another expensive rebuild.
-- If no writes took place, the pre-migration backup is the safest recovery.
-- Never blindly restore over post-migration writes.
-- To reverse without restoring, first verify there are no duplicate IDs,
-- then (only after explicit approval):
-- ALTER TABLE events REMOVE PARTITIONING;
-- ALTER TABLE events DROP PRIMARY KEY, ADD PRIMARY KEY(id);
