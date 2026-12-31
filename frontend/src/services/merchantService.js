import { api, DEMO_MODE } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

import { pageMeta, merchantProduct, merchantFields } from "./liveContract.js";

const base = ENDPOINTS.merchant;

export const merchantService = {
  store: (options) => api.get(`${base}/store`, options),
  dashboard: async (days = 30, options) => {
    if (DEMO_MODE) return api.get(`${base}/dashboard?days=${days}`, options);
    const [store, dashboard] = await Promise.all([
      api.get(`${base}/store`, options),
      api.get(`${base}/dashboard`, options),
    ]);
    return { ...dashboard, store };
  },
  products: async (params = {}, options) => {
    const query = new URLSearchParams(params);
    const r = await api.get(`${base}/products?${query}`, options);
    return DEMO_MODE ? r : { ...pageMeta(r), data: r.products.map(merchantProduct) };
  },
  createProduct: async (payload) => {
    const r = await api.post(`${base}/products`, DEMO_MODE ? payload
      : { ...merchantFields(payload), stock_qty: payload.stock });
    return DEMO_MODE ? r : merchantProduct(r);
  },
  getProduct: async (id, options) => {
    const r = await api.get(`${base}/products/${id}`, options);
    return DEMO_MODE ? r : merchantProduct(r);
  },
  updateProduct: async (id, payload) => {
    const r = await api.patch(`${base}/products/${id}`, DEMO_MODE ? payload
      : { ...merchantFields(payload), is_active: Boolean(payload.active) });
    return DEMO_MODE ? r : merchantProduct(r);
  },
  updateStock: (id, value) =>
    api.patch(`${base}/products/${id}/stock`, DEMO_MODE ? { stock: value } : { adjustment: value }),
  archiveProduct: (id) => DEMO_MODE ? api.del(`${base}/products/${id}`)
    : api.patch(`${base}/products/${id}`, { is_active: false }),
  getOrder: (id) => api.get(`${base}/orders/${id}`),
  updateOrderStatus: (id, status) =>
    api.patch(`${base}/orders/${id}`, { status }),
  updateOrderStatusPath: (id, status) =>
    api.patch(`${base}/orders/${id}/status`, { status }),
  orders: (params = {}, options) => {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.set(key, String(value));
      }
    });
    const suffix = query.toString();
    return api.get(`${base}/orders${suffix ? `?${suffix}` : ""}`, options);
  },
  categories: (options) => api.get(`${base}/categories`, options),
  createCategory: (payload) => api.post(`${base}/categories`, payload),
  deleteCategory: (id) => api.del(`${base}/categories/${id}`),
};
