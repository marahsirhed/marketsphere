import { api } from "./api.js";
import { ENDPOINTS } from "../config/endpoints.js";

export const healthService = {
  get: (options) => api.get(ENDPOINTS.health, options),
};
