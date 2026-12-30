-- MarketSphere | T05 Concurrency Control
-- Reproducible local test on isolated data, MySQL 8.0.46.
-- Run as local root. No credentials are stored in this file.
-- Source: team T05 plan, adapted to avoid modifying shopdb or shopdb_full.
-- Run setup once. Run demonstration commands manually in separate sessions.

CREATE DATABASE IF NOT EXISTS shopdb_t05_test;
CREATE TABLE IF NOT EXISTS shopdb_t05_test.products LIKE shopdb.products;
INSERT IGNORE INTO shopdb_t05_test.products
SELECT * FROM shopdb.products WHERE id IN (1,2,3);

USE shopdb_t05_test;

-- Stored procedure: fixed order, atomic stock updates, bounded retry.
DELIMITER $$
CREATE PROCEDURE IF NOT EXISTS shopdb_t05_test.safe_update_stock_v2(
    IN p_id1 BIGINT, IN p_qty1 INT,
    IN p_id2 BIGINT, IN p_qty2 INT
)
BEGIN
    DECLARE retry_count INT DEFAULT 0;
    DECLARE max_retries INT DEFAULT 3;
    DECLARE done BOOLEAN DEFAULT FALSE;

    -- Fixed lock order: الـ ID الأصغر أول
    IF p_id1 > p_id2 THEN
        SET @tmp_id = p_id1; SET p_id1 = p_id2; SET p_id2 = @tmp_id;
        SET @tmp_q = p_qty1; SET p_qty1 = p_qty2; SET p_qty2 = @tmp_q;
    END IF;

    WHILE NOT done AND retry_count < max_retries DO
        BEGIN
            DECLARE EXIT HANDLER FOR 1213, 1205
            BEGIN
                ROLLBACK;
                SET retry_count = retry_count + 1;
                DO SLEEP(0.05 * retry_count);
            END;

            START TRANSACTION;

            UPDATE shopdb_t05_test.products SET stock_qty = stock_qty - p_qty1
            WHERE id = p_id1 AND stock_qty >= p_qty1;

            IF ROW_COUNT() = 0 THEN
                ROLLBACK;
                SET done = TRUE;
                SELECT 'INSUFFICIENT_STOCK_PRODUCT_1' AS result;
            ELSE
                UPDATE shopdb_t05_test.products SET stock_qty = stock_qty - p_qty2
                WHERE id = p_id2 AND stock_qty >= p_qty2;

                IF ROW_COUNT() = 0 THEN
                    ROLLBACK;
                    SET done = TRUE;
                    SELECT 'INSUFFICIENT_STOCK_PRODUCT_2' AS result;
                ELSE
                    COMMIT;
                    SET done = TRUE;
                    SELECT 'SUCCESS' AS result, retry_count AS retries;
                END IF;
            END IF;
        END;
    END WHILE;

    IF NOT done THEN
        SELECT 'FAILED_AFTER_RETRIES' AS result, retry_count AS retries;
    END IF;
END$$
DELIMITER ;

-- MANUAL DEMONSTRATIONS (do not run all commands in one session).
-- Use shopdb_t05_test in both MySQL sessions.
--
-- 1. Reproduce deadlock:
-- A: START TRANSACTION;
-- A: UPDATE products SET stock_qty=stock_qty-1 WHERE id=1;
-- B: START TRANSACTION;
-- B: UPDATE products SET stock_qty=stock_qty-1 WHERE id=2;
-- A: UPDATE products SET stock_qty=stock_qty-1 WHERE id=2;
-- B: UPDATE products SET stock_qty=stock_qty-1 WHERE id=1;
-- Expect a 1213 deadlock error in one session. ROLLBACK in both.
-- Monitor: SHOW ENGINE INNODB STATUS\G
--
-- 2. Fixed lock order:
-- A: START TRANSACTION;
-- A: UPDATE products SET stock_qty=stock_qty-1 WHERE id=1;
-- A: UPDATE products SET stock_qty=stock_qty-1 WHERE id=2;
-- B: START TRANSACTION;
-- B: UPDATE products SET stock_qty=stock_qty-1 WHERE id=1;
-- A: ROLLBACK; (release promptly before B times out)
-- B: UPDATE products SET stock_qty=stock_qty-1 WHERE id=2;
-- B: ROLLBACK;
-- Keep business transactions short: prepare input outside the transaction;
-- perform only necessary writes inside, then commit or roll back promptly.
--
-- 3. Retry procedure example (commits only in test database):
-- CALL shopdb_t05_test.safe_update_stock_v2(2,5,1,3);
-- SELECT id, stock_qty FROM shopdb_t05_test.products WHERE id IN (1,2);
-- T05_Concurrency_Benchmark.py also verifies retries under contention.
--
-- 4. Runbook: session A locks a test row without modifying it:
-- A: START TRANSACTION;
-- A: SELECT id,stock_qty FROM products WHERE id=1 FOR UPDATE;
-- B: SET SESSION innodb_lock_wait_timeout=300;
-- B: START TRANSACTION;
-- B: SELECT id,stock_qty FROM products WHERE id=1 FOR UPDATE;
-- C: monitoring queries, then ROLLBACK both A and B.
-- SELECT waiting_pid,blocking_pid,locked_table,wait_age,waiting_query
-- FROM sys.innodb_lock_waits;
-- SELECT trx_id,trx_state,trx_started,trx_rows_locked,trx_query
-- FROM information_schema.innodb_trx;
-- SELECT ENGINE_TRANSACTION_ID,OBJECT_NAME,LOCK_TYPE,LOCK_MODE,
--        LOCK_STATUS,LOCK_DATA
-- FROM performance_schema.data_locks WHERE OBJECT_SCHEMA='shopdb_t05_test';
-- SHOW ENGINE INNODB STATUS\G
-- SELECT ID,USER,HOST,DB,COMMAND,TIME,STATE,INFO
-- FROM information_schema.PROCESSLIST WHERE DB='shopdb_t05_test';
-- PROCESSLIST is an additional diagnostic query, not a timed experiment.
-- Prefer rollback by the transaction owner; do not kill unrelated sessions.
--
-- 5. Hot store and hot product (read-only, original data):
-- SELECT store_id,COUNT(*) AS order_count,
--   ROUND(COUNT(*)*100.0/(SELECT COUNT(*) FROM shopdb_full.orders),2) AS pct
-- FROM shopdb_full.orders GROUP BY store_id ORDER BY order_count DESC LIMIT 5;
-- SELECT oi.product_id,p.title,SUM(oi.quantity) AS total_sold
-- FROM shopdb.order_items oi JOIN shopdb.orders o ON o.id=oi.order_id
-- JOIN shopdb.products p ON p.id=oi.product_id
-- WHERE o.store_id=1 GROUP BY oi.product_id,p.title
-- ORDER BY total_sold DESC LIMIT 1;
--
-- 6. Benchmarks: run T05_Concurrency_Benchmark.py and T05_Hot_Row.py
-- with Python + PyMySQL on local Ubuntu/WSL. Both prompt for local root password.
-- See T05_README.md for results and commands.
