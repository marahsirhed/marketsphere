-- MarketSphere T04 - Local shopdb_full, Scale 1.
-- Run only on the local test server.

CREATE DATABASE IF NOT EXISTS t04_workbench_lab;

CREATE OR REPLACE VIEW t04_workbench_lab.test_product AS
SELECT id, store_id, stock_qty
FROM shopdb_full.products
WHERE store_id = 1
  AND sku = 'T04-FULL-TEST'
  AND is_active = 0;

DROP PROCEDURE IF EXISTS t04_workbench_lab.retry_stock_demo;

CREATE TABLE IF NOT EXISTS t04_workbench_lab.retry_locks (
    id INT PRIMARY KEY,
    marker INT NOT NULL
) ENGINE = InnoDB;

INSERT IGNORE INTO t04_workbench_lab.retry_locks (id, marker)
VALUES (1, 0), (2, 0), (3, 0), (4, 0), (5, 0);


DELIMITER //

CREATE PROCEDURE t04_workbench_lab.retry_stock_demo()
SQL SECURITY INVOKER
BEGIN
    DECLARE attempts INT DEFAULT 0;
    DECLARE retry_error INT DEFAULT 0;
    DECLARE timeouts INT DEFAULT 0;
    DECLARE deadlocks INT DEFAULT 0;
    DECLARE updated_rows INT DEFAULT 0;
    DECLARE stock_during INT DEFAULT NULL;
    DECLARE outcome VARCHAR(24) DEFAULT 'retry_limit_reached';

    test_attempts: LOOP
        SET attempts = attempts + 1;
        SET retry_error = 0;

        BEGIN
            DECLARE EXIT HANDLER FOR 1205, 1213
            BEGIN
                GET STACKED DIAGNOSTICS CONDITION 1 retry_error = MYSQL_ERRNO;
                ROLLBACK;
            END;
            DECLARE EXIT HANDLER FOR SQLEXCEPTION
            BEGIN
                ROLLBACK;
                RESIGNAL;
            END;

            START TRANSACTION;

            UPDATE t04_workbench_lab.retry_locks
            SET marker = marker + 1
            WHERE id = 1;

            UPDATE t04_workbench_lab.test_product
            SET stock_qty = stock_qty - 1
            WHERE store_id = 1 AND stock_qty >= 1;

            SET updated_rows = ROW_COUNT();

            SELECT stock_qty INTO stock_during
            FROM t04_workbench_lab.test_product
            WHERE store_id = 1;

            -- Leave both the test product and the coordination table unchanged.
            ROLLBACK;
            SET outcome = IF(updated_rows = 1, 'success_rolled_back', 'no_stock_change');
        END;

        IF retry_error = 0 THEN
            LEAVE test_attempts;
        END IF;

        SET timeouts = timeouts + (retry_error = 1205);
        SET deadlocks = deadlocks + (retry_error = 1213);

        IF attempts = 4 THEN
            LEAVE test_attempts;
        END IF;

        DO SLEEP(2);
    END LOOP;

    SELECT CONNECTION_ID() AS session_id,
           attempts AS total_attempts,
           timeouts AS errors_1205,
           deadlocks AS errors_1213,
           updated_rows AS rows_updated,
           stock_during AS stock_inside_attempt,
           stock_qty AS stock_after_test,
           outcome AS result
    FROM t04_workbench_lab.test_product
    WHERE store_id = 1;
END//

DELIMITER ;


SELECT 'retry_stock_demo installed' AS status;
