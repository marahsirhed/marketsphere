import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

const base = ENDPOINTS.admin;

export function normalizeOperationsHealth(payload = {}) {
  const counts = payload.counts && typeof payload.counts === "object"
    ? payload.counts
    : {};
  const services = payload.services && typeof payload.services === "object"
    ? payload.services
    : {};
  const metrics =
    payload.metrics && typeof payload.metrics === "object"
      ? payload.metrics
      : {};

  return {
    status: payload.status || "unknown",
    checked_at: payload.checked_at || null,
    counts: {
      stores: counts.stores ?? null,
      products: counts.products ?? null,
      orders: counts.orders ?? null,
      events: counts.events ?? null,
    },
    counts_are_estimates: Boolean(payload.counts_are_estimates),
    counts_source: payload.counts_source || null,
    services: Object.fromEntries(
      Object.entries(services).map(([name, service]) => [
        name,
        {
          status: service?.status || "unknown",
          latency_ms:
            service?.latency_ms === null ||
            service?.latency_ms === undefined
              ? null
              : Number(service.latency_ms),
        },
      ]),
    ),
    metrics: {
      available: metrics.available === true,
      requests: metrics.requests ?? null,
      error_rate: metrics.error_rate ?? null,
      p95_ms: metrics.p95_ms ?? null,
      window_minutes: metrics.window_minutes ?? null,
      sample_size: metrics.sample_size ?? null,
      percentile_sampled: Boolean(metrics.percentile_sampled),
    },
    alerts: Array.isArray(payload.alerts) ? payload.alerts : [],
  };
}

export const adminService = {
  health: async (options) => {
    const payload = await api.get(`${base}/health`, options);
    return normalizeOperationsHealth(payload);
  },
  stores: (page = 1, options) =>
    api.get(
      page === 1 ? `${base}/stores` : `${base}/stores?page=${page}`,
      options,
    ),
  createStore: (payload) => api.post(`${base}/stores`, payload),
  updateStore: (id, payload) => api.patch(`${base}/stores/${id}`, payload),
  users: (page = 1, options) =>
    api.get(
      page === 1 ? `${base}/users` : `${base}/users?page=${page}`,
      options,
    ),
  updateUser: (id, payload) => api.patch(`${base}/users/${id}`, payload),
};
