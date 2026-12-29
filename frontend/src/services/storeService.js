import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const storeService = {
  list: (page = 1, options) =>
    api.get(
      page === 1 ? ENDPOINTS.stores : `${ENDPOINTS.stores}?page=${page}`,
      options,
    ),
  get: (slug, options) => api.get(`${ENDPOINTS.stores}/${slug}`, options),
  products: (slug, params = {}, options) => {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.set(key, String(value));
      }
    });
    const suffix = query.toString();
    return api.get(
      `${ENDPOINTS.stores}/${encodeURIComponent(slug)}/products${suffix ? `?${suffix}` : ""}`,
      options,
    );
  },
  product: (slug, id, options) =>
    api.get(
      `${ENDPOINTS.stores}/${encodeURIComponent(slug)}/products/${id}`,
      options,
    ),
};
