-- MarketSphere | DB102 Capstone
-- T04: Transactions & Recovery
-- Local verification: 2026-12-20
-- MySQL 8.0.46, Ubuntu 24.04, shopdb_full, Scale 1.
-- LOCAL ONLY. Run individual blocks in the indicated sessions.
-- Never run these experiments on the shared team database.
-- Test product: inactive, id 60002, store 1, T04-FULL-TEST.

-- 1. Marketplace transactions and invariants
-- Place order: READ COMMITTED, guarded atomic stock UPDATE
--   and order/item INSERTs. Roll back on insufficient stock
--   or failure of any required operation.
-- Process payment: lock or guard order status and record
--   payment atomically. Prevent duplicate provider references.
-- Refund: validate refundable amount, prevent duplicate refunds,
--   and restore quantities when required by the refund policy.
-- Stock adjustment: guarded atomic UPDATE or optimistic version
--   check. Stock must never be negative.
-- Fulfill order: guarded status transition and event INSERT.
--   Changes must commit together.
-- These are application design rules, not implemented backend flows.

-- 2. Local environment and test product
SELECT VERSION(), @@port, @@innodb_buffer_pool_size;
SHOW TABLES FROM shopdb_full;

SELECT id, store_id, title, sku, is_active, stock_qty
FROM shopdb_full.products
WHERE store_id=1 AND sku='T04-FULL-TEST' AND is_active=0;

-- 3. Local test fixture
CREATE DATABASE IF NOT EXISTS t04_workbench_lab;

CREATE OR REPLACE VIEW t04_workbench_lab.test_product AS
SELECT id, store_id, stock_qty
FROM shopdb_full.products
WHERE store_id=1 AND sku='T04-FULL-TEST' AND is_active=0;

-- Verify that exactly one inactive test product exists.
SELECT * FROM t04_workbench_lab.test_product;

-- 4. Lost update
UPDATE t04_workbench_lab.test_product SET stock_qty=100;

-- Sessions A and B: both read before either writes.
START TRANSACTION;
SELECT stock_qty INTO @old
FROM t04_workbench_lab.test_product;

-- Session A:
UPDATE t04_workbench_lab.test_product
SET stock_qty=@old-60;
COMMIT;

-- Session B ONLY, using its own stale value:
UPDATE t04_workbench_lab.test_product
SET stock_qty=@old-30;
COMMIT;

SELECT stock_qty FROM t04_workbench_lab.test_product;
-- Observed: 70 instead of the correct 10.

-- 5. Isolation levels

-- READ COMMITTED
UPDATE t04_workbench_lab.test_product SET stock_qty=70;

-- Session A:
SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED;
START TRANSACTION;
SELECT stock_qty FROM t04_workbench_lab.test_product;

-- Session B ONLY, autocommit enabled:
UPDATE t04_workbench_lab.test_product SET stock_qty=50;

-- Session A:
SELECT stock_qty FROM t04_workbench_lab.test_product;
COMMIT;
-- Observed: 70 then 50 (non-repeatable read).

-- REPEATABLE READ
UPDATE t04_workbench_lab.test_product SET stock_qty=10;

-- Session A:
SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;
START TRANSACTION;
SELECT stock_qty FROM t04_workbench_lab.test_product;

-- Session B ONLY, autocommit enabled:
UPDATE t04_workbench_lab.test_product SET stock_qty=20;

-- Session A:
SELECT stock_qty FROM t04_workbench_lab.test_product;
COMMIT;
SELECT stock_qty FROM t04_workbench_lab.test_product;
-- Observed: 10, 10, then 20 after commit.

-- 6. Last 100 units
-- Reset once before starting ten independent sessions.
UPDATE t04_workbench_lab.test_product SET stock_qty=100;

-- Each session executes the following transaction:
START TRANSACTION;
UPDATE t04_workbench_lab.test_product
SET stock_qty=stock_qty-15
WHERE stock_qty>=15;
SELECT ROW_COUNT() AS accepted;
COMMIT;

-- Observed: 6 accepted, 4 rejected, remaining stock 10.
-- This is a guarded stock decrement, not a full checkout.

-- 7. Pessimistic locking
UPDATE t04_workbench_lab.test_product SET stock_qty=20;

-- Session A:
START TRANSACTION;
SELECT stock_qty
FROM t04_workbench_lab.test_product FOR UPDATE;

