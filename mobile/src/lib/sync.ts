/**
 * Sending the queue, then refreshing the tablet's copy from the server.
 *
 * - A lead's items go in order (queue.ts). New records carry their client_ref,
 *   so a resend after a lost reply returns the same record, never a second one.
 * - Edits carry the server version they started from. If the server copy has
 *   changed, it answers 409 and the lead waits in Conflicts: nothing is overwritten.
 * - A refusal (422) parks only its lead, with the server's message, until the
 *   officer edits it. A server error is retried with growing back-off.
 * - No signal stops the run without counting against any item; 401/403 stop it too.
 */
import { File } from "expo-file-system";
import { api, ApiError, getToken, OfflineError } from "./api";
import { db, getMeta, nowIso, setMeta, type Db } from "./db";
import { changed } from "./events";
import { backoff, nextSendable, type QueueItem, type QueueKind } from "./queue";
import { enqueue, getApplication, getDocument, getLead, NOT_AVAILABLE, setSending, type LeadData } from "./store";

export type SyncOutcome = "done" | "offline" | "signed-out" | "busy" | "error";

let running: Promise<SyncOutcome> | null = null;

/** Send what is waiting, then refresh. Safe to call often: one run at a time; never rejects. */
export function syncNow(): Promise<SyncOutcome> {
  if (!running)
    running = run()
      .then(async (outcome) => {
        await setMeta("sync.error", null);
        return outcome;
      })
      .catch(async (err) => {
        await setMeta("sync.error", err instanceof Error ? err.message : String(err));
        changed();
        return "error" as const;
      })
      .finally(() => {
        running = null;
      });
  return running;
}

export const isSyncing = () => running !== null;

export async function waitingCount(): Promise<number> {
  const row = await (await db()).getFirstAsync<{ n: number }>("SELECT COUNT(*) AS n FROM queue");
  return row?.n ?? 0;
}

const stops = (err: unknown) => err instanceof ApiError && (err.status === 401 || err.status === 403);

async function run(): Promise<SyncOutcome> {
  if (!(await getToken())) return "signed-out";
  const outcome = await sendQueue();
  if (outcome !== "done") return outcome;
  try {
    await pull();
  } catch (err) {
    if (err instanceof OfflineError) return "offline";
    if (stops(err)) return "signed-out";
    throw err;
  }
  await setMeta("sync.last", nowIso());
  changed();
  return "done";
}

/** The server's refusal with its list of what is missing, so the officer knows what to fix. */
function withMissing(err: ApiError): string {
  const missing = (err.details as { missing?: Record<string, string> } | null)?.missing;
  const labels = missing && typeof missing === "object" ? Object.values(missing) : [];
  return labels.length ? `${err.message} Missing: ${labels.join(", ")}.` : err.message;
}

/** Thrown when an item cannot go yet (its lead or application has no server id): back off and retry. */
class NotYet extends Error {}

async function sendQueue(): Promise<SyncOutcome> {
  const d = await db();
  const parked = await d.getAllAsync<{ client_ref: string }>("SELECT client_ref FROM leads WHERE conflict = 1 OR parked_error IS NOT NULL");
  const blocked = new Set(parked.map((r) => r.client_ref));
  for (;;) {
    const items = await d.getAllAsync<QueueItem>("SELECT * FROM queue ORDER BY id");
    const item = nextSendable(items, blocked, Date.now());
    if (!item) return "done";
    try {
      setSending(item.id);
      try {
        await send(d, item);
      } finally {
        setSending(null);
      }
      await d.runAsync("DELETE FROM queue WHERE id = ?", item.id);
    } catch (err) {
      if (err instanceof OfflineError) return "offline";
      if (stops(err)) return "signed-out";
      blocked.add(item.lead_ref);
      if (err instanceof ApiError && err.status === 409) {
        const server = (err.details as any)?.server ?? null;
        await d.runAsync("UPDATE leads SET conflict = 1, server_data = ? WHERE client_ref = ?", JSON.stringify(server), item.lead_ref);
      } else if (err instanceof ApiError && (err.status === 422 || err.status === 404)) {
        const message = err.status === 404 ? NOT_AVAILABLE : withMissing(err);
        await d.runAsync("UPDATE leads SET parked_error = ? WHERE client_ref = ?", message, item.lead_ref);
        await d.runAsync("UPDATE queue SET last_error = ? WHERE id = ?", message, item.id);
      } else {
        const message = err instanceof Error ? err.message : String(err);
        await d.runAsync(
          "UPDATE queue SET attempts = attempts + 1, next_at = ?, last_error = ? WHERE id = ?",
          Date.now() + backoff(item.attempts),
          message,
          item.id
        );
      }
    }
    changed();
  }
}

