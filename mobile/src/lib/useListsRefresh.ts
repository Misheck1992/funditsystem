/**
 * When a form needs a list the tablet's saved copy lacks (downloaded before that list moved to the
 * server), fetch the lists again at once instead of showing an empty choice. Once per set of missing
 * lists, so a server that truly lacks one is not asked again and again.
 */
import { useEffect } from "react";
import { isSyncing, syncNow } from "./sync";

export function useListsRefresh(loaded: boolean, missing: string[]) {
  const key = missing.join(",");
  useEffect(() => {
    if (loaded && key !== "" && !isSyncing()) syncNow();
  }, [loaded, key]);
}
