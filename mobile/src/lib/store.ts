/**
 * The officer's work on the tablet. Every save is local first and queues what
 * the server must hear; sync.ts sends it. What a queued item sends is read from
 * the store when it goes, so several edits to one step go as one request.
 */
import * as Crypto from "expo-crypto";
import { File } from "expo-file-system";
import { db, nowIso, type Db } from "./db";
import { changed } from "./events";
import type { QueueKind } from "./queue";

export type CustomerType = "individual" | "business";

/** A lead as the tablet holds it: the server's Lead fields, minus applications and documents (own tables). */
export interface LeadData {
  customer_type: CustomerType;
  applicant_kind: "new" | "existing";
  reference: string | null;
  branch_id: number | null;
  latitude: number | null;
  longitude: number | null;
  details: Record<string, any>;
  shareholders: Record<string, any>[];
  bank_details: Record<string, any>[];
  missing: Record<string, string>;
  comment: string | null;
  events: { action: string; comment: string | null; at: string; actor_name: string | null }[];
  existing_customer: { type: string; id: number; name: string } | null;
  updated_at?: string;
}

export interface LocalLead {
  client_ref: string;
  server_id: number | null;
  status: string;
  data: LeadData;
  base_updated_at: string | null;
  server_data: any | null;
  conflict: number;
  parked_error: string | null;
  comment: string | null;
  updated_at: string;
}

export interface LocalApplication {
  client_ref: string;
  lead_ref: string;
  server_id: number | null;
  status: string | null;
  data: Record<string, any>;
  base_updated_at: string | null;
}

export interface LocalDocument {
  client_ref: string;
  lead_ref: string;
  application_ref: string | null;
  /** The shareholder's server id, for a shareholder's ID file. */
  shareholder_id: number | null;
  doc_type: string;
  uri: string | null;
  bytes: number | null;
  server_id: number | null;
  file_name: string | null;
}

export type LeadStep = "details" | "shareholders" | "bank" | "branch" | "location";

const STEP_KIND: Record<LeadStep, QueueKind> = {
  details: "lead_details",
  shareholders: "lead_shareholders",
  bank: "lead_bank",
  branch: "lead_branch",
  location: "lead_location",
};

export const newRef = () => Crypto.randomUUID();

export const emptyLead = (customer_type: CustomerType): LeadData => ({
  customer_type,
  applicant_kind: "new",
  reference: null,
  branch_id: null,
  latitude: null,
  longitude: null,
  details: {},
  shareholders: [],
  bank_details: [],
  missing: {},
  comment: null,
  events: [],
  existing_customer: null,
});

const json = (v: unknown) => JSON.stringify(v ?? null);

function leadRow(row: any): LocalLead | null {
  if (!row) return null;
  return { ...row, data: JSON.parse(row.data), server_data: row.server_data ? JSON.parse(row.server_data) : null };
}

const appRow = (row: any): LocalApplication => ({ ...row, data: JSON.parse(row.data) });

export async function getLead(ref: string): Promise<LocalLead | null> {
  return leadRow(await (await db()).getFirstAsync("SELECT * FROM leads WHERE client_ref = ?", ref));
}

export async function getApplication(ref: string): Promise<LocalApplication | null> {
  const row = await (await db()).getFirstAsync("SELECT * FROM applications WHERE client_ref = ?", ref);
  return row ? appRow(row) : null;
}

export async function getDocument(ref: string): Promise<LocalDocument | null> {
  return (await (await db()).getFirstAsync<LocalDocument>("SELECT * FROM documents WHERE client_ref = ?", ref)) ?? null;
}

export async function applicationsOf(leadRef: string): Promise<LocalApplication[]> {
  const rows = await (await db()).getAllAsync("SELECT * FROM applications WHERE lead_ref = ? AND (status IS NULL OR status <> 'deleting') ORDER BY rowid", leadRef);
  return rows.map(appRow);
}

export async function documentsOf(leadRef: string): Promise<LocalDocument[]> {
  return (await db()).getAllAsync<LocalDocument>("SELECT * FROM documents WHERE lead_ref = ? ORDER BY rowid", leadRef);
}

