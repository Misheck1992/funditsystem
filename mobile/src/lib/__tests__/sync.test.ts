jest.mock("expo-secure-store", () => require("./mocks").secureStoreMock());
jest.mock("expo-crypto", () => require("./mocks").cryptoMock());
jest.mock("expo-sqlite", () => ({
  openDatabaseAsync: async () => require("./sqlite").nodeSqlite(),
  deleteDatabaseAsync: async () => {},
}));
const mockFileDelete = jest.fn();
jest.mock("expo-file-system", () => ({
  Paths: { document: "file:///doc/" },
  Directory: jest.fn().mockImplementation(() => ({ exists: false, create: jest.fn() })),
  File: jest.fn().mockImplementation((uri: string) => ({ uri, exists: true, delete: mockFileDelete })),
}));
jest.mock("../api", () => {
  const real = jest.requireActual("../api");
  return { ...real, getToken: jest.fn(async () => "tok"), api: { get: jest.fn(), post: jest.fn(), upload: jest.fn() } };
});

import { api, ApiError, OfflineError } from "../api";
import { db, getMeta, setMeta, wipeDatabase } from "../db";
import { addDocument, createLead, getLead, saveLeadDraft, submitLead } from "../store";
import { resolveConflict, syncNow, waitingCount } from "../sync";
import { clearSecure } from "./mocks";

const post = api.post as jest.Mock;
const get = api.get as jest.Mock;
const upload = api.upload as jest.Mock;

const serverLead = (id: number, client_ref: string, updated_at: string, extra: object = {}) => ({
  id,
  client_ref,
  reference: `LD${id}`,
  customer_type: "individual",
  applicant_kind: "new",
  status: "draft",
  branch_id: null,
  latitude: null,
  longitude: null,
  updated_at,
  details: { Firstname: "Ann" },
  shareholders: [],
  bank_details: [],
  applications: [],
  documents: [],
  missing: {},
  comment: null,
  events: [],
  existing_customer: null,
  ...extra,
});

const pull = { server_time: "2026-12-05 10:00:00", leads: [], customers: [], dashboard: { submitted_total: 0 } };

beforeEach(async () => {
  clearSecure();
  jest.clearAllMocks();
  await wipeDatabase();
  await setMeta("last_sync", "2026-12-05 09:00:00");
  get.mockResolvedValue(pull);
});

it("lead_create stores the server id, and later items use it in their route", async () => {
  const ref = await createLead("individual", { Firstname: "Ann" });
  await saveLeadDraft(ref, { bank_details: [{ account_name: "Ann", account_number: "1", bank_name: "ZB", bank_branch: "Lusaka" }] }, "bank");
  post.mockImplementation(async (path: string) => {
    if (path === "lead_create") return { lead: serverLead(41, ref, "t1") };
    if (path === "lead_bank/41") return { lead: serverLead(41, ref, "t2") };
    throw new Error("unexpected " + path);
  });
  expect(await syncNow()).toBe("done");
  expect(post.mock.calls.map((c) => c[0])).toEqual(["lead_create", "lead_bank/41"]);
  expect(post.mock.calls[0][1]).toMatchObject({ client_ref: ref, customer_type: "individual", details: { Firstname: "Ann" } });
  expect(post.mock.calls[1][1]).toMatchObject({ base_updated_at: "t1", rows: [{ account_number: "1" }] });
  const lead = await getLead(ref);
  expect([lead?.server_id, lead?.base_updated_at]).toEqual([41, "t2"]);
  expect(await waitingCount()).toBe(0);
});

it("edits made before lead_create went are sent with it, not as a separate item", async () => {
  const ref = await createLead("individual", { Firstname: "Ann" });
  await saveLeadDraft(ref, { details: { Firstname: "Ann", Lastname: "Phiri" } }, "details");
  expect(await waitingCount()).toBe(1);
  post.mockResolvedValue({ lead: serverLead(41, ref, "t1") });
  await syncNow();
  expect(post.mock.calls[0][1].details).toEqual({ Firstname: "Ann", Lastname: "Phiri" });
});

it("a 409 marks the conflict with the server copy and is not retried", async () => {
  const ref = await createLead("individual", {});
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  await syncNow();
  await saveLeadDraft(ref, { details: { Lastname: "Mine" } }, "details");
  const server = serverLead(41, ref, "t9", { details: { Lastname: "Theirs" } });
  post.mockRejectedValueOnce(new ApiError(409, "conflict", "Changed", { server }));
  await syncNow();
  let lead = await getLead(ref);
  expect(lead?.conflict).toBe(1);
  expect(lead?.server_data?.details.Lastname).toBe("Theirs");
  post.mockClear();
  await syncNow();
  expect(post).not.toHaveBeenCalled();

  // Keep mine: resent on top of the server's latest copy.
  await resolveConflict(ref, "mine");
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t10", { details: { Lastname: "Mine" } }) });
  await syncNow();
  expect(post.mock.calls[0]).toEqual(["lead_details/41", { base_updated_at: "t9", details: { Lastname: "Mine" } }]);
  lead = await getLead(ref);
  expect([lead?.conflict, lead?.data.details.Lastname]).toEqual([0, "Mine"]);
});

