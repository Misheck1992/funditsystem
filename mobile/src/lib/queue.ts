/**
 * Which queued item goes next. Pure, so it is tested without a device.
 *
 * Items go oldest first. A lead's items go strictly in order: while its
 * earliest item cannot go (parked by a refusal, in conflict, or waiting out a
 * back-off), its later items wait too. Other leads carry on.
 */
export type QueueKind =
  | "lead_create"
  | "lead_details"
  | "lead_shareholders"
  | "lead_bank"
  | "lead_branch"
  | "lead_location"
  | "application_save"
  | "application_delete"
  | "application_statements"
  | "document_upload"
  | "lead_submit"
  | "repeat_loan";

export interface QueueItem {
  id: number;
  kind: QueueKind;
  lead_ref: string;
  item_ref: string | null;
  attempts: number;
  next_at: number;
  last_error: string | null;
}

export function nextSendable(items: QueueItem[], parkedLeads: Set<string>, now: number): QueueItem | null {
  const seen = new Set<string>();
  for (const item of [...items].sort((a, b) => a.id - b.id)) {
    if (seen.has(item.lead_ref)) continue; // an earlier item of this lead comes first
    seen.add(item.lead_ref);
    if (parkedLeads.has(item.lead_ref) || item.next_at > now) continue;
    return item;
  }
  return null;
}

/** Growing wait after a failure the officer cannot fix (server error): 5 s doubling, at most 15 min. */
export const backoff = (attempts: number) => Math.min(5_000 * 2 ** attempts, 15 * 60_000);
