/**
 * Who is signed in on this tablet, and the PIN that unlocks it.
 *
 * One officer per tablet: the first online sign-in binds the tablet to that
 * officer until they sign out, which is refused while work is waiting to send.
 * Signing out, or an administrator signing the tablet out remotely, wipes
 * everything the officer left on it.
 */
import { Directory, Paths } from "expo-file-system";
import * as SecureStore from "expo-secure-store";
import { AppState } from "react-native";
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import { api, clearToken, getToken, request, setOnRevoked, setToken } from "./api";
import { getMeta, setMeta, wipeDatabase } from "./db";
import { deviceId, deviceName } from "./device";
import { changed, useStore } from "./events";
import { docsDir } from "./files";
import { clearPin, hasPin as pinExists, setPin, verifyPin } from "./pin";
import { waitingCount } from "./sync";

const OFFICER_KEY = "officer";

export interface Officer {
  id: number;
  name: string;
  branch_id: number | null;
}

interface SignInReply {
  token: string;
  expires_at: string;
  officer: Officer;
}

export async function storedOfficer(): Promise<Officer | null> {
  const raw = await SecureStore.getItemAsync(OFFICER_KEY);
  try {
    return raw ? (JSON.parse(raw) as Officer) : null;
  } catch {
    return null;
  }
}

/**
 * Online sign-in. If the tablet still holds another officer's unsent work, it is
 * refused and the new token handed straight back. With nothing waiting, the
 * previous officer's copy is wiped and the new officer takes the tablet.
 */
export async function signInTablet(username: string, password: string): Promise<Officer> {
  const reply = await request<SignInReply>(
    "POST",
    "sign_in",
    { username: username.trim(), password, device_id: await deviceId(), device_name: deviceName() },
    { auth: false }
  );
  const previous = await storedOfficer();
  if (previous && previous.id !== reply.officer.id && (await waitingCount()) === 0) {
    await wipeAll();
  } else if (previous && previous.id !== reply.officer.id) {
    try {
      await request("POST", "sign_out", undefined, { token: reply.token });
    } catch {
      /* it expires by itself; an administrator can also sign it out */
    }
    throw new Error(
      `This tablet holds ${previous.name}'s work. ${previous.name} must sign in and sign out (after everything is sent) before another officer can use it.`
    );
  }
  await setToken(reply.token);
  await SecureStore.setItemAsync(OFFICER_KEY, JSON.stringify(reply.officer));
  await setMeta("auth.expired", null);
  return reply.officer;
}

/** Deletes everything the officer left on the tablet: database and its key, photos, token, PIN and officer. */
export async function wipeAll(): Promise<void> {
  await wipeDatabase();
  try {
    const dir = docsDir();
    if (dir.exists) dir.delete();
  } catch {
    /* nothing stored yet */
  }
  // Camera originals and picked files the system left in the app's cache.
  try {
    for (const item of new Directory(Paths.cache).list()) item.delete();
  } catch {
    /* empty or unavailable */
  }
  await clearToken();
  await clearPin();
  await SecureStore.deleteItemAsync(OFFICER_KEY);
}

/** Sign out: only once nothing is waiting to send, then the tablet is wiped. */
export async function signOutTablet(): Promise<"ok" | "queue-not-empty"> {
  if ((await waitingCount()) > 0) return "queue-not-empty";
  try {
    await api.post("sign_out");
  } catch {
    /* offline or already signed out: the token is deleted from the tablet below either way */
  }
  await wipeAll();
  return "ok";
}

/** How long the app may sit in the background before the PIN is asked again. */
export const LOCK_AFTER_MS = 5 * 60 * 1000;

export const lockOnReturn = (backgroundAt: number | null, now: number) => backgroundAt !== null && now - backgroundAt >= LOCK_AFTER_MS;

export interface AuthState {
  ready: boolean;
  officer: Officer | null;
  /** Holds a token (it may have expired on the server). */
  signedIn: boolean;
  hasPin: boolean;
  locked: boolean;
  /** The server says the token ran out: work goes on, sending waits for a new sign-in. */
  expired: boolean;
  signIn(username: string, password: string): Promise<void>;
  createPin(pin: string): Promise<void>;
  unlock(pin: string): Promise<"ok" | "wrong" | "locked">;
  signOut(): Promise<"ok" | "queue-not-empty">;
}

interface Stored {
  officer: Officer | null;
  token: boolean;
  pin: boolean;
}

async function readStored(): Promise<Stored> {
  const [officer, token, pin] = await Promise.all([storedOfficer(), getToken(), pinExists()]);
  return { officer, token: !!token, pin };
}

const Ctx = createContext<AuthState | null>(null);

export function useAuth(): AuthState {
  const v = useContext(Ctx);
  if (!v) throw new Error("useAuth outside AuthProvider");
  return v;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [officer, setOfficer] = useState<Officer | null>(null);
  const [signedIn, setSignedIn] = useState(false);
  const [hasPin, setHasPin] = useState(false);
  const [locked, setLocked] = useState(true);
  const expiredFlag = useStore(() => (signedIn ? getMeta("auth.expired") : Promise.resolve(null)), [signedIn]);

  const apply = useCallback((s: Stored) => {
    setOfficer(s.officer);
    setSignedIn(s.token);
    setHasPin(s.pin);
  }, []);
  const load = useCallback(async () => apply(await readStored()), [apply]);

  useEffect(() => {
    let live = true;
    readStored().then((s) => {
      if (!live) return;
      apply(s);
      setLocked(s.token && s.pin); // a returning officer unlocks with the PIN
      setReady(true);
    });
    return () => {
      live = false;
    };
  }, [apply]);

  useEffect(() => {
    // Back from the background after a while: whoever holds the tablet needs the PIN.
    let backgroundAt: number | null = null;
    const sub = AppState.addEventListener("change", (state) => {
      if (state === "active") {
        if (lockOnReturn(backgroundAt, Date.now())) setLocked(true);
        backgroundAt = null;
      } else if (backgroundAt === null) {
        backgroundAt = Date.now();
      }
    });
    return () => sub.remove();
  }, []);

  useEffect(() => {
    setOnRevoked(async () => {
      await wipeAll();
      await load();
      setLocked(false);
      changed();
    });
    return () => setOnRevoked(null);
  }, [load]);

  const value = useMemo<AuthState>(
    () => ({
      ready,
      officer,
      signedIn,
      hasPin,
      locked: signedIn && hasPin && locked,
      expired: expiredFlag === "1",
      signIn: async (username, password) => {
        const o = await signInTablet(username, password);
        setOfficer(o);
        setSignedIn(true);
        setLocked(false); // the password just proved who this is
        changed();
      },
      createPin: async (pin) => {
        await setPin(pin);
        setHasPin(true);
        setLocked(false);
      },
      unlock: async (pin) => {
        const r = await verifyPin(pin);
        if (r === "ok") setLocked(false);
        if (r === "locked") {
          // Five wrong PINs: a full online sign-in is needed. The officer's unsent work stays.
          await clearToken();
          await load();
        }
        return r;
      },
      signOut: async () => {
        const r = await signOutTablet();
        if (r === "ok") {
          await load();
          changed();
        }
        return r;
      },
    }),
    [ready, officer, signedIn, hasPin, locked, expiredFlag, load]
  );

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}
