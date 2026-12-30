/** Behavioral checks for the browser demo adapter only. These do not test MySQL or browser layout. */
import fs from "node:fs/promises";
import assert from "node:assert/strict";
const sourceDir = new URL("../src/demo/", import.meta.url);
const catalog = JSON.parse(
  await fs.readFile(new URL("demo_catalog.json", sourceDir), "utf8"),
);
const source = (
  await fs.readFile(new URL("demo.js", sourceDir), "utf8")
).replace(
   /import\s+seed\s+from\s+["']\.\/demo_catalog\.json["'];/,
  `const seed=${JSON.stringify(catalog)};`,
);
const values = new Map();
globalThis.localStorage = {
  getItem: (key) => values.get(key) || null,
  setItem: (key, value) => values.set(key, String(value)),
  removeItem: (key) => values.delete(key),
};
Object.defineProperty(globalThis, "navigator", {
  value: { locks: { request: async (_key, operation) => operation() } },
});
const { demoRequest: request } = await import(
  "data:text/javascript," + encodeURIComponent(source)
);
const login = (account) =>
  request("/auth/login", "POST", {
    email: `${account}@marketsphere.test`,
    password: "DemoPass123!",
  });
await login("customer");
let cart = await request("/cart/items", "POST", { product_id: 1, quantity: 2 });
assert.ok(cart.quote);
const oldQuote = cart.quote;
await login("merchant");
let products = await request("/merchant/products");
let product = products.data.find((item) => item.id === 1);
await request("/merchant/products/1", "PATCH", { ...product, price: "259.00" });
await login("customer");
const address = {
  full_name: "Test Buyer",
  phone: "0500000000",
  city: "Sample",
  address_line: "Sample 12",
};
await assert.rejects(
  () =>
    request("/checkout", "POST", {
      request_key: "test-a",
      quote: oldQuote,
      shipping_address: address,
    }),
  (error) => error.code === "price_changed",
);
cart = await request("/cart");
const stockBefore = cart.items[0].product.stock;
const payload = {
  request_key: "test-a",
  quote: cart.quote,
  shipping_address: address,
};
const placed = await request("/checkout", "POST", payload);
assert.equal(placed.replayed, false);
assert.equal((await request("/products/1")).stock, stockBefore - 2);
const replay = await request("/checkout", "POST", payload);
assert.equal(replay.order.id, placed.order.id);
assert.equal(replay.replayed, true);
assert.equal((await request("/products/1")).stock, stockBefore - 2);
await assert.rejects(
  () =>
    request("/checkout", "POST", {
      ...payload,
      shipping_address: { ...address, city: "Different" },
    }),
  (error) => error.code === "idempotency_conflict",
);
await assert.rejects(
  () => request("/checkout", "POST", { ...payload, quote: "different-quote" }),
  (error) => error.code === "idempotency_conflict",
);
await request(`/orders/${placed.order.id}/cancel`, "POST");
await request(`/orders/${placed.order.id}/cancel`, "POST");
assert.equal((await request("/products/1")).stock, stockBefore);
await request("/cart/items", "POST", { product_id: 1, quantity: 1 });
await assert.rejects(
  () => request("/cart/items", "POST", { product_id: 7, quantity: 1 }),
  (error) => error.code === "cart_store_conflict",
);
await request("/cart/items", "POST", { product_id: 2, quantity: 1 });
cart = await request("/cart");
const stockAtomic = (await request("/products/1")).stock;
await login("merchant");
products = await request("/merchant/products");
const second = products.data.find((item) => item.id === 2);
await request("/merchant/products/2", "PATCH", { ...second, stock: 0 });
await assert.rejects(
  () => request("/merchant/products/7", "PATCH", { ...second }),
  (error) => error.status === 404,
);
await assert.rejects(
  () => request("/merchant/products/2", "PATCH", { ...second, stock: 2 }),
  (error) => error.code === "version_conflict",
);
await login("customer");
await assert.rejects(
  () =>
    request("/checkout", "POST", {
      request_key: "atomic",
      quote: cart.quote,
      shipping_address: address,
    }),
  (error) => error.code === "stock_unavailable",
);
assert.equal((await request("/products/1")).stock, stockAtomic);
await login("merchant");
const ownStore = await request("/merchant/store");
assert.equal(ownStore.store.id, 1);
const ownProduct = await request("/merchant/products/1");
assert.equal(ownProduct.id, 1);
await request("/merchant/products/1/stock", "PATCH", {
  stock: ownProduct.stock,
});
const merchantOrder = await request(
  `/merchant/orders/${placed.order.id}/status`,
  "PATCH",
  { status: "cancelled" },
);
assert.equal(merchantOrder.status, "cancelled");
await login("customer");
const storeProducts = await request("/stores/field-and-form/products?q=bottle");
assert.ok(Array.isArray(storeProducts.data));
const storeProduct = await request("/stores/field-and-form/products/8");
assert.equal(storeProduct.store_id, 2);
const cartItems = await request("/cart/items");
assert.ok(Array.isArray(cartItems.items));
const health = await request("/health");
assert.equal(health.status, "demo");
await login("admin");
const adminHealth = await request("/admin/health");
assert.equal(adminHealth.services.database.status, "not_connected");
assert.equal(adminHealth.metrics.p95_ms, null);
assert.equal(adminHealth.counts.products, 18);
console.log(
  "PASS: demo quote revalidation, checkout replay, changed-intent rejection, cancel-once restock, cross-store cart rejection, tenant product scope, version conflict, atomic rollback, exact endpoint aliases, explicit non-live health.",
);