const EDIT_BODY: Partial<Record<QueueKind, (data: LeadData) => Record<string, unknown>>> = {
  lead_details: (data) => ({ details: data.details }),
  lead_shareholders: (data) => ({ rows: data.shareholders }),
  lead_bank: (data) => ({ rows: data.bank_details }),
  lead_branch: (data) => ({ branch_id: data.branch_id }),
};

const ROUTE: Partial<Record<QueueKind, string>> = {
  lead_details: "lead_details",
  lead_shareholders: "lead_shareholders",
  lead_bank: "lead_bank",
  lead_branch: "lead_branch",
};

async function send(d: Db, item: QueueItem): Promise<void> {
  const lead = await getLead(item.lead_ref);
  if (!lead) return; // the lead is gone (deleted on the server): nothing to send
  const { data } = lead;
  const sid = lead.server_id;
  const need = <T,>(v: T | null | undefined): T => {
    if (v === null || v === undefined) throw new NotYet("Waiting for an earlier step to reach the server.");
    return v;
  };
  let reply: { lead?: any } | undefined;

  switch (item.kind) {
    case "lead_create":
      reply = await api.post("lead_create", {
        client_ref: lead.client_ref,
        customer_type: data.customer_type,
        ...(data.branch_id ? { branch_id: data.branch_id } : {}),
        details: data.details,
      });
      break;
    case "repeat_loan":
      reply = await api.post("repeat_loan", {
        client_ref: lead.client_ref,
        customer_type: data.customer_type,
        customer_id: need(data.existing_customer).id,
      });
      if (reply?.lead && reply.lead.client_ref !== lead.client_ref) {
        // The customer already had an open lead (made earlier, maybe on another tablet): the
        // server returned that one. Everything made here for the loan moves to it.
        await storeServerLead(d, reply.lead, { ownReply: true, sentItemId: item.id });
        const target = await d.getFirstAsync<{ client_ref: string }>(
          "SELECT client_ref FROM leads WHERE server_id = ? AND client_ref <> ?",
          reply.lead.id,
          lead.client_ref
        );
        if (target) {
          for (const table of ["applications", "documents", "queue"]) {
            await d.runAsync(`UPDATE ${table} SET lead_ref = ? WHERE lead_ref = ?`, target.client_ref, lead.client_ref);
          }
          await d.runAsync("DELETE FROM leads WHERE client_ref = ?", lead.client_ref);
          return;
        }
      }
      break;
    case "lead_details":
    case "lead_shareholders":
    case "lead_bank":
    case "lead_branch":
      reply = await api.post(`${ROUTE[item.kind]}/${need(sid)}`, { base_updated_at: lead.base_updated_at, ...EDIT_BODY[item.kind]!(data) });
      break;
    case "lead_location":
      reply = await api.post(`lead_location/${need(sid)}`, { latitude: data.latitude, longitude: data.longitude });
      break;
    case "lead_submit":
      reply = await api.post(`lead_submit/${need(sid)}`);
      break;
    case "application_save": {
      const app = await getApplication(need(item.item_ref));
      if (!app) return;
      const { statements, ...fields } = app.data;
      // An off-taker registered with this loan that has not reached Fundit yet (its lead_create waits in the
      // queue): send the loan without the link now, and queue it again, after that lead_create, with the link.
      // Queued before sending, so the reply does not overwrite the link kept on the tablet.
      if (fields.off_taker_lead_ref) {
        const ot = await getLead(String(fields.off_taker_lead_ref));
        if (ot && !ot.server_id) {
          delete fields.off_taker_lead_ref;
          if (!ot.parked_error) await enqueue(d, "application_save", item.lead_ref, item.item_ref);
        }
      }
      reply = await api.post(
        `application_save/${need(sid)}`,
        app.server_id
          ? { application_id: app.server_id, base_updated_at: app.base_updated_at, data: fields }
          : { client_ref: app.client_ref, data: fields }
      );
      break;
    }
    case "application_statements": {
      const app = await getApplication(need(item.item_ref));
      if (!app) return;
      reply = await api.post(`application_statements/${need(app.server_id)}`, { rows: app.data.statements ?? [] });
      break;
    }
    case "application_delete": {
      const app = await getApplication(need(item.item_ref));
      if (!app?.server_id) return;
      reply = await api.post(`application_delete/${app.server_id}`);
      await d.runAsync("DELETE FROM applications WHERE client_ref = ?", app.client_ref);
      break;
    }
    case "document_upload": {
      const doc = await getDocument(need(item.item_ref));
      if (!doc || doc.server_id || !doc.uri) return;
      const form = new FormData();
      // Expo's fetch (which replaces React Native's) sends a file only as an expo-file-system File, whose
      // bytes it reads; React Native's {uri, name, type} is refused before anything leaves the tablet.
      form.append("file", new File(doc.uri) as unknown as Blob);
      form.append("doc_type", doc.doc_type);
      form.append("client_ref", doc.client_ref);
      if (doc.application_ref) form.append("application_id", String(need((await getApplication(doc.application_ref))?.server_id)));
      if (doc.shareholder_id !== null) form.append("shareholder_id", String(doc.shareholder_id));
      reply = await api.upload(`document_upload/${need(sid)}`, form);
      // The server has it: the photo leaves the tablet.
      try {
        const file = new File(doc.uri);
        if (file.exists) file.delete();
      } catch {
        /* already gone */
      }
      await d.runAsync("UPDATE documents SET uri = NULL WHERE client_ref = ?", doc.client_ref);
      break;
    }
  }
  if (reply?.lead) await storeServerLead(d, reply.lead, { ownReply: true, sentItemId: item.id });
}

