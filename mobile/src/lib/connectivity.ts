/**
 * When to send: as soon as the phone is back online, whenever the app comes
 * to the front, and every 15 minutes or so in the background. Android decides
 * when a background run actually happens, so it is the last of the three to
 * rely on, not the first.
 */
import NetInfo from "@react-native-community/netinfo";
import * as BackgroundTask from "expo-background-task";
import * as TaskManager from "expo-task-manager";
import { useEffect, useState } from "react";
import { AppState } from "react-native";
import { syncNow } from "./sync";

const TASK = "fundit-send-queue";

// Must be defined at module scope, before the app renders.
TaskManager.defineTask(TASK, async () => {
  try {
    const outcome = await syncNow();
    return outcome === "done"
      ? BackgroundTask.BackgroundTaskResult.Success
      : BackgroundTask.BackgroundTaskResult.Failed;
  } catch {
    return BackgroundTask.BackgroundTaskResult.Failed;
  }
});

export async function registerBackgroundSend() {
  try {
    if (!(await TaskManager.isTaskRegisteredAsync(TASK))) {
      await BackgroundTask.registerTaskAsync(TASK, { minimumInterval: 15 });
    }
  } catch {
    /* not available (e.g. Expo Go): sending still happens in the foreground */
  }
}

/** Send whenever the connection returns or the app comes to the front. */
export function useAutoSend() {
  useEffect(() => {
    let wasOnline = false;
    const offNet = NetInfo.addEventListener((s) => {
      const online = !!s.isConnected && s.isInternetReachable !== false;
      if (online && !wasOnline) syncNow();
      wasOnline = online;
    });
    const offApp = AppState.addEventListener("change", (state) => {
      if (state === "active") syncNow();
    });
    return () => {
      offNet();
      offApp.remove();
    };
  }, []);
}

export function useOnline(): boolean {
  const [online, setOnline] = useState(true);
  useEffect(
    () =>
      NetInfo.addEventListener((s) =>
        setOnline(!!s.isConnected && s.isInternetReachable !== false)
      ),
    []
  );
  return online;
}