-- Session B ONLY:
SET SESSION innodb_lock_wait_timeout=1;
START TRANSACTION;
UPDATE t04_workbench_lab.test_product
SET stock_qty=stock_qty-1;
-- Expected error 1205.
ROLLBACK;

-- Session A: release the lock.
ROLLBACK;

-- Session B: retry after A releases its lock.
UPDATE t04_workbench_lab.test_product
SET stock_qty=stock_qty-1
WHERE stock_qty>=1;

SELECT stock_qty FROM t04_workbench_lab.test_product;
-- Observed: stock 19.

-- 8. Optimistic locking
-- Separate version demonstration table.
CREATE TABLE IF NOT EXISTS t04_workbench_lab.version_demo (
    id BIGINT PRIMARY KEY,
    stock_qty INT NOT NULL,
    version INT NOT NULL
) ENGINE=InnoDB;

INSERT INTO t04_workbench_lab.version_demo
SELECT id,100,1 FROM t04_workbench_lab.test_product
ON DUPLICATE KEY UPDATE stock_qty=100,version=1;

UPDATE t04_workbench_lab.version_demo
SET stock_qty=stock_qty-60,version=version+1
WHERE id IN (SELECT id FROM t04_workbench_lab.test_product)
AND version=1 AND stock_qty>=60;

SELECT ROW_COUNT() AS first_update;

UPDATE t04_workbench_lab.version_demo
SET stock_qty=stock_qty-30,version=version+1
WHERE id IN (SELECT id FROM t04_workbench_lab.test_product)
AND version=1 AND stock_qty>=30;

SELECT ROW_COUNT() AS stale_update;

SELECT stock_qty,version
FROM t04_workbench_lab.version_demo
WHERE id IN (SELECT id FROM t04_workbench_lab.test_product);

-- Observed: first update 1, stale update 0.
-- Final stock 40, version 2.

-- 9. Automatic retry
-- Install t04_workbench_retry.sql first using an authorized
-- local administrator account.

UPDATE t04_workbench_lab.test_product SET stock_qty=10;

-- Timeout test:
-- Session A:
START TRANSACTION;
UPDATE t04_workbench_lab.retry_locks
SET marker=marker+1 WHERE id=1;

-- Session B ONLY:
SET SESSION innodb_lock_wait_timeout=2;
CALL t04_workbench_lab.retry_stock_demo();

-- Session A: release after B's first timeout.
ROLLBACK;

-- Deadlock test:
-- Session A:
START TRANSACTION;
UPDATE t04_workbench_lab.retry_locks
SET marker=marker+1 WHERE id BETWEEN 2 AND 5;

UPDATE t04_workbench_lab.test_product
SET stock_qty=stock_qty+1;

-- Session B ONLY:
SET SESSION innodb_lock_wait_timeout=10;
CALL t04_workbench_lab.retry_stock_demo();

-- Session A while B waits:
UPDATE t04_workbench_lab.retry_locks
SET marker=marker+1 WHERE id=1;
ROLLBACK;

-- Observed:
-- Error 1205: successful retry on attempt 2.
-- Error 1213: successful retry on attempt 2.
-- Stock inside successful attempt: 9.
-- Stock after rollback: 10.
-- Procedure is a demonstration, not a checkout API.

-- 10. Durability and process-crash recovery
SHOW VARIABLES WHERE Variable_name IN
('innodb_flush_log_at_trx_commit','sync_binlog');

-- Benchmark: 500 autocommit updates per run.
-- Dedicated InnoDB benchmark table on the local server.
-- Three runs per mode, sync_binlog=1.
-- Mean flush=1: 4885.297 ms.
-- Mean flush=2: 2472.957 ms.
-- Elapsed time reduction: 49.38%.
-- Original flush setting restored to 2.
-- Benchmark table removed.

-- Crash recovery: isolated temporary MySQL instances on Ubuntu.
-- Committed stock: 25.
-- Uncommitted stock: 99.
-- Flush=1: recovered 25, PASS.
-- Flush=2: recovered 25, PASS.
-- sync_binlog=1 in both instances.
-- Process crash only, not a power outage.
-- Results do not establish equal durability during power loss.
-- No shared server was stopped or reconfigured.
-- See evidence/t04/test_results.txt.

-- 11. Cleanup (optional, after all sessions have ended)
-- DROP TABLE IF EXISTS t04_workbench_lab.version_demo;
-- Keep retry procedure, view and locks for local testing.