const EDITABLE: [keyof LeadData, QueueKind[]][] = [
  ["details", ["lead_create", "lead_details"]],
  ["branch_id", ["lead_create", "lead_branch"]],
  ["shareholders", ["lead_shareholders"]],
  ["bank_details", ["lead_bank"]],
  ["latitude", ["lead_location"]],
  ["longitude", ["lead_location"]],
];

/**
 * Takes the server's copy of a lead, keeping any part the officer changed that
 * has not been sent yet. A reply to our own request moves the base version on;
 * a refresh does not while edits wait, so they still meet a 409 if someone
 * else changed the lead meanwhile.
 */
export async function storeServerLead(d: Db, server: any, opts: { ownReply: boolean; sentItemId?: number } = { ownReply: false }) {
  const byRef = server.client_ref ? await getLead(server.client_ref) : null;
  const bySid = byRef ? null : await d.getFirstAsync<{ client_ref: string }>("SELECT client_ref FROM leads WHERE server_id = ?", server.id);
  const ref: string = byRef?.client_ref ?? bySid?.client_ref ?? server.client_ref ?? `srv-${server.id}`;
  const local = byRef ?? (bySid ? await getLead(bySid.client_ref) : null);

  if (server.status === "deleted") {
    for (const table of ["queue", "applications", "documents"]) await d.runAsync(`DELETE FROM ${table} WHERE lead_ref = ?`, ref);
    await d.runAsync("DELETE FROM leads WHERE client_ref = ?", ref);
    return;
  }

  const waiting = await d.getAllAsync<{ kind: QueueKind; item_ref: string | null }>(
    "SELECT kind, item_ref FROM queue WHERE lead_ref = ? AND id IS NOT ?",
    ref,
    opts.sentItemId ?? null
  );
  const waitingKinds = new Set(waiting.map((w) => w.kind));
  const { applications = [], documents = [], ...fields } = server;
  const data: LeadData = { ...(fields as LeadData) };
  if (local) {
    for (const [key, kinds] of EDITABLE) if (kinds.some((k) => waitingKinds.has(k))) (data as any)[key] = (local.data as any)[key];
  }
  const editsWait = waiting.some((w) => w.kind in EDIT_BODY);
  const base = local && editsWait && !opts.ownReply ? local.base_updated_at : server.updated_at;

  await d.runAsync(
    `INSERT INTO leads (client_ref, server_id, status, data, base_updated_at, comment, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)
     ON CONFLICT(client_ref) DO UPDATE SET server_id = excluded.server_id, status = excluded.status, data = excluded.data,
       base_updated_at = excluded.base_updated_at, comment = excluded.comment, updated_at = excluded.updated_at`,
    ref,
    server.id,
    server.status,
    JSON.stringify(data),
    base,
    server.comment ?? null,
    nowIso()
  );

  // Applications: the server's list, except those with edits still waiting.
  const appsWaiting = new Set(waiting.filter((w) => w.item_ref && w.kind.startsWith("application_")).map((w) => w.item_ref));
  const keptApps = new Set<string>();
  const appRefById = new Map<number, string>();
  for (const sa of applications) {
    const found = await d.getFirstAsync<{ client_ref: string }>(
      "SELECT client_ref FROM applications WHERE client_ref = ? OR server_id = ?",
      sa.client_ref ?? null,
      sa.id
    );
    const aref = found?.client_ref ?? sa.client_ref ?? `srv-app-${sa.id}`;
    keptApps.add(aref);
    appRefById.set(sa.id, aref);
    if (appsWaiting.has(aref)) {
      await d.runAsync(
        "UPDATE applications SET server_id = ?, status = COALESCE(NULLIF(status, 'deleting'), ?), base_updated_at = CASE WHEN ? THEN ? ELSE base_updated_at END WHERE client_ref = ?",
        sa.id,
        sa.status,
        opts.ownReply ? 1 : 0,
        sa.updated_at,
        aref
      );
      continue;
    }
    await d.runAsync(
      `INSERT INTO applications (client_ref, lead_ref, server_id, status, data, base_updated_at) VALUES (?, ?, ?, ?, ?, ?)
       ON CONFLICT(client_ref) DO UPDATE SET server_id = excluded.server_id, status = excluded.status, data = excluded.data, base_updated_at = excluded.base_updated_at`,
      aref,
      ref,
      sa.id,
      sa.status,
      JSON.stringify(sa),
      sa.updated_at
    );
  }
  for (const a of await d.getAllAsync<{ client_ref: string; server_id: number | null }>("SELECT client_ref, server_id FROM applications WHERE lead_ref = ?", ref)) {
    if (a.server_id && !keptApps.has(a.client_ref) && !appsWaiting.has(a.client_ref)) await d.runAsync("DELETE FROM applications WHERE client_ref = ?", a.client_ref);
  }

  // Documents: the server's list; photos still waiting to upload stay as they are.
  const keptDocs = new Set<string>();
  for (const sd of documents) {
    const found = await d.getFirstAsync<{ client_ref: string }>("SELECT client_ref FROM documents WHERE client_ref = ? OR server_id = ?", sd.client_ref ?? null, sd.id);
    const dref = found?.client_ref ?? sd.client_ref ?? `srv-doc-${sd.id}`;
    keptDocs.add(dref);
    await d.runAsync(
      `INSERT INTO documents (client_ref, lead_ref, application_ref, shareholder_id, doc_type, server_id, file_name) VALUES (?, ?, ?, ?, ?, ?, ?)
       ON CONFLICT(client_ref) DO UPDATE SET server_id = excluded.server_id, file_name = excluded.file_name, doc_type = excluded.doc_type,
         shareholder_id = excluded.shareholder_id`,
      dref,
      ref,
      sd.application_id ? appRefById.get(sd.application_id) ?? null : null,
      sd.shareholder_id ?? null,
      sd.doc_type,
      sd.id,
      sd.file_name ?? null
    );
  }
  for (const doc of await d.getAllAsync<{ client_ref: string; server_id: number | null }>("SELECT client_ref, server_id FROM documents WHERE lead_ref = ?", ref)) {
    if (doc.server_id && !keptDocs.has(doc.client_ref)) await d.runAsync("DELETE FROM documents WHERE client_ref = ?", doc.client_ref);
  }
}

