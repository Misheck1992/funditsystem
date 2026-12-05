/**
 * Sending the queue and refreshing from the server. Task 7 replaces this
 * stand-in with the real queue; until then nothing is ever waiting.
 */
export type SyncOutcome = "done" | "offline" | "signed-out" | "busy" | "error";

export async function syncNow(): Promise<SyncOutcome> {
  return "done";
}

export const isSyncing = () => false;

export async function waitingCount(): Promise<number> {
  return 0;
}