it("keep the server's copy drops my pending edit", async () => {
  const ref = await createLead("individual", {});
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  await syncNow();
  await saveLeadDraft(ref, { details: { Lastname: "Mine" } }, "details");
  post.mockRejectedValueOnce(new ApiError(409, "conflict", "Changed", { server: serverLead(41, ref, "t9", { details: { Lastname: "Theirs" } }) }));
  await syncNow();
  await resolveConflict(ref, "server");
  const lead = await getLead(ref);
  expect([lead?.conflict, lead?.data.details.Lastname, lead?.base_updated_at]).toEqual([0, "Theirs", "t9"]);
  expect(await waitingCount()).toBe(0);
});

it("a retry after no signal sends the same client_ref", async () => {
  const ref = await createLead("individual", {});
  post.mockRejectedValueOnce(new OfflineError());
  expect(await syncNow()).toBe("offline");
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  expect(await syncNow()).toBe("done");
  expect(post.mock.calls.map((c) => c[1].client_ref)).toEqual([ref, ref]);
});

it("a 422 parks only its lead; the other lead keeps sending", async () => {
  const a = await createLead("individual", {});
  const b = await createLead("individual", {});
  post.mockImplementation(async (path: string, body: any) => {
    if (body.client_ref === a) throw new ApiError(422, "rule", "Choose a valid branch.");
    return { lead: serverLead(42, b, "t1") };
  });
  await syncNow();
  expect((await getLead(a))?.parked_error).toBe("Choose a valid branch.");
  expect((await getLead(b))?.server_id).toBe(42);
  post.mockClear();
  await syncNow();
  expect(post).not.toHaveBeenCalled();
  // Editing the lead releases it.
  await saveLeadDraft(a, { details: { Firstname: "Fixed" } }, "details");
  expect((await getLead(a))?.parked_error).toBeNull();
});

it("a failed submit is dropped when the lead is edited, so it is submitted again after the fix", async () => {
  const ref = await createLead("individual", {});
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  await syncNow();
  await submitLead(ref);
  post.mockRejectedValueOnce(new ApiError(422, "rule", "Complete the missing items before submitting.", { missing: { Lastname: "Last name", application: "At least one loan application" } }));
  await syncNow();
  // The officer sees what the server says is missing, not only that something is.
  expect((await getLead(ref))?.parked_error).toBe("Complete the missing items before submitting. Missing: Last name, At least one loan application.");
  await saveLeadDraft(ref, { details: { Lastname: "Phiri" } }, "details");
  const d = await db();
  const kinds = (await d.getAllAsync<{ kind: string }>("SELECT kind FROM queue ORDER BY id")).map((r) => r.kind);
  expect(kinds).toEqual(["lead_details"]);
});

it("a document uploads with its server ids and its photo is deleted afterwards", async () => {
  // The tablet's FormData keeps each part as given (Node's would turn the file object into text).
  const realFormData = global.FormData;
  (global as any).FormData = class {
    _parts: [string, unknown][] = [];
    append(k: string, v: unknown) {
      this._parts.push([k, v]);
    }
  };
  const ref = await createLead("individual", {});
  await addDocument(ref, { doc_type: "id_front", uri: "file:///doc/field-docs/a.jpg", bytes: 1000 });
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  upload.mockImplementation(async () => ({
    lead: serverLead(41, ref, "t2", { documents: [{ id: 9, client_ref: "x", doc_type: "id_front", application_id: null, shareholder_id: null, file_name: "a.jpg" }] }),
  }));
  await syncNow();
  expect(upload.mock.calls[0][0]).toBe("document_upload/41");
  // Expo's fetch sends a file only as an expo-file-system File (it reads its bytes); a bare
  // {uri, name, type} is refused on the tablet before anything is sent.
  const form = upload.mock.calls[0][1];
  const parts: [string, any][] = (form as any)._parts ?? [...(form as any).entries()];
  const file = parts.find(([k]) => k === "file")![1];
  expect(file.uri).toBe("file:///doc/field-docs/a.jpg");
  expect(typeof file.delete).toBe("function"); // the File object itself, not a plain descriptor
  expect(mockFileDelete).toHaveBeenCalled();
  expect(await waitingCount()).toBe(0);
  global.FormData = realFormData;
});

