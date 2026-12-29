import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const authService = {
  session: () => api.get(ENDPOINTS.csrf),
  me: () => api.get(ENDPOINTS.auth.me),
  login: (credentials) => api.post(ENDPOINTS.auth.login, credentials),
  register: (payload) => api.post(ENDPOINTS.auth.register, payload),
  logout: () => api.post(ENDPOINTS.auth.logout, {}),
  updateProfile: (payload) => api.patch(ENDPOINTS.profile, payload),
};
