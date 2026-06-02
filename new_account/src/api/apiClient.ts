// apiClient.ts
import axios, { AxiosRequestHeaders } from "axios";
import { getFriendlyApiErrorMessage } from "../utils/apiErrorMessage";
import { showGlobalError } from "../context/MessageDialogContext";

const DEFAULT_API_BASE =
  "https://finance.skytechsl.com/sky/jpcapital/backend/public/index.php/api";

export const API_BASE_URL = (
  import.meta.env.VITE_API_BASE_URL ?? DEFAULT_API_BASE
)
  .trim()
  .replace(/\/+$/, "") || DEFAULT_API_BASE;

const api = axios.create({
  baseURL: API_BASE_URL,
  headers: {
    Accept: "application/json",
    "Content-Type": "application/json",
    "X-Requested-With": "XMLHttpRequest",
  },
});

api.interceptors.request.use((config) => {
  // Add trailing slash to the base URL if it's missing in the backend config
  // and ensure headers is an object
  if (!config.headers) {
    config.headers = {} as AxiosRequestHeaders;
  }
  
  const token = localStorage.getItem("token");
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
}, (error) => {
  console.error("Request Interceptor Error:", error);
  return Promise.reject(error);
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    console.error("API Response Error:", {
      message: error.message,
      status: error.response?.status,
      data: error.response?.data,
      url: error.config?.url,
    });
    
    const config = error?.config ?? error?.response?.config;
    const skipDialog = config?.skipErrorDialog === true;
    const isBlob = config?.responseType === "blob";

    if (!skipDialog && !isBlob) {
      const errorResponse = error?.response ?? error;
      const message = getFriendlyApiErrorMessage(errorResponse);
      
      // If the error message is the generic "Unable to complete request", 
      // it means it's a raw Network Error/CORS block. We append technical debug info.
      if (message.includes("check your connection")) {
        const base = error.config?.baseURL ?? API_BASE_URL ?? "";
        const path = error.config?.url ?? "unknown";
        const fullUrl =
          path.startsWith("http") ? path : `${String(base).replace(/\/+$/, "")}/${String(path).replace(/^\//, "")}`;
        const debugInfo = `\n\nTechnical Details:\nURL: ${fullUrl}\nAPI base: ${base || "(not set)"}\nMessage: ${error.message}`;
        showGlobalError(message + debugInfo);
      } else {
        showGlobalError(message);
      }
    }

    return Promise.reject(error?.response ?? error);
  }
);

export default api;