it("refresh removes a lead the server deleted", async () => {
  const ref = await createLead("individual", {});
  post.mockResolvedValueOnce({ lead: serverLead(41, ref, "t1") });
  get.mockResolvedValueOnce({ ...pull, leads: [{ id: 41, client_ref: ref, status: "deleted" }] });
  await syncNow();
  expect(get.mock.calls[0][0]).toBe("refresh?since=" + encodeURIComponent("2026-12-05 09:00:00"));
  expect(await getLead(ref)).toBeNull();
  expect(await getMeta("last_sync")).toBe("2026-12-05 10:00:00");
});

it("bootstrap fills lookups, customers, the dashboard and the officer's leads", async () => {
  await setMeta("last_sync", null);
  get.mockResolvedValueOnce({
    server_time: "2026-12-05 10:00:00",
    lookups: { branches: [{ id: 1, code: "B01", name: "Main" }], doc_types: ["id_front"] },
    leads: [serverLead(50, "from-other-tablet", "t1", { status: "submitted" }), serverLead(51, null as any, "t1")],
    customers: [{ id: 1, type: "individual", name: "Mine Customer", id_number: "1", phone: "0977", branch: "B01", approval_status: "Approved" }],
    dashboard: { submitted_total: 3, submitted_month: 1, approved_month: 1, rejected: 0, sent_back: 0 },
  });
  await syncNow();
  expect(get.mock.calls[0][0]).toBe("bootstrap");
  const d = await db();
  expect(JSON.parse((await d.getFirstAsync<{ data: string }>("SELECT data FROM lookups WHERE key = 'branches'"))!.data)[0].name).toBe("Main");
  expect((await d.getAllAsync("SELECT * FROM customers")).length).toBe(1);
  expect(JSON.parse((await getMeta("dashboard"))!).submitted_total).toBe(3);
  expect((await getLead("from-other-tablet"))?.status).toBe("submitted");
  expect((await getLead("srv-51"))?.server_id).toBe(51);
});

it("a 401 stops the run without touching the queue", async () => {
  await createLead("individual", {});
  post.mockRejectedValueOnce(new ApiError(401, "expired", "Expired"));
  expect(await syncNow()).toBe("signed-out");
  expect(await waitingCount()).toBe(1);
});

// --- Final review fixes -------------------------------------------------------

const formField = (form: any, name: string) => {
  const parts: [string, any][] = form._parts ?? [...form.entries()];
  return parts.find(([k]) => k === name)?.[1];
};

it("an edit saved while the same step is being sent is kept and sent after it", async () => {
  const { saveLeadDraft: save } = require("../store");
  const ref = await createLead("individual", { Firstname: "Ann" });
  let editedDuringCreate = false;
  let editedDuringDetails = false;
  const sentDetails: any[] = [];
  post.mockImplementation(async (path: string, body: any) => {
    if (path === "lead_create") {
      if (!editedDuringCreate) {
        editedDuringCreate = true;
        await save(ref, { details: { Firstname: "Ann", Middlename: "M" } }, "details");
      }
      return { lead: serverLead(5, ref, "t1", { details: body.details }) };
    }
    sentDetails.push(body.details);
    if (!editedDuringDetails) {
      editedDuringDetails = true;
      await save(ref, { details: { Firstname: "Ann", Middlename: "M", Lastname: "Banda" } }, "details");
    }
    return { lead: serverLead(5, ref, `t${sentDetails.length + 1}`, { details: body.details }) };
  });
  await syncNow();
  // The edit made during lead_create went as lead_details; the one made during that went next.
  expect(sentDetails).toEqual([
    { Firstname: "Ann", Middlename: "M" },
    { Firstname: "Ann", Middlename: "M", Lastname: "Banda" },
  ]);
  expect((await getLead(ref))?.data.details).toEqual({ Firstname: "Ann", Middlename: "M", Lastname: "Banda" });
  expect(await waitingCount()).toBe(0);
});

it("a shareholder's ID file goes with that shareholder's server id, even after rows are removed", async () => {
  const ref = await createLead("business", { EntityName: "Banda Farms" });
  const holders = [
    { id: 10, first_name: "A", gender: "female" },
    { id: 11, first_name: "B", gender: "male" },
  ];
  post.mockResolvedValueOnce({ lead: serverLead(5, ref, "t1", { customer_type: "business", shareholders: holders }) });
  await syncNow();
  await addDocument(ref, { doc_type: "id_file", uri: "file:///doc/field-docs/a.jpg", bytes: 1000, shareholder_id: 10 });
  await saveLeadDraft(ref, { shareholders: [holders[1]] }, "shareholders");
  upload.mockResolvedValue({ lead: serverLead(5, ref, "t2", { customer_type: "business", shareholders: holders }) });
  post.mockResolvedValue({ lead: serverLead(5, ref, "t3", { customer_type: "business", shareholders: [holders[1]] }) });
  await syncNow();
  expect(formField(upload.mock.calls[0][1], "shareholder_id")).toBe("10");
});

