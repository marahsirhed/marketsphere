import { afterEach, expect, it, vi } from "vitest";
import { cartService } from "../src/services/cartService.js";
import { orderService } from "../src/services/orderService.js";
import { merchantService } from "../src/services/merchantService.js";
import { setToken } from "../src/services/api.js";

const response = (body, status = 200) => ({ ok: status < 400, status, json: async () => body });
const cart = { store_id: 2, currency: "JOD", items: [
  { product_id: 55, title: "Bag", quantity: 2, unit_price: "12.50", stock_qty: 10, available: true, line_total: "25.00" },
], subtotal: "25.00" };
const empty = { ...cart, items: [], subtotal: "0.00" };
const product = { id: 55, store_id: 2, sku: "SKU", title: "Bag", category: "Bags", price: "12.50", stock_qty: 10, is_active: 1 };
afterEach(() => { vi.unstubAllGlobals(); setToken(null); });

it("uses cart/items, maps the product ID, and clears the real cart", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response(cart))
    .mockResolvedValueOnce(response(cart))
    .mockResolvedValueOnce(response(empty));
  vi.stubGlobal("fetch", fetch);
  setToken("b".repeat(64));
  const r = await cartService.get();
  expect(r).toMatchObject({ total: "25.00", item_count: 2, currency: "JOD" });
  expect(r.items[0].product).toMatchObject({ id: 55, name: "Bag", stock: 10 });
  await cartService.updateItem(55, 2);
  expect(fetch.mock.calls[1][0]).toBe("/api/cart/items/55");
  expect(JSON.parse(fetch.mock.calls[1][1].body)).toEqual({ quantity: 2 });
  expect((await cartService.clear()).item_count).toBe(0);
  expect(fetch.mock.calls[2][0]).toBe("/api/cart");
  expect(fetch.mock.calls[2][1].method).toBe("DELETE");
});

it("preserves unavailable cart entries instead of showing free products", async () => {
  vi.stubGlobal("fetch", vi.fn().mockResolvedValue(response({ ...empty, items: [
    { product_id: 9, title: null, quantity: 1, unit_price: null, stock_qty: 0, available: false, line_total: null },
  ] })));
  const item = (await cartService.get()).items[0];
  expect(item.available).toBe(false);
  expect(item.product.price).toBeNull();
  expect(item.line_total).toBeNull();
});

it("sends checkout idempotency in the header and only shipping_city in body", async () => {
  const fetch = vi.fn().mockResolvedValue(response({ order: { id: 9, status: "pending" }, replayed: false }, 201));
  vi.stubGlobal("fetch", fetch);
  const payload = { request_key: "checkout-123", shipping_address: { city: "Nablus", phone: "not sent" }, quote: "not sent" };
  await orderService.checkout(payload);
  await orderService.checkout(payload);
  for (const [url, options] of fetch.mock.calls) {
    expect(url).toBe("/api/checkout");
    expect(options.headers["Idempotency-Key"]).toBe("checkout-123");
    expect(JSON.parse(options.body)).toEqual({ shipping_city: "Nablus" });
  }
});

it("flattens real order details", async () => {
  vi.stubGlobal("fetch", vi.fn().mockResolvedValue(response({
    order: { id: 9, currency: "JOD", shipping_city: "Nablus", shipping_country: "PS" },
    items: [{ product_id: 55, title: "Bag", quantity: 2 }]
  })));
  const r = await orderService.get(9);
  expect(r.id).toBe(9);
  expect(r.items[0].product_name).toBe("Bag");
  expect(r.shipping_address).toEqual({ city: "Nablus", country: "PS" });
});

it("uses scoped merchant pagination, metadata, stock delta, and soft archive", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ products: [product], page: 1, per_page: 20, total: 1 }))
    .mockResolvedValue(response(product));
  vi.stubGlobal("fetch", fetch);
  const r = await merchantService.products({ page: 1, q: "Bag" });
  expect(r.data[0]).toMatchObject({ active: true, stock: 10, name: "Bag" });
  await merchantService.createProduct({ name: "Bag", sku: "SKU", category_id: "Bags", price: "12.50", stock: 10 });
  expect(JSON.parse(fetch.mock.calls[1][1].body)).toEqual({ sku: "SKU", title: "Bag", category: "Bags", price: "12.50", stock_qty: 10 });
  await merchantService.updateProduct(55, { name: "Bag", sku: "SKU", category_id: "Bags", price: "12.50", stock: 99, active: true });
  expect(JSON.parse(fetch.mock.calls[2][1].body)).not.toHaveProperty("stock_qty");
  await merchantService.updateStock(55, -3);
  expect(JSON.parse(fetch.mock.calls[3][1].body)).toEqual({ adjustment: -3 });
  await merchantService.archiveProduct(55);
  expect(fetch.mock.calls[4][1].method).toBe("PATCH");
  expect(JSON.parse(fetch.mock.calls[4][1].body)).toEqual({ is_active: false });
});

it("uses the merchant dashboard's actual summary, not invented widgets", async () => {
  const summary = { total_orders: 4, sales_orders: 2, sales_total: "25.00", average_order_value: "12.50" };
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ id: 2, name: "Store", currency: "JOD" }))
    .mockResolvedValueOnce(response({ currency: "JOD", summary, daily_sales: [], top_products: [] }));
  vi.stubGlobal("fetch", fetch);
  const r = await merchantService.dashboard();
  expect(r.summary).toEqual(summary);
  expect(r.store.name).toBe("Store");
  expect(r).not.toHaveProperty("recent_orders");
});
