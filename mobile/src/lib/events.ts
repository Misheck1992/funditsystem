/**
 * A change signal: anything that writes to the phone's store calls changed(),
 * and screens showing that data re-read it.
 */
import { useEffect, useState } from "react";

type Listener = () => void;
const listeners = new Set<Listener>();

export function changed() {
  for (const l of listeners) l();
}

export function onChange(l: Listener): () => void {
  listeners.add(l);
  return () => {
    listeners.delete(l);
  };
}

/** Load something from the store, and load it again whenever the store changes. */
export function useStore<T>(load: () => Promise<T>, deps: unknown[] = []): T | undefined {
  const [value, setValue] = useState<T>();
  useEffect(() => {
    let live = true;
    const run = () => {
      load().then((v) => live && setValue(v));
    };
    run();
    const off = onChange(run);
    return () => {
      live = false;
      off();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  return value;
}
