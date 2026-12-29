import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const productService = {
  list: (params = {}, options) => {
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
