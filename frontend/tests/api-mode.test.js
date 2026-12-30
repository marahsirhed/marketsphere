import { afterEach, expect, it, vi } from "vitest";
import { api, DEMO_MODE } from "../src/services/api.js";
import { normalizeOperationsHealth } from "../src/services/adminService.js";

afterEach(() => vi.unstubAllGlobals());

it("uses an HTTP request rather than synthetic data unless demo mode is explicitly selected", async () => {
  expect(DEMO_MODE).toBe(false);
  const fixture = { data: [], current_page: 1, last_page: 1, total: 0 };
  const fetch = vi.fn().mockResolvedValue({
    ok: true,
    status: 200,
    json: async () => fixture,
  });
  vi.stubGlobal("fetch", fetch);
  await expect(api.get("/stores")).resolves.toEqual(fixture);
  expect(fetch).toHaveBeenCalledWith(
    "/api/stores",
    expect.objectContaining({ method: "GET", credentials: "same-origin" }),
  );
});

it("returns a network error rather than falling back to demo data", async () => {
  vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("offline")));
  await expect(api.get("/stores")).rejects.toMatchObject({ status: 0 });
});

it("returns a cancelled error and does not retry an aborted request", async () => {
  vi.stubGlobal(
    "fetch",
    vi.fn((_url, options) =>
      Promise.reject(
        Object.assign(new Error("aborted"), {
          name: options.signal?.aborted ? "AbortError" : "Error",
        }),
      ),
    ),
  );
  const controller = new AbortController();
  controller.abort();
  await expect(
    api.get("/stores", { signal: controller.signal }),
  ).rejects.toMatchObject({ status: 0, code: "cancelled" });
});

it("identifies an HTML 404 response as a missing API route", async () => {
  vi.stubGlobal(
    "fetch",
    vi.fn().mockResolvedValue({
      ok: false,
      status: 404,
      headers: {
        get: () => "text/html",
      },
      json: async () => ({ message: "Not Found" }),
    }),
  );
  await expect(api.get("/stores")).rejects.toMatchObject({
    status: 404,
    code: "route_not_found",
  });
});

it("normalizes partial operations health without inventing live metrics", () => {
  const health = normalizeOperationsHealth({
    status: "unknown",
    counts: { stores: 3, products: null },
  });
  expect(health.counts).toEqual({
    stores: 3,
    products: null,
    orders: null,
    events: null,
  });
  expect(health.metrics.available).toBe(false);
  expect(health.metrics.requests).toBeNull();
  expect(health.services).toEqual({});
  expect(health.alerts).toEqual([]);
});