it("shareholder ID files that come down keep their shareholder, so they are not counted as the lead's own", async () => {
  const { storeServerLead } = require("../sync");
  const d = await db();
  await storeServerLead(d, serverLead(7, "srv-ref", "t1", {
    customer_type: "business",
    documents: [{ id: 3, client_ref: null, doc_type: "id_file", application_id: null, shareholder_id: 12, file_name: "x.jpg" }],
  }));
  const docs = await d.getAllAsync<any>("SELECT shareholder_id FROM documents");
  expect(docs).toEqual([{ shareholder_id: 12 }]);
});

it("a repeat loan the server folds into an open lead moves its application there and leaves nothing stuck", async () => {
  const { startRepeatLoan, saveApplication, getApplication } = require("../store");
  const { ref } = await startRepeatLoan({ id: 9, type: "individual", name: "Mary" });
  const appRef = await saveApplication(ref, null, { amount: "1000" });
  post.mockImplementation(async (path: string, body: any) => {
    const mary = { type: "individual", id: 9, name: "Mary" };
    if (path === "repeat_loan") return { lead: serverLead(20, "other-tablet-ref", "t1", { applicant_kind: "existing", status: "sent_back", existing_customer: mary }) };
    return {
      lead: serverLead(20, "other-tablet-ref", "t2", {
        applicant_kind: "existing",
        status: "sent_back",
        existing_customer: mary,
        applications: [{ id: 30, client_ref: body.client_ref, status: "draft", updated_at: "t2", amount: "1000" }],
      }),
    };
  });
  await syncNow();
  expect(post.mock.calls.map((c: any[]) => c[0])).toEqual(["repeat_loan", "application_save/20"]);
  expect(await waitingCount()).toBe(0);
  expect(await getLead(ref)).toBeNull();
  expect((await getApplication(appRef))?.lead_ref).toBe("other-tablet-ref");
  // Choosing the same customer again opens that lead instead of starting another.
  expect(await startRepeatLoan({ id: 9, type: "individual", name: "Mary" })).toEqual({ ref: "other-tablet-ref", existing: true });
});

it("a lead the server never accepted can be discarded, so sign-out is not blocked for good", async () => {
  const { startRepeatLoan, discardLead } = require("../store");
  const { ref } = await startRepeatLoan({ id: 11, type: "individual", name: "Joe" });
  post.mockRejectedValueOnce(new ApiError(422, "rule", "This customer already has a loan under review."));
  await syncNow();
  expect((await getLead(ref))?.parked_error).toMatch(/under review/);
  await discardLead(ref);
  expect(await getLead(ref)).toBeNull();
  expect(await waitingCount()).toBe(0);
});

it("a loan naming an off-taker not yet on the server goes without the link first, then with it after the off-taker", async () => {
  const { saveApplication, getApplication } = require("../store");
  const borrower = await createLead("business", { EntityName: "Borrow Co", category: "client" });
  const appRef = await saveApplication(borrower, null, { amount: "1000" });
  const offTaker = await createLead("business", { category: "off_taker" });
  await saveApplication(borrower, appRef, { amount: "1000", off_taker: "", off_taker_lead_ref: offTaker });
  post.mockImplementation(async (path: string, body: any) => {
    if (path === "lead_create" && body.client_ref === borrower) return { lead: serverLead(50, borrower, "b1", { customer_type: "business" }) };
    if (path === "lead_create") return { lead: serverLead(60, offTaker, "o1", { customer_type: "business" }) };
    if (path === "application_save/50") {
      const sa = { id: 70, client_ref: appRef, status: "draft", updated_at: "a1", amount: "1000", off_taker_lead_ref: body.data.off_taker_lead_ref ?? null };
      return { lead: serverLead(50, borrower, "b2", { customer_type: "business", applications: [sa] }) };
    }
    throw new Error("unexpected " + path);
  });
  expect(await syncNow()).toBe("done");
  const calls = post.mock.calls.map((c: any[]) => [c[0], c[1].data?.off_taker_lead_ref]);
  expect(calls).toEqual([
    ["lead_create", undefined],
    ["application_save/50", undefined],
    ["lead_create", undefined],
    ["application_save/50", offTaker],
  ]);
  expect((await getApplication(appRef))?.data.off_taker_lead_ref).toBe(offTaker);
  expect(await waitingCount()).toBe(0);
});
