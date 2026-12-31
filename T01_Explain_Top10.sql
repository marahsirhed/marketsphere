-- MarketSphere T01: ten workload digests ranked by total time, 22 Dec 2026.
-- Read-only. Reuse this exact script before and after adding indexes.
-- Sample parameters are derived deterministically by primary key.
-- Each EXPLAIN ANALYZE executes the SELECT. Limit it to 60 seconds.
USE shopdb_full;
SELECT @@version AS mysql_version, DATABASE() AS database_name;
SET @order_id = (SELECT id FROM orders WHERE store_id=1 ORDER BY id LIMIT 1);
SET @order_number = (SELECT order_number FROM orders WHERE id=@order_id);
SET @city = (SELECT shipping_city FROM orders WHERE id=@order_id);
SET @session_id = (SELECT session_id FROM events ORDER BY id LIMIT 1);
SET @last_name_pattern = (SELECT CONCAT(LEFT(last_name,3),'%') FROM customers WHERE store_id=1 ORDER BY id LIMIT 1);
SELECT @order_id AS order_id, @order_number AS order_number, @city AS city,
       @session_id AS session_id, @last_name_pattern AS last_name_pattern;
SELECT 1 AS store_id, 1 AS product_id, 'delivered' AS status, 30 AS days;

SELECT 'Q01 order_by_number' AS query_name;
EXPLAIN SELECT id, store_id, status, total, created_at FROM orders WHERE order_number=@order_number;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, store_id, status, total, created_at FROM orders WHERE order_number=@order_number;

SELECT 'Q02 events_for_session' AS query_name;
EXPLAIN SELECT id, event_type, product_id, occurred_at FROM events WHERE session_id=@session_id ORDER BY occurred_at;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, event_type, product_id, occurred_at FROM events WHERE session_id=@session_id ORDER BY occurred_at;

SELECT 'Q03 recent_orders_store' AS query_name;
EXPLAIN SELECT id, order_number, status, total, created_at FROM orders WHERE store_id=1 ORDER BY created_at DESC LIMIT 20;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, order_number, status, total, created_at FROM orders WHERE store_id=1 ORDER BY created_at DESC LIMIT 20;

SELECT 'Q04 store_orders_by_status' AS query_name;
EXPLAIN SELECT id, order_number, total, created_at FROM orders WHERE store_id=1 AND status='delivered' AND created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 50;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, order_number, total, created_at FROM orders WHERE store_id=1 AND status='delivered' AND created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 50;

SELECT 'Q05 product_view_funnel' AS query_name;
EXPLAIN SELECT COUNT(DISTINCT session_id) FROM events WHERE product_id=1 AND event_type='product_view';
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ COUNT(DISTINCT session_id) FROM events WHERE product_id=1 AND event_type='product_view';

SELECT 'Q06 store_dashboard_kpis' AS query_name;
EXPLAIN SELECT COUNT(*), SUM(total), AVG(total) FROM orders WHERE store_id=1 AND created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY);
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ COUNT(*), SUM(total), AVG(total) FROM orders WHERE store_id=1 AND created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY);

SELECT 'Q07 order_search_by_city' AS query_name;
EXPLAIN SELECT id, order_number, total, created_at FROM orders WHERE store_id=1 AND shipping_city=@city ORDER BY created_at DESC LIMIT 50;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, order_number, total, created_at FROM orders WHERE store_id=1 AND shipping_city=@city ORDER BY created_at DESC LIMIT 50;

SELECT 'Q08 top_products_store' AS query_name;
EXPLAIN SELECT p.id, p.title, SUM(oi.quantity) AS qty FROM orders o JOIN order_items oi ON oi.order_id=o.id JOIN products p ON p.id=oi.product_id WHERE o.store_id=1 AND o.created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY) GROUP BY p.id,p.title ORDER BY qty DESC LIMIT 10;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ p.id, p.title, SUM(oi.quantity) AS qty FROM orders o JOIN order_items oi ON oi.order_id=o.id JOIN products p ON p.id=oi.product_id WHERE o.store_id=1 AND o.created_at>=DATE_SUB('2026-09-13 00:00:00', INTERVAL 30 DAY) GROUP BY p.id,p.title ORDER BY qty DESC LIMIT 10;

SELECT 'Q09 customer_search_lastname' AS query_name;
EXPLAIN SELECT id, email, first_name, last_name FROM customers WHERE store_id=1 AND last_name LIKE @last_name_pattern LIMIT 20;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ id, email, first_name, last_name FROM customers WHERE store_id=1 AND last_name LIKE @last_name_pattern LIMIT 20;

SELECT 'Q10 order_items_for_order' AS query_name;
EXPLAIN SELECT oi.id, oi.quantity, oi.unit_price, oi.line_total, p.title, p.sku FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=@order_id;
EXPLAIN ANALYZE SELECT /*+ MAX_EXECUTION_TIME(60000) */ oi.id, oi.quantity, oi.unit_price, oi.line_total, p.title, p.sku FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=@order_id;
