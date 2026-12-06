/**
 * The Fundit Field API, as the tablet calls it. The app adds no rules of its
 * own: what may be created, edited or submitted is decided by the server.
 */
import * as SecureStore from "expo-secure-store";
import { API_URL } from "./config";
import { setMeta } from "./db";
import { changed } from "./events";

export const TOKEN_KEY = "auth.token";

/** An answer from the server that was not a success: `{error:{code,message,details}}`. */
export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public details?: unknown
  ) {
    super(message);
  }
}

/** The request never reached the server: no signal, or the server is down. */
export class OfflineError extends Error {
  constructor() {
    super("No connection to Fundit.");
  }
}

let revokedHandler: (() => Promise<void>) | null = null;

/** What to do when an administrator has signed this tablet out (auth.tsx wipes it). */
export function setOnRevoked(fn: (() => Promise<void>) | null) {
  revokedHandler = fn;
}

export const getToken = () => SecureStore.getItemAsync(TOKEN_KEY);
export const setToken = (token: string) => SecureStore.setItemAsync(TOKEN_KEY, token);
export const clearToken = () => SecureStore.deleteItemAsync(TOKEN_KEY);

async function parse(res: Response) {
  let json: any = null;
  try {
    json = await res.json();
  } catch {
    /* empty or not JSON */
  }
  if (!res.ok) {
    const err = json?.error;
    throw new ApiError(res.status, err?.code || "error", err?.message || `Request failed (${res.status})`, err?.details);
  }
  return json;
}

export const REQUEST_TIMEOUT_MS = 30_000;
export const UPLOAD_TIMEOUT_MS = 120_000;

export async function request<T = any>(
  method: "GET" | "POST",
  path: string,
  body?: unknown,
  { auth = true, token }: { auth?: boolean; token?: string } = {}
): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (auth) {
    const t = token ?? (await getToken());
    if (t) headers.Authorization = `Bearer ${t}`;
  }
  let payload: BodyInit | undefined;
  if (body instanceof FormData) payload = body;
  else if (body !== undefined) {
    headers["Content-Type"] = "application/json";
    payload = JSON.stringify(body);
  }

  // A connection that never answers (a stopped server, a dead line) must not hold the send queue
  // forever: after the limit it counts as no signal, and the next run tries again.
  const abort = new AbortController();
  const timer = setTimeout(() => abort.abort(), payload instanceof FormData ? UPLOAD_TIMEOUT_MS : REQUEST_TIMEOUT_MS);
  let res: Response;
  try {
    res = await fetch(`${API_URL}/${path}`, { method, headers, body: payload, signal: abort.signal });
  } catch {
    clearTimeout(timer);
    throw new OfflineError();
  }
  try {
    try {
      return await parse(res);
    } catch (err) {
      if (abort.signal.aborted) throw new OfflineError();
      throw err;
    } finally {
      clearTimeout(timer);
    }
  } catch (err) {
    if (err instanceof ApiError && err.status === 401 && headers.Authorization && !token) {
      if (err.code === "revoked") {
        if (revokedHandler) await revokedHandler();
      } else if (err.code === "expired") {
        // The tablet sat 7 days without contact: work stays, the officer signs in again.
        await setMeta("auth.expired", "1");
        changed();
      }
    }
    throw err;
  }
}

export const api = {
  get: <T = any>(path: string) => request<T>("GET", path),
  post: <T = any>(path: string, body?: unknown) => request<T>("POST", path, body),
  upload: <T = any>(path: string, form: FormData) => request<T>("POST", path, form),
};

/** What the sign-in screen says for each way a sign-in can fail. */
export function signInMessage(err: unknown): string {
  if (err instanceof OfflineError) return "No signal. Signing in needs a connection: move to coverage or Wi-Fi and try again.";
  if (err instanceof ApiError) {
    if (err.code === "invalid_credentials") return "Wrong username or password.";
    if (err.code === "not_allowed")
      return "This account cannot use the field app yet. Ask an administrator to give your role access to CRM leads.";
    return err.message;
  }
  return err instanceof Error ? err.message : "Sign-in failed.";
}
