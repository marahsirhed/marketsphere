import { afterEach, expect, it, vi } from "vitest";
import { api, setToken } from "../src/services/api.js";
import { authService } from "../src/services/authService.js";
import { productService } from "../src/services/productService.js";
import { storeService } from "../src/services/storeService.js";

const account = { id: 12, role: "shopper", email: "test@example.test", store_id: 2 };
const fakeToken = "a".repeat(64);
const response = (body, status = 200) => ({ ok: status < 400, status, json: async () => body });
afterEach(() => { setToken(null); vi.unstubAllGlobals(); });

it("logs in with the real role and sends a bearer header without a CSRF request", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ token: fakeToken, user: account }))
    .mockResolvedValueOnce(response({ user: account }));
  vi.stubGlobal("fetch", fetch);
  const login = await authService.login({ store_slug: "store-2", email: account.email, password: "fixture", role: "customer" });
  expect(login.user.role).toBe("customer");
  expect(fetch.mock.calls[0][0]).toBe("/api/auth/login");
  expect(JSON.parse(fetch.mock.calls[0][1].body).role).toBe("shopper");
  const restored = await authService.session();
  expect(restored.user.id).toBe(12);
  expect(fetch.mock.calls[1][0]).toBe("/api/auth/me");
  expect(fetch.mock.calls[1][1].headers.Authorization).toBe("Bearer " + fakeToken);
  expect(fetch).toHaveBeenCalledTimes(2);
});

it("does not call a missing session endpoint when logged out", async () => {
  const fetch = vi.fn();
  vi.stubGlobal("fetch", fetch);
  expect(await authService.session()).toEqual({ user: null });
  expect(fetch).not.toHaveBeenCalled();
});

it("maps real store and product pagination and category text", async () => {
  const store = { id: 2, slug: "store-2", name: "Test store", currency: "JOD" };
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ data: [store], page: 1, per_page: 20, total: 200 }))
    .mockResolvedValueOnce(response({
      store, data: [{ id: 55, title: "Bag", category: "Home", price: "15.00", stock_qty: 3 }],
      page: 1, per_page: 20, total: 1
    }));
  vi.stubGlobal("fetch", fetch);
  expect((await storeService.list()).last_page).toBe(10);
  const r = await productService.list({ store_slug: store.slug, category_id: "Home", page: 1, sort: "price_asc" });
  expect(fetch.mock.calls[1][0]).toContain("/api/stores/store-2/products?");
  expect(fetch.mock.calls[1][0]).toContain("category=Home");
  expect(r.data[0]).toMatchObject({ name: "Bag", stock: 3, category: { name: "Home" }, currency: "JOD" });
});

it("uses global discovery endpoints and preserves store context", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({
      data: [{
        id: 55, title: "Bag", category: "Home", price: "15.00", stock_qty: 3,
        store: { id: 8, slug: "north-studio", name: "North Studio", currency: "JOD" },
      }],
      page: 1, per_page: 20, total: 1,
    }))
    .mockResolvedValueOnce(response({
      data: [{ id: 8, slug: "north-studio", name: "North Studio", currency: "JOD" }],
      page: 1, per_page: 20, total: 1,
    }));
  vi.stubGlobal("fetch", fetch);

  const products = await productService.list({
    global_search: true, q: "Bag", page: 1,
  });
  expect(fetch.mock.calls[0][0]).toContain("/api/search/products?");
  expect(products.data[0]).toMatchObject({
    name: "Bag",
    store: { slug: "north-studio", name: "North Studio" },
    currency: "JOD",
  });

  const stores = await storeService.search("North");
  expect(fetch.mock.calls[1][0]).toContain("/api/search/stores?q=North");
  expect(stores.last_page).toBe(1);
});

it("clears expired authentication after a protected 401", async () => {
  setToken(fakeToken);
  vi.stubGlobal("fetch", vi.fn().mockResolvedValue(response({ message: "Unauthenticated" }, 401)));
  await expect(api.get("/auth/me")).rejects.toMatchObject({ status: 401 });
  expect(await authService.session()).toEqual({ user: null });
});

it("signs in a shopper without requiring a store", async () => {
  const fetch = vi.fn().mockResolvedValue(response({ token: fakeToken, user: account }));
  vi.stubGlobal("fetch", fetch);
  await authService.login({ role: "shopper", email: account.email, password: "fixture" });
  expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({
    role: "shopper", email: account.email, password: "fixture",
  });
});

it("registers a merchant for a new store and signs in with that store", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ role: "merchant", store_id: 201 }, 201))
    .mockResolvedValueOnce(response({ token: fakeToken, user: { ...account, role: "merchant", store_id: 201 } }));
  vi.stubGlobal("fetch", fetch);
  await authService.register({
    role: "merchant", store_slug: "existing-store", new_store_slug: "new-shop",
    store_name: "New Shop", currency: "JOD", country_code: "PS",
    email: account.email, password: "fixture123", password_confirmation: "fixture123",
  });
  expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({
    role: "merchant", store_slug: "new-shop", store_name: "New Shop",
    currency: "JOD", country_code: "PS", email: account.email, password: "fixture123",
  });
  expect(JSON.parse(fetch.mock.calls[1][1].body)).toEqual({
    role: "merchant", store_slug: "new-shop", email: account.email, password: "fixture123",
  });
});

it("continues scoped shopper registration and refuses public administrator registration", async () => {
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ role: "shopper", store_id: 2 }, 201))
    .mockResolvedValueOnce(response({ token: fakeToken, user: account }));
  vi.stubGlobal("fetch", fetch);
  const payload = {
    role: "shopper", store_slug: "store-2", first_name: "Test", last_name: "Shopper",
    country_code: "PS", email: account.email, password: "fixture123", password_confirmation: "fixture123",
  };
  await authService.register(payload);
  expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({
    role: "shopper", store_slug: "store-2", first_name: "Test", last_name: "Shopper",
  });
  await expect(authService.register({ ...payload, role: "admin" })).rejects.toThrow("Invalid account type");
  expect(fetch).toHaveBeenCalledTimes(2);
});
