export const DEMO_MODE =
  import.meta.env.MODE === "demo" && import.meta.env.VITE_DEMO_MODE === "true";
const BASE = (import.meta.env.VITE_API_BASE || "/api").replace(/\/$/, "");
const CSRF_PATH = (import.meta.env.VITE_CSRF_PATH || "/csrf").replace(
  /^([^/])/,
  "/$1",
);
let csrf = null;
const unauthorizedListeners = new Set();

export class ApiError extends Error {
  constructor(message, status = 400, errors = null, code = null, cause = null) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.code = code;
    this.cause = cause;
  }
}

export function onUnauthorized(listener) {
  unauthorizedListeners.add(listener);
  return () => unauthorizedListeners.delete(listener);
}

function readCookie(name) {
  if (typeof document === "undefined") return null;
  const prefix = `${encodeURIComponent(name)}=`;
  const cookie = document.cookie
    .split(";")
    .map((part) => part.trim())
    .find((part) => part.startsWith(prefix));
  return cookie ? decodeURIComponent(cookie.slice(prefix.length)) : null;
}

async function request(path, options = {}, refreshed = false) {
  const method = options.method || "GET";
  if (DEMO_MODE) {
    const { demoRequest } = await import("../demo/demo.js");
    return demoRequest(path, method, options.body, options.signal);
  }
  if (method !== "GET" && !csrf) await request(CSRF_PATH);
  let response;
  try {
    response = await fetch(`${BASE}${path}`, {
      method,
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        ...(method !== "GET"
          ? {
              "Content-Type": "application/json",
              "X-CSRF-TOKEN": csrf || readCookie("XSRF-TOKEN") || "",
              "X-XSRF-TOKEN": csrf || readCookie("XSRF-TOKEN") || "",
            }
          : {}),
        ...options.headers,
      },
      ...(options.body === undefined
        ? {}
        : { body: JSON.stringify(options.body) }),
      ...(options.signal ? { signal: options.signal } : {}),
    });
  } catch (error) {
    if (error?.name === "AbortError") {
      throw new ApiError("The request was cancelled.", 0, null, "cancelled", error);
    }
    throw new ApiError(
      "We could not reach the server. Check your connection and try again. Your checkout reference is preserved for a safe retry.",
      0,
      null,
      "network_error",
      error,
    );
  }
  let data;
  const contentType =
    response.headers?.get?.("content-type") ||
    "";
  if (
    response.status === 404 &&
    contentType.toLowerCase().includes("text/html")
  ) {
    throw new ApiError(
      `The API route ${BASE}${path} is missing or not implemented (HTTP 404).`,
      404,
      null,
      "route_not_found",
    );
  }
  try {
    data =
      response.status === 204
        ? null
        : await response.json();
  } catch {
    throw new ApiError(
      "The server returned an unexpected response. Please try again.",
      response.status,
      null,
      "invalid_response",
    );
  }
  if (data?.csrf_token) csrf = data.csrf_token;
  if (!response.ok) {
    if (response.status === 419 && !refreshed) {
      csrf = null;
      await request(CSRF_PATH);
      return request(path, options, true);
    }
    if (response.status === 401) {
      unauthorizedListeners.forEach((listener) => listener());
    }
    throw new ApiError(
      data?.message || "Something went wrong. Please try again.",
      response.status,
      data?.errors,
      data?.code,
    );
  }
  return data;
}
export const api = {
  get: (path, options = {}) => request(path, { ...options, method: "GET" }),
  post: (path, body, options = {}) =>
    request(path, { ...options, method: "POST", body }),
  patch: (path, body, options = {}) =>
    request(path, { ...options, method: "PATCH", body }),
  del: (path, body, options = {}) =>
    request(path, { ...options, method: "DELETE", body }),
  reset: async () => {
    if (DEMO_MODE) {
      const { resetDemo } = await import("../demo/demo.js");
      resetDemo();
    }
  },
};
