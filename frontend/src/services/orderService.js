import { api, DEMO_MODE } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

import { pageMeta, liveOrder } from "./liveContract.js";

export const orderService = {
  list: async (params = {}, options) => {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.set(key, String(value));
      }
    });
    const suffix = query.toString();
    const r = await api.get(`${ENDPOINTS.orders}${suffix ? `?${suffix}` : ""}`, options);
    return DEMO_MODE ? r : pageMeta(r);
  },
  get: async (id, options) => {
    const r = await api.get(`${ENDPOINTS.orders}/${id}`, options);
    return DEMO_MODE ? r : liveOrder(r);
  },
  cancel: (id) => api.post(`${ENDPOINTS.orders}/${id}/cancel`, {}),
  checkout: payload => DEMO_MODE ? api.post(ENDPOINTS.checkout, payload)
    : api.post(ENDPOINTS.checkout, { shipping_city: payload.shipping_address?.city || null },
        { headers: { "Idempotency-Key": payload.request_key } }),
};