/**
 * The queue item being sent right now. It read its data before the request went,
 * so a later edit must not count on it: the edit gets an item of its own.
 */
let sendingItem: number | null = null;
export const setSending = (id: number | null) => {
  sendingItem = id;
};

/** Queues kind for the lead, unless the same item is already waiting (it will read the latest data). */
export async function enqueue(d: Db, kind: QueueKind, leadRef: string, itemRef: string | null = null, coalesce = true) {
  if (coalesce) {
    const existing = await d.getFirstAsync(
      "SELECT id FROM queue WHERE kind = ? AND lead_ref = ? AND item_ref IS ? AND id IS NOT ?",
      kind,
      leadRef,
      itemRef,
      sendingItem
    );
    if (existing) return;
  }
  await d.runAsync("INSERT INTO queue (kind, lead_ref, item_ref) VALUES (?, ?, ?)", kind, leadRef, itemRef);
}

const pending = async (d: Db, leadRef: string, kind: QueueKind) =>
  !!(await d.getFirstAsync("SELECT id FROM queue WHERE lead_ref = ? AND kind = ? AND id IS NOT ?", leadRef, kind, sendingItem));

/**
 * The officer changed the lead: a refusal it was parked on may now pass, so try its items again.
 * A submit still waiting is dropped: what was submitted has changed, so it is submitted again.
 */
async function release(d: Db, leadRef: string) {
  await d.runAsync("UPDATE leads SET parked_error = NULL WHERE client_ref = ?", leadRef);
  await d.runAsync("UPDATE queue SET attempts = 0, next_at = 0, last_error = NULL WHERE lead_ref = ?", leadRef);
  await d.runAsync("DELETE FROM queue WHERE lead_ref = ? AND kind = 'lead_submit'", leadRef);
}

async function insertLead(d: Db, ref: string, data: LeadData) {
  await d.runAsync("INSERT INTO leads (client_ref, status, data, updated_at) VALUES (?, 'draft', ?, ?)", ref, json(data), nowIso());
}

/** A new lead, made on the tablet. Its details (and branch) travel with lead_create. */
export async function createLead(customerType: CustomerType, details: Record<string, any>, branchId: number | null = null): Promise<string> {
  const d = await db();
  const ref = newRef();
  await d.withTransactionAsync(async () => {
    await insertLead(d, ref, { ...emptyLead(customerType), details, branch_id: branchId });
    await enqueue(d, "lead_create", ref);
  });
  changed();
  return ref;
}

/** Saves one step of the lead form locally and queues it. */
export async function saveLeadDraft(ref: string, patch: Partial<LeadData>, step: LeadStep): Promise<void> {
  const d = await db();
  const lead = await getLead(ref);
  if (!lead) throw new Error("This lead is no longer on the tablet.");
  await d.withTransactionAsync(async () => {
    await d.runAsync("UPDATE leads SET data = ?, updated_at = ? WHERE client_ref = ?", json({ ...lead.data, ...patch }), nowIso(), ref);
    await release(d, ref);
    // Not sent yet: lead_create will carry the details and the branch itself.
    const carried = (step === "details" || step === "branch") && (await pending(d, ref, "lead_create"));
    if (!carried) await enqueue(d, STEP_KIND[step], ref);
  });
  changed();
}

/** Saves an application (new when appRef is null) and its statements. Returns its ref. */
/** The loan that names this lead as the off-taker it registers, if any (to lead the officer back to it). */
export async function loanNamingOffTaker(offTakerRef: string): Promise<LocalApplication | null> {
  const rows = await (await db()).getAllAsync("SELECT * FROM applications WHERE data LIKE ?", `%${offTakerRef}%`);
  return rows.map(appRow).find((a) => a.data.off_taker_lead_ref === offTakerRef && a.status !== "deleted") ?? null;
}

export async function saveApplication(leadRef: string, appRef: string | null, data: Record<string, any>): Promise<string> {
  const d = await db();
  const ref = appRef ?? newRef();
  await d.withTransactionAsync(async () => {
    if (appRef) await d.runAsync("UPDATE applications SET data = ? WHERE client_ref = ?", json(data), ref);
    else await d.runAsync("INSERT INTO applications (client_ref, lead_ref, status, data) VALUES (?, ?, 'draft', ?)", ref, leadRef, json(data));
    await release(d, leadRef);
    await enqueue(d, "application_save", leadRef, ref);
    if (Array.isArray(data.statements)) await enqueue(d, "application_statements", leadRef, ref);
  });
  changed();
  return ref;
}

