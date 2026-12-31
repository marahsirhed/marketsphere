import { api, DEMO_MODE, getToken, setToken } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const normalizeUser = (user) => user ? {
  ...user,
  name: user.name || user.email,
  role: user.role === "shopper" ? "customer" : user.role,
} : null;

async function me() {
  const r = await api.get(ENDPOINTS.auth.me);
  return DEMO_MODE ? r : { ...r, user: normalizeUser(r.user) };
}
async function login(credentials) {
  if (DEMO_MODE) return api.post(ENDPOINTS.auth.login, credentials);
  const r = await api.post(ENDPOINTS.auth.login, {
    ...(credentials.role === "admin" ? {} : { store_slug: credentials.store_slug }),
    email: credentials.email,
    password: credentials.password,
    role: credentials.role === "customer" ? "shopper" : credentials.role,
  });
  if (!r.token || !r.user) throw new Error("Login response did not contain a session.");
  setToken(r.token);
  return { ...r, user: normalizeUser(r.user) };
}
export const authService = {
  session: () => DEMO_MODE ? api.get(ENDPOINTS.csrf)
    : getToken() ? me() : Promise.resolve({ user: null }),
  me,
  login,
  register: async (payload) => {
    if (DEMO_MODE) return api.post(ENDPOINTS.auth.register, payload);
    if (payload.password !== payload.password_confirmation) throw new Error("Passwords do not match.");
    await api.post(ENDPOINTS.auth.register, {
      store_slug: payload.store_slug,
      first_name: payload.first_name,
      last_name: payload.last_name,
      email: payload.email,
      password: payload.password,
      country_code: payload.country_code.toUpperCase(),
    });
    return login({ ...payload, role: "shopper" });
  },
  logout: async () => {
    if (DEMO_MODE) return api.post(ENDPOINTS.auth.logout, {});
    try { return await api.post(ENDPOINTS.auth.logout, {}); }
    catch (error) { if (error.status !== 401) throw error; }
    finally { setToken(null); }
  },
  updateProfile: (payload) => api.patch(ENDPOINTS.profile, payload),
};
