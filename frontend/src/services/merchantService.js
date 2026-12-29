import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

const base = ENDPOINTS.merchant;

export const merchantService = {
  store: (options) => api.get(`${base}/store`, options),
  dashboard: (days = 30, options) =>
    api.get(`${base}/dashboard?days=${days}`, options),
  products: (params = {}, options) => {
    const query = new URLSearchParams(params);
    return api.get(`${base}/products?${query}`, options);
  },
  createProduct: (payload) => api.post(`${base}/products`, payload),
  getProduct: (id, options) => api.get(`${base}/products/${id}`, options),
  updateProduct: (id, payload) => api.patch(`${base}/products/${id}`, payload),
  updateStock: (id, stock) =>
    api.patch(`${base}/products/${id}/stock`, { stock }),
  archiveProduct: (id) => api.del(`${base}/products/${id}`),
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