export async function deleteApplication(appRef: string): Promise<void> {
  const d = await db();
  const app = await getApplication(appRef);
  if (!app) return;
  await d.withTransactionAsync(async () => {
    await d.runAsync("DELETE FROM queue WHERE item_ref = ? AND kind IN ('application_save', 'application_statements')", appRef);
    if (app.server_id) {
      await d.runAsync("UPDATE applications SET status = 'deleting' WHERE client_ref = ?", appRef);
      await enqueue(d, "application_delete", app.lead_ref, appRef);
    } else {
      // The server never had it.
      await d.runAsync("DELETE FROM applications WHERE client_ref = ?", appRef);
    }
  });
  changed();
}

/** A photo or file already in the tablet's documents folder (Task 8 compresses and places it). */
export async function addDocument(
  leadRef: string,
  doc: { doc_type: string; uri: string; bytes: number; application_ref?: string | null; shareholder_id?: number | null }
): Promise<string> {
  const d = await db();
  const ref = newRef();
  await d.withTransactionAsync(async () => {
    await d.runAsync(
      "INSERT INTO documents (client_ref, lead_ref, application_ref, shareholder_id, doc_type, uri, bytes) VALUES (?, ?, ?, ?, ?, ?, ?)",
      ref,
      leadRef,
      doc.application_ref ?? null,
      doc.shareholder_id ?? null,
      doc.doc_type,
      doc.uri,
      doc.bytes
    );
    await release(d, leadRef);
    await enqueue(d, "document_upload", leadRef, ref, false);
  });
  changed();
  return ref;
}

/** Submit for review: goes after everything already queued for the lead. */
export async function submitLead(ref: string): Promise<void> {
  const d = await db();
  await d.withTransactionAsync(async () => {
    await d.runAsync("DELETE FROM queue WHERE lead_ref = ? AND kind = 'lead_submit'", ref);
    await enqueue(d, "lead_submit", ref, null, false);
  });
  changed();
}

/**
 * A repeat loan for one of the officer's own customers. If the tablet already
 * holds an open repeat loan for that customer, that lead is opened instead
 * (the server would fold a second one into it anyway).
 */
export async function startRepeatLoan(customer: { id: number; type: string; name: string }): Promise<{ ref: string; existing: boolean }> {
  const d = await db();
  const open = await d.getAllAsync<any>("SELECT * FROM leads WHERE status IN ('draft', 'sent_back')");
  const same = open
    .map(leadRow)
    .find((l) => l && l.data.applicant_kind === "existing" && l.data.existing_customer?.id === customer.id && l.data.existing_customer?.type === customer.type);
  if (same) return { ref: same.client_ref, existing: true };
  const ref = newRef();
  const customer_type: CustomerType = customer.type === "business" ? "business" : "individual";
  await d.withTransactionAsync(async () => {
    await insertLead(d, ref, {
      ...emptyLead(customer_type),
      applicant_kind: "existing",
      existing_customer: { type: customer.type, id: customer.id, name: customer.name },
    });
    await enqueue(d, "repeat_loan", ref);
  });
  changed();
  return { ref, existing: false };
}

/** A lead the officer may throw away: the server never took it, or no longer lets them have it. */
export const discardable = (lead: Pick<LocalLead, "server_id" | "parked_error">) => !!lead.parked_error && (lead.server_id === null || lead.parked_error === NOT_AVAILABLE);

export const NOT_AVAILABLE = "This lead is no longer available to you.";

/** Removes a refused lead and everything waiting for it, so it cannot block sign-out for good. */
export async function discardLead(ref: string): Promise<void> {
  const d = await db();
  const lead = await getLead(ref);
  if (!lead || !discardable(lead)) return;
  for (const doc of await documentsOf(ref)) {
    try {
      if (doc.uri) new File(doc.uri).delete();
    } catch {
      /* already gone */
    }
  }
  await d.withTransactionAsync(async () => {
    for (const table of ["queue", "applications", "documents"]) await d.runAsync(`DELETE FROM ${table} WHERE lead_ref = ?`, ref);
    await d.runAsync("DELETE FROM leads WHERE client_ref = ?", ref);
  });
  changed();
}

