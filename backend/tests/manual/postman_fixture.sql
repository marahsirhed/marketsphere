INSERT INTO products
(tenant_id, store_id, sku, title, category,
 price, stock_qty, is_active, created_at)
SELECT s.tenant_id, s.id, 'WAAD-POSTMAN-DEMO',
       'Waad Postman Test Product', 'Test',
       12.50, 100, 1, NOW()
FROM stores s
WHERE s.id = 1
AND NOT EXISTS (
    SELECT 1 FROM products p
    WHERE p.store_id = s.id
      AND p.sku = 'WAAD-POSTMAN-DEMO'
);
