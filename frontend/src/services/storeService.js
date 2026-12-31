import { api, DEMO_MODE } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

import { pageMeta } from "./liveContract.js";

export const storeService = {
  list: async (page = 1, options) => {
    const r = await api.get(page === 1 ? ENDPOINTS.stores : `${ENDPOINTS.stores}?page=${page}`, options);
    return DEMO_MODE ? r : pageMeta(r);
  },
  get: (slug, options) => api.get(`${ENDPOINTS.stores}/${encodeURIComponent(slug)}`, options),
  search: async (term, page = 1, options) => {
    const query = new URLSearchParams({ q: term, page: String(page) });
    const response = await api.get(`${ENDPOINTS.searchStores}?${query}`, options);
    return DEMO_MODE ? response : pageMeta(response);
  },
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
