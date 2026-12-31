// DOM integration tests; all HTTP responses are explicit test fixtures.
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import App from "../src/App.jsx";
import { Button } from "../src/components/common/ui.jsx";
import { api } from "../src/services/api.js";

vi.mock("../src/services/api.js", () => ({
  DEMO_MODE: false,
  onUnauthorized: vi.fn(() => () => {}),
  getToken: vi.fn(() => "test-token"),
  setToken: vi.fn(),
  api: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    del: vi.fn(),
    reset: vi.fn(),
  },
}));

const store = {
  id: 1,
  slug: "test-store",
  name: "Integration test store",
  description: "Fixture only",
  currency: "JOD",
};
const pagination = (data = []) => ({
  data,
  current_page: 1,
  last_page: 1,
  total: data.length,
});
const merchant = {
  id: 42,
  store_id: 1,
  role: "merchant",
  name: "Test Merchant",
  email: "merchant@example.test",
};
const customer = {
  id: 43,
  role: "customer",
  name: "Test Customer",
  email: "customer@example.test",
};

function setup(user = null, path = "/") {
  api.get.mockImplementation(async (url) => {
    if (url === "/auth/me") return { user };
    if (url === "/stores") return { data: [store], page: 1, per_page: 20, total: 1 };
    if (url === "/stores/test-store") return { ...store, categories: [] };
    if (url.startsWith("/stores/test-store/products?")) return { store, data: [], page: 1, per_page: 20, total: 0 };
    if (url === "/cart/items")
      return {
        items: [],
        store_id: 1, currency: "JOD",
        item_count: 0,
        subtotal: "0.00",
        total: "0.00",
        quote: null,
        store: null,
      };
    if (url.startsWith("/orders?")) return { data: [], page: 1, per_page: 20, total: 0 };
    if (url === "/merchant/store") return store;
    if (url.startsWith("/merchant/dashboard"))
      return {
        store_id: 1, currency: "JOD", from: "2026-12-01", to: "2026-12-30",
        summary: { total_orders: 0, sales_orders: 0, sales_total: "0.00", average_order_value: "0.00" },
        daily_sales: [], top_products: [],
      };
    if (url.startsWith("/merchant/products?")) return { products: [], page: 1, per_page: 20, total: 0, next_after_id: null };
    throw new Error("Unexpected test request: " + url);
  });
  return render(
    <MemoryRouter initialEntries={[path]}>
      <App />
    </MemoryRouter>,
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  vi.stubGlobal("scrollTo", vi.fn());
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe("frontend foundation", () => {
  it("renders the marketplace and navigates to the relocated store directory", async () => {
    setup();
    await screen.findAllByRole("heading", { name: /integration test store/i });
    fireEvent.click(
      screen.getAllByRole("button", { name: "Our stores", exact: true })[0],
    );
    await screen.findByRole("heading", { name: /meet the independents/i });
    expect(screen.getByRole("heading", { name: store.name })).toBeTruthy();
  });

  it("renders a direct store directory route", async () => {
    setup(null, "/stores");
    await screen.findByRole("heading", { name: /meet the independents/i });
  });

  it("resolves a direct individual-store slug", async () => {
    setup(null, "/stores/test-store");
    const matches = await screen.findAllByRole("heading", {
      name: /integration test store/i,
    });
    expect(matches.length).toBeGreaterThan(0);
  });

  it("uses an unknown-route fallback", async () => {
    setup(null, "/not-a-page");
    await screen.findByRole("heading", { name: /different path/i });
  });

  it("blocks a customer from opening the merchant workspace", async () => {
    setup(customer, "/merchant");
    await screen.findByRole("heading", { name: /different role/i });
    expect(
      api.get.mock.calls.some(([url]) => url.startsWith("/merchant/")),
    ).toBe(false);
  });

  it("loads the merchant workspace and navigates to the products tab", async () => {
    setup(merchant, "/merchant");
    await screen.findByRole("heading", { name: /integration test store/i });
    fireEvent.click(screen.getByRole("tab", { name: "Products" }));
    await screen.findByRole("heading", { name: "Your collection" });
  });

  it("displays a boot failure without showing demo content", async () => {
    api.get.mockRejectedValue(new Error("Backend unavailable"));
    render(
      <MemoryRouter>
        <App />
      </MemoryRouter>,
    );
    await screen.findByRole("heading", {
      name: /marketplace is almost ready/i,
    });
    expect(screen.queryByText(/interactive browser demo/i)).toBeNull();
    expect(screen.getByRole("alert").textContent).toContain(
      "Backend unavailable",
    );
  });

  it("keeps a busy shared button disabled even when its caller passes disabled=false", () => {
    render(
      <Button busy disabled={false}>
        Save
      </Button>,
    );
    expect(screen.getByRole("button", { name: "Save" }).disabled).toBe(true);
  });
});
