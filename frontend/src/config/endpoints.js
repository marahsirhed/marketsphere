function endpoint(name, fallback) {
  const value = import.meta.env[name];
  if (!value) return fallback;
  return `/${String(value).replace(/^\/+|\/+$/g, "")}`;
}

export const ENDPOINTS = Object.freeze({
  csrf: endpoint("VITE_CSRF_PATH", "/csrf"),
  auth: Object.freeze({
    me: endpoint("VITE_AUTH_ME_PATH", "/auth/me"),
    login: endpoint("VITE_AUTH_LOGIN_PATH", "/auth/login"),
    register: endpoint("VITE_AUTH_REGISTER_PATH", "/auth/register"),
    logout: endpoint("VITE_AUTH_LOGOUT_PATH", "/auth/logout"),
  }),
  profile: endpoint("VITE_PROFILE_PATH", "/profile"),
  stores: endpoint("VITE_STORES_PATH", "/stores"),
  searchProducts: endpoint("VITE_SEARCH_PRODUCTS_PATH", "/search/products"),
  searchStores: endpoint("VITE_SEARCH_STORES_PATH", "/search/stores"),
  health: endpoint("VITE_HEALTH_PATH", "/health"),
  products: endpoint("VITE_PRODUCTS_PATH", "/products"),
  cart: endpoint("VITE_CART_PATH", "/cart"),
  orders: endpoint("VITE_ORDERS_PATH", "/orders"),
  checkout: endpoint("VITE_CHECKOUT_PATH", "/checkout"),
  merchant: endpoint("VITE_MERCHANT_PATH", "/merchant"),
  admin: endpoint("VITE_ADMIN_PATH", "/admin"),
});
