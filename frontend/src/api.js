import axios from "axios";

// One axios instance for the Laravel API; the Sanctum token and the interface language go with every request.
const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? "http://localhost:8000/api",
  headers: { Accept: "application/json" },
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem("qd_token");
  if (token) config.headers.Authorization = `Bearer ${token}`;
  config.headers["Accept-Language"] = localStorage.getItem("qd_lang") ?? "ar";   // server messages in the same language
  return config;
});

api.interceptors.response.use(
  (res) => res,
  (err) => {
    if (err.response?.status === 401) {
      ["qd_token", "qd_user", "qd_setup"].forEach((k) => localStorage.removeItem(k));
      if (!location.pathname.startsWith("/login")) location.assign("/login");
    }
    return Promise.reject(err);
  },
);

/** First validation message of a Laravel error response, or null when the server could not be reached. */
export function errorMessage(err) {
  const data = err.response?.data;
  const first = data?.errors && Object.values(data.errors)[0]?.[0];
  return first ?? data?.message ?? null;
}

export default api;
