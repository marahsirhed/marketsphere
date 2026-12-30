import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const orderService = {
  list: (params = {}, options) => {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== "") {
        query.set(key, String(value));
      }
    });
    const suffix = query.toString();
    return api.get(`${ENDPOINTS.orders}${suffix ? `?${suffix}` : ""}`, options);
  },
  get: (id, options) => api.get(`${ENDPOINTS.orders}/${id}`, options),
  cancel: (id) => api.post(`${ENDPOINTS.orders}/${id}/cancel`, {}),
  checkout: (payload) => api.post(ENDPOINTS.checkout, payload),
};
