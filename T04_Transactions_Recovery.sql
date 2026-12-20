-- MarketSphere | DB102 Capstone
-- T04: Transactions & Recovery
-- Local verification: 2026-12-20
-- MySQL 8.0.46 (Ubuntu), shopdb, local test schema t04_workbench_lab.
-- LOCAL ONLY. Run individual blocks in the indicated sessions, not the entire file.
-- Do not run these experiments against the team's shared shopdb_full.
-- The existing test product is inactive (id 12019, store 1).
-- The isolated Windows crash test uses a separate temporary MySQL instance.

-- 1. Marketplace transactions and invariants (design for application integration)
-- Place order: READ COMMITTED, guarded atomic stock UPDATE + order and item INSERTs.
--   Roll back all changes if stock is insufficient or any insert fails.
-- Process payment: READ COMMITTED, lock/guard order status and insert payment atomically.
--   Payment recording and status change must agree; prevent duplicate provider references.
-- Refund: READ COMMITTED, guard paid status, record refund, restore purchased quantities.
--   Roll back all changes if any step fails; prevent duplicate refunds.
-- Stock adjustment: READ COMMITTED, guarded atomic UPDATE or optimistic version check.
--   Stock must never be negative.
-- Fulfill order: READ COMMITTED, guarded status transition and event INSERT.
--   Changes must commit together. These application flows are design rules, not implemented here.

-- 2. Local environment and test product (read-only)
SELECT VERSION(), @@port, @@innodb_buffer_pool_size;
SHOW TABLES FROM shopdb;
SELECT id, store_id, title, sku, is_active, stock_qty
FROM shopdb.products
WHERE id=12019 AND store_id=1 AND is_active=0
  AND title='T04 test product' AND sku LIKE 'T04-%';

