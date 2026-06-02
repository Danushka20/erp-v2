import type { StorageFile } from "./StorageFiles.util";
import { API_BASE_URL } from "../api/apiClient";

function toAbsoluteUrl(value: string): string {
  const trimmed = value.trim();
  if (!trimmed) return trimmed;

  // Already absolute / data URL.
  if (trimmed.startsWith("data:") || /^https?:\/\//i.test(trimmed)) {
    return trimmed;
  }

  const path = trimmed.replace(/^\//, "");
  const apiBase = String(API_BASE_URL || "").replace(/\/+$/, "");
  const backendBase = apiBase
    .replace(/\/index\.php\/api$/i, "")
    .replace(/\/api$/i, "");

  // Try to map relative file names to Laravel public storage.
  if (backendBase) {
    return `${backendBase}/storage/${path}`;
  }

  return `${window.location.origin}/${path}`;
}

export function resolveLogoSrc(
  logo: string | File | StorageFile | undefined
): string | undefined {
  if (!logo) return undefined;
  if (typeof logo === "string") return toAbsoluteUrl(logo);
  if (logo instanceof File) return URL.createObjectURL(logo);
  const direct = logo.imageUrl ?? (logo as { signedUrl?: string }).signedUrl;
  return direct ? toAbsoluteUrl(direct) : undefined;
}