export type LeadState = "draft" | "waiting" | "sent_back" | "submitted" | "approved" | "rejected";

/** The home screen's lists. "waiting" is anything with work still on the tablet, including refusals and conflicts. */
export async function leadsByState(): Promise<Record<LeadState, LocalLead[]>> {
  const d = await db();
  const rows = (await d.getAllAsync("SELECT * FROM leads ORDER BY updated_at DESC")).map((r) => leadRow(r)!);
  const queued = new Set((await d.getAllAsync<{ lead_ref: string }>("SELECT DISTINCT lead_ref FROM queue")).map((r) => r.lead_ref));
  const out: Record<LeadState, LocalLead[]> = { draft: [], waiting: [], sent_back: [], submitted: [], approved: [], rejected: [] };
  for (const lead of rows) {
    if (queued.has(lead.client_ref) || lead.conflict || lead.parked_error) out.waiting.push(lead);
    else if (lead.status in out) out[lead.status as LeadState].push(lead);
  }
  return out;
}

/** The server's lists (branches, products, enums, required fields…), as last downloaded. */
export async function getLookups(): Promise<import("./forms").Lookups> {
  const rows = await (await db()).getAllAsync<{ key: string; data: string }>("SELECT key, data FROM lookups");
  return Object.fromEntries(rows.map((r) => [r.key, JSON.parse(r.data)]));
}

/** The officer's own customers, for repeat loans. */
export async function getCustomers(): Promise<import("./applications").Customer[]> {
  const rows = await (await db()).getAllAsync<{ data: string }>("SELECT data FROM customers");
  return rows.map((r) => JSON.parse(r.data)).sort((a, b) => String(a.name).localeCompare(String(b.name)));
}

export interface Dashboard {
  submitted_total: number;
  submitted_month: number;
  approved_month: number;
  rejected: number;
  sent_back: number;
}

/** "My performance", as the server counted it at the last sync. */
export async function getDashboard(): Promise<Dashboard | null> {
  const row = await (await db()).getFirstAsync<{ value: string }>("SELECT value FROM meta WHERE key = 'dashboard'");
  return row?.value ? JSON.parse(row.value) : null;
}

/** How a lead is named in lists: the customer's name, else its reference. */
export function leadName(lead: Pick<LocalLead, "data">): string {
  const { data } = lead;
  if (data.existing_customer?.name) return data.existing_customer.name;
  const d = data.details ?? {};
  const name = data.customer_type === "business" ? d.EntityName : [d.Firstname, d.Lastname].filter(Boolean).join(" ");
  return (name && String(name).trim()) || data.reference || "New lead (no name yet)";
}

export interface QueueRowView {
  id: number;
  kind: string;
  lead_ref: string;
  lead_name: string;
  attempts: number;
  next_at: number;
  last_error: string | null;
  /** Minutes until the next try after a failure; 0 when it goes on the next run. */
  retry_minutes: number;
}

/** The send queue, for the Sync screen. */
export async function queueItems(): Promise<QueueRowView[]> {
  const d = await db();
  const rows = await d.getAllAsync<any>("SELECT q.*, l.data AS lead_data FROM queue q LEFT JOIN leads l ON l.client_ref = q.lead_ref ORDER BY q.id");
  const now = Date.now();
  return rows.map(({ lead_data, ...q }) => ({
    ...q,
    lead_name: lead_data ? leadName({ data: JSON.parse(lead_data) }) : "Removed lead",
    retry_minutes: q.next_at > now ? Math.ceil((q.next_at - now) / 60000) : 0,
  }));
}

/** Try every waiting item again now (clears back-off). Parked and conflicting leads still wait for the officer. */
export async function retryAll(): Promise<void> {
  await (await db()).runAsync("UPDATE queue SET attempts = 0, next_at = 0");
  changed();
}