-- 3. Isolated anomaly and locking test table
CREATE DATABASE IF NOT EXISTS t04_workbench_lab;
CREATE TABLE IF NOT EXISTS t04_workbench_lab.t04_verification_demo (
    id INT PRIMARY KEY,
    stock_qty INT NOT NULL,
    version INT NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO t04_workbench_lab.t04_verification_demo VALUES (1,100,1);

-- 4. Lost update: reset once before opening the two transactions.
UPDATE t04_workbench_lab.t04_verification_demo SET stock_qty=100, version=1 WHERE id=1;

-- Session A: begin and read; Session B should read before A updates.
START TRANSACTION;
SELECT stock_qty INTO @s FROM t04_workbench_lab.t04_verification_demo WHERE id=1;
-- Session B: run the preceding START TRANSACTION and SELECT in its own connection.
-- Session A: after both reads:
UPDATE t04_workbench_lab.t04_verification_demo SET stock_qty=@s-60 WHERE id=1;
COMMIT;
-- Session B ONLY: run the following update with its own stale @s=100:
UPDATE t04_workbench_lab.t04_verification_demo SET stock_qty=@s-30 WHERE id=1;
COMMIT;
SELECT stock_qty FROM t04_workbench_lab.t04_verification_demo WHERE id=1;
-- Observed: 70; correct arithmetic would be 10. The first update was overwritten.

-- 5. Non-repeatable read: following lost-update test, stock starts at 70.
-- Session A:
SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
START TRANSACTION;
SELECT stock_qty FROM t04_workbench_lab.t04_verification_demo WHERE id=1;
-- Session B ONLY (autocommit enabled):
UPDATE t04_workbench_lab.t04_verification_demo SET stock_qty=60 WHERE id=1;
-- Session A:
SELECT stock_qty FROM t04_workbench_lab.t04_verification_demo WHERE id=1;
COMMIT;
-- Observed: 70 then 60 in A. REPEATABLE READ would preserve its consistent-read snapshot.

-- 6. Last 100 units: see t04_shopdb_concurrent.py.
-- Run from Ubuntu/WSL with a local MySQL administrator using socket authentication:
-- sudo python3 t04_shopdb_concurrent.py
-- Prerequisite: the exact inactive test product in section 2 must exist.
-- The script resets only that product to 100 and starts 10 independent sessions.
-- Each session attempts the guarded update below (quantity 15).
-- Observed twice: 6 accepted, 4 rejected, 10 remaining, PASS.
-- Example of the tested stock decrement (not a full checkout):
START TRANSACTION;
UPDATE shopdb.products
SET stock_qty=stock_qty-15
WHERE id=12019 AND store_id=1 AND is_active=0
  AND title='T04 test product' AND sku LIKE 'T04-%' AND stock_qty>=15;
SELECT ROW_COUNT() AS affected;
ROLLBACK; -- illustrative only: preserve the current local product state.

-- 7. Pessimistic locking: stock in isolated table is 60 after section 5.
-- Session A: hold the row until Session B completes its attempt.
START TRANSACTION;
SELECT stock_qty FROM t04_workbench_lab.t04_verification_demo WHERE id=1 FOR UPDATE;
-- Session B ONLY:
SET SESSION innodb_lock_wait_timeout=1;
START TRANSACTION;
SELECT stock_qty FROM t04_workbench_lab.t04_verification_demo WHERE id=1 FOR UPDATE;
-- Observed in B: error 1205, lock wait timeout, while A owns the lock.
-- Roll back B after the timeout and A to release the lock:
ROLLBACK; -- B
-- Execute ROLLBACK separately in A as well.

-- 8. Optimistic locking: stale version is rejected.
UPDATE t04_workbench_lab.t04_verification_demo
SET stock_qty=100,version=1 WHERE id=1;
UPDATE t04_workbench_lab.t04_verification_demo
SET stock_qty=stock_qty-60,version=version+1
WHERE id=1 AND version=1 AND stock_qty>=60;
SELECT ROW_COUNT() AS first_update;
UPDATE t04_workbench_lab.t04_verification_demo
SET stock_qty=stock_qty-30,version=version+1
WHERE id=1 AND version=1 AND stock_qty>=30;
SELECT ROW_COUNT() AS stale_update;
SELECT stock_qty,version FROM t04_workbench_lab.t04_verification_demo WHERE id=1;
-- Observed: first update=1, stale update=0, stock=40, version=2.
-- The two updates simulate two clients acting on the same previously read version.

-- 9. Retry logic (local pre-existing procedure; see t04_workbench_retry.sql).
-- Requires t04_workbench_lab.retry_locks and test_product view pointing to the
-- designated inactive shopdb test product. Install script requires its local user
-- and administrator privileges; do not blindly reinstall it if already present.
SHOW PROCEDURE STATUS WHERE Db='t04_workbench_lab';
SHOW FULL TABLES FROM t04_workbench_lab;
CALL t04_workbench_lab.retry_stock_demo();
-- Observed: one attempt, stock during attempt=9, after rollback=10.
-- Timeout test: hold retry_locks id=1 in A, then call from B with short timeout.
-- A:
START TRANSACTION;
UPDATE t04_workbench_lab.retry_locks SET marker=marker+1 WHERE id=1;
-- B ONLY:
SET SESSION innodb_lock_wait_timeout=2;
CALL t04_workbench_lab.retry_stock_demo();
-- A: release the lock after B's first timeout, while B is retrying.
ROLLBACK;
-- Observed: 2 attempts, errors_1205=1, errors_1213=0, stock_after_test=10.
-- Deadlock test: A locks ids 2-5 and product first; B calls procedure (locks id 1
-- then waits on product); A tries id 1, forming a cycle.
-- A:
START TRANSACTION;
UPDATE t04_workbench_lab.retry_locks SET marker=marker+1 WHERE id BETWEEN 2 AND 5;
UPDATE t04_workbench_lab.test_product SET stock_qty=stock_qty+1 WHERE id=12019 AND store_id=1;
-- B ONLY:
SET SESSION innodb_lock_wait_timeout=10;
CALL t04_workbench_lab.retry_stock_demo();
-- A while B is waiting:
UPDATE t04_workbench_lab.retry_locks SET marker=marker+1 WHERE id=1;
ROLLBACK;
-- Observed: 2 attempts, errors_1205=0, errors_1213=1, stock_after_test=10.
-- The procedure rolls back the demonstration transaction; it is not a checkout API.

-- 10. Durability and process-crash recovery
SHOW VARIABLES WHERE Variable_name IN ('innodb_flush_log_at_trx_commit','sync_binlog');
-- Run in Windows PowerShell: python t04_crash_recovery.py --compare
-- Requires Python mysql-connector-python and a local MySQL 8.0 installation.
-- Creates isolated temporary server; committed=25, uncommitted=99.
-- Observed flush=1: recovered 25, PASS.
-- Observed flush=2: recovered 25, PASS.
-- sync_binlog=1 in both temporary instances.
-- Process crash is not a power failure; this does not establish equal durability
-- or compare commit throughput. No shared server was stopped or reconfigured.

-- 11. Cleanup: optional, only after both test sessions have ended.
-- DROP TABLE IF EXISTS t04_workbench_lab.t04_verification_demo;
-- Keep the pre-existing retry procedure/view/locks for repeatable local testing.
