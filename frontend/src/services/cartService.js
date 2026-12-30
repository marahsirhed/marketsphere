import { api, DEMO_MODE } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";
import { liveCart } from "./liveContract.js";

const base = ENDPOINTS.cart;
const adapt = async request => {
  const result = await request;
  return DEMO_MODE ? result : liveCart(result);
};
export const cartService = {
  get: options => adapt(api.get(DEMO_MODE ? base : `${base}/items`, options)),
  listItems: options => adapt(api.get(`${base}/items`, options)),
  addItem: (productId, quantity = 1) =>
    adapt(api.post(`${base}/items`, { product_id: productId, quantity })),
  updateItem: (id, quantity) => adapt(api.patch(`${base}/items/${id}`, { quantity })),
  clear: () => adapt(api.del(base)),
  removeItem: id => adapt(api.del(`${base}/items/${id}`)),
};
