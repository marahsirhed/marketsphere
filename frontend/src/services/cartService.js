import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const cartService = {
  get: (options) => api.get(ENDPOINTS.cart, options),
  listItems: (options) => api.get(`${ENDPOINTS.cart}/items`, options),
  addItem: (productId, quantity = 1) =>
    api.post(`${ENDPOINTS.cart}/items`, { product_id: productId, quantity }),
  updateItem: (itemId, quantity) =>
    api.patch(`${ENDPOINTS.cart}/items/${itemId}`, { quantity }),
  clear: () => api.del(ENDPOINTS.cart),
  removeItem: (itemId) => api.del(`${ENDPOINTS.cart}/items/${itemId}`),
};
