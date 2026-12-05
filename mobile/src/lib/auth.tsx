/**
 * Who is signed in. Task 6 replaces this stand-in with sign-in, PIN unlock and
 * wipe; until then the app opens straight to the home screen.
 */
import { createContext, useContext, type ReactNode } from "react";

export interface AuthState {
  ready: boolean;
  expired: boolean;
}

const Ctx = createContext<AuthState>({ ready: true, expired: false });

export function useAuth(): AuthState {
  return useContext(Ctx);
}

export function AuthProvider({ children }: { children: ReactNode }) {
  return <Ctx.Provider value={{ ready: true, expired: false }}>{children}</Ctx.Provider>;
}
