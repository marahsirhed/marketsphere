-- MarketSphere | DB102 Capstone | T02 Indexing | Step 05
-- Target: shopdb_full (MySQL 8.0)
-- Run sections individually. Coordinate DDL with teammates; check disk space.
-- Verify column names and existing indexes before proceeding.
-- Representative queries: exact original workload SQL was not supplied.
-- Keep parameters fixed for before/after comparisons.
-- EXPLAIN ANALYZE executes the query; skip expensive attempts if necessary.
-- Justification: store_id equality first, created_at range/order second.
-- Supports recent orders, dashboard KPIs and top products.
-- Not a covering index for all three queries; joins and aggregation remain.

USE shopdb_full;
SHOW CREATE TABLE orders;
SHOW CREATE TABLE products;
SHOW CREATE TABLE order_items;
SHOW INDEX FROM orders;

-- 1. BEFORE: capture plans and actual timings

-- A - recent_orders_store
EXPLAIN
SELECT id, order_number, status, total, created_at
FROM orders
WHERE store_id = 1
ORDER BY created_at DESC
LIMIT 20;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, status, total, created_at
FROM orders
WHERE store_id = 1
ORDER BY created_at DESC
LIMIT 20;

-- B - store_dashboard_kpis
EXPLAIN
SELECT COUNT(*) AS order_count, SUM(total) AS revenue,
       AVG(total) AS average_order_value
FROM orders
WHERE store_id = 1
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY);

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ COUNT(*) AS order_count, SUM(total) AS revenue,
       AVG(total) AS average_order_value
FROM orders
WHERE store_id = 1
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY);

-- C - top_products_store
EXPLAIN
SELECT p.id, p.title, SUM(oi.quantity) AS qty
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
JOIN products p ON p.id = oi.product_id
WHERE o.store_id = 1
  AND o.created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY p.id, p.title
ORDER BY qty DESC
LIMIT 10;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ p.id, p.title, SUM(oi.quantity) AS qty
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
JOIN products p ON p.id = oi.product_id
WHERE o.store_id = 1
  AND o.created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY p.id, p.title
ORDER BY qty DESC
LIMIT 10;

-- 2. Create once, only if no equivalent index exists.
CREATE INDEX idx_orders_store_created ON orders (store_id, created_at);

-- 3. Verify index column order.
SHOW INDEX FROM orders WHERE Key_name = 'idx_orders_store_created';

-- 4. AFTER: repeat identical plans and timings.

-- A - recent_orders_store
EXPLAIN
SELECT id, order_number, status, total, created_at
FROM orders
WHERE store_id = 1
ORDER BY created_at DESC
LIMIT 20;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ id, order_number, status, total, created_at
FROM orders
WHERE store_id = 1
ORDER BY created_at DESC
LIMIT 20;

-- B - store_dashboard_kpis
EXPLAIN
SELECT COUNT(*) AS order_count, SUM(total) AS revenue,
       AVG(total) AS average_order_value
FROM orders
WHERE store_id = 1
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY);

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ COUNT(*) AS order_count, SUM(total) AS revenue,
       AVG(total) AS average_order_value
FROM orders
WHERE store_id = 1
  AND created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY);

-- C - top_products_store
EXPLAIN
SELECT p.id, p.title, SUM(oi.quantity) AS qty
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
JOIN products p ON p.id = oi.product_id
WHERE o.store_id = 1
  AND o.created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY p.id, p.title
ORDER BY qty DESC
LIMIT 10;

EXPLAIN ANALYZE
SELECT /*+ MAX_EXECUTION_TIME(20000) */ p.id, p.title, SUM(oi.quantity) AS qty
FROM orders o
JOIN order_items oi ON oi.order_id = o.id
JOIN products p ON p.id = oi.product_id
WHERE o.store_id = 1
  AND o.created_at >= DATE_SUB('2026-09-12', INTERVAL 30 DAY)
GROUP BY p.id, p.title
ORDER BY qty DESC
LIMIT 10;

-- 5. Record actual plans, rows, timings and index build duration.
-- Keep existing foreign-key indexes until redundancy testing.
-- Optional rollback (only with team approval):
-- DROP INDEX idx_orders_store_created ON orders;
