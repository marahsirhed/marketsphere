import { api, DEMO_MODE } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

import { pageMeta, catalogProduct } from "./liveContract.js";

export const productService = {
  list: async (params = {}, options) => {
    if (!DEMO_MODE) {
      if (!params.global_search && !params.store_slug) return { data: [], current_page: 1, last_page: 1, total: 0 };
      const q = new URLSearchParams();
      for (const [key, value] of Object.entries({
        page: params.page, q: params.q, category: params.category_id, sort: params.sort,
      })) if (value !== undefined && value !== null && value !== "") q.set(key, String(value));
      const url = params.global_search
        ? `${ENDPOINTS.searchProducts}?${q}`
        : `${ENDPOINTS.stores}/${encodeURIComponent(params.store_slug)}/products?${q}`;
      const r = await api.get(url, options);
      return { ...pageMeta(r), data: r.data.map(p => catalogProduct(p, p.store || r.store)) };
    }
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.set(key, String(value));
      }
    });
    const suffix = query.toString();
    return api.get(`${ENDPOINTS.products}${suffix ? `?${suffix}` : ""}`, options);
  },
  get: (id, options) => api.get(`${ENDPOINTS.products}/${id}`, options),
};
