import { afterEach, expect, it, vi } from "vitest";
import { setToken } from "../src/services/api.js";
import { authService } from "../src/services/authService.js";
import { adminService } from "../src/services/adminService.js";

afterEach(() => { setToken(null); vi.unstubAllGlobals(); });
const response = (body) => ({ ok: true, status: 200, json: async () => body });

it("signs in a platform admin without sending a store scope and checks session", async () => {
  const user = { id: 1, role: "admin", email: "admin@example.test", store_id: null };
  const token = "a".repeat(64);
  const fetch = vi.fn()
    .mockResolvedValueOnce(response({ token, user }))
    .mockResolvedValueOnce(response({ user }))
    .mockResolvedValueOnce(response({ counts: { stores: 200 }, counts_are_estimates: true, metrics: { available: false } }));
  vi.stubGlobal("fetch", fetch);
  expect((await authService.login({ role: "admin", email: user.email, password: "test-password", store_slug: "ignored" })).user.role).toBe("admin");
  expect(JSON.parse(fetch.mock.calls[0][1].body)).not.toHaveProperty("store_slug");
  expect((await authService.me()).user.store_id).toBeNull();
  const health = await adminService.health();
  expect(fetch.mock.calls[2][0]).toBe("/api/admin/health");
  expect(fetch.mock.calls[2][1].headers.Authorization).toBe("Bearer " + token);
  expect(health.counts.stores).toBe(200);
  expect(health.metrics.available).toBe(false);
});