/** bootstrap on a tablet that has never synced (or was wiped), refresh after that. */
async function pull() {
  const d = await db();
  const since = await getMeta("last_sync");
  const res: any = since ? await api.get(`refresh?since=${encodeURIComponent(since)}`) : await api.get("bootstrap");
  await d.withTransactionAsync(async () => {
    if (res.lookups) {
      for (const [key, value] of Object.entries(res.lookups)) {
        await d.runAsync("INSERT INTO lookups (key, data) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET data = excluded.data", key, JSON.stringify(value));
      }
    }
    if (Array.isArray(res.customers)) {
      await d.runAsync("DELETE FROM customers");
      for (const c of res.customers) await d.runAsync("INSERT OR REPLACE INTO customers (id, type, data) VALUES (?, ?, ?)", c.id, c.type, JSON.stringify(c));
    }
    for (const lead of res.leads ?? []) await storeServerLead(d, lead);
    if (res.dashboard) await setMeta("dashboard", JSON.stringify(res.dashboard));
    await setMeta("last_sync", res.server_time);
  });
}

/** The officer's choice on the conflict screen. */
export async function resolveConflict(clientRef: string, keep: "mine" | "server"): Promise<void> {
  const d = await db();
  const lead = await getLead(clientRef);
  if (!lead?.conflict) return;
  const server = lead.server_data;
  await d.withTransactionAsync(async () => {
    if (keep === "mine" || !server) {
      // Send mine again, on top of the server's latest version.
      if (server) {
        await d.runAsync("UPDATE leads SET base_updated_at = ? WHERE client_ref = ?", server.updated_at, clientRef);
        for (const sa of server.applications ?? []) {
          await d.runAsync("UPDATE applications SET base_updated_at = ? WHERE lead_ref = ? AND server_id = ?", sa.updated_at, clientRef, sa.id);
        }
      }
    } else {
      await d.runAsync(
        "DELETE FROM queue WHERE lead_ref = ? AND kind IN ('lead_details', 'lead_shareholders', 'lead_bank', 'lead_branch', 'application_save', 'application_statements')",
        clientRef
      );
      await storeServerLead(d, server, { ownReply: true });
    }
    await d.runAsync("UPDATE leads SET conflict = 0, server_data = NULL WHERE client_ref = ?", clientRef);
    await d.runAsync("UPDATE queue SET attempts = 0, next_at = 0 WHERE lead_ref = ?", clientRef);
  });
  changed();
}
