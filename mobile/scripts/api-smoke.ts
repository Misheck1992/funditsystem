/**
 * Smoke test: the app's API client against the real Field API.
 *
 *   1. In the repo root:  CI_ENV=testing php -S localhost:8091 index.php
 *      (CI_ENV=testing uses application/config/testing/database.php → fundit_fieldtest)
 *   2. In mobile/:        npm run smoke
 *
 * Steps run in order and stop at the first unexpected result. Each run creates a
 * new lead (fresh client refs), so it can be repeated against the same database.
 */
jest.mock("expo-secure-store", () => require("../src/lib/__tests__/mocks").secureStoreMock());
jest.mock("expo-crypto", () => require("../src/lib/__tests__/mocks").cryptoMock());
jest.mock("expo-sqlite", () => ({
  openDatabaseAsync: async () => require("../src/lib/__tests__/sqlite").nodeSqlite(),
  deleteDatabaseAsync: async () => {},
}));

import { api, ApiError, request, setToken } from "../src/lib/api";
import { API_URL } from "../src/lib/config";

// Tiny real images: the server checks the file's bytes, not its name.
const JPEG = Buffer.from(
  "/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=",
  "base64"
);
const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==", "base64");

const run = Date.now().toString(36);
const ref = (s: string) => `smoke-${run}-${s}`;
const log = (step: string, detail = "") => console.log(`OK  ${step}${detail ? `: ${detail}` : ""}`);
let stopped = false;

async function step(name: string, fn: () => Promise<string | void>) {
  if (stopped) throw new Error(`skipped (an earlier step failed): ${name}`);
  try {
    log(name, (await fn()) || "");
  } catch (err) {
    stopped = true;
    const why = err instanceof ApiError ? `${err.status} ${err.code}: ${err.message} ${JSON.stringify(err.details ?? "")}` : String(err);
    throw new Error(`FAILED ${name}: ${why}`);
  }
}

function expectThat(ok: unknown, what: string) {
  if (!ok) throw new Error(what);
}

const upload = (leadId: number, docType: string, bytes: Buffer, mime: string, name: string, clientRef: string) => {
  const form = new FormData();
  form.append("doc_type", docType);
  form.append("client_ref", clientRef);
  form.append("file", new Blob([new Uint8Array(bytes)], { type: mime }), name);
  return api.upload<{ lead: any }>(`document_upload/${leadId}`, form);
};

test(`Field API smoke test against ${API_URL}`, async () => {
  let lookups: any;
  let leadId = 0;
  let since = "";

  await step("sign in", async () => {
    const r = await request<any>(
      "POST",
      "sign_in",
      { username: "smoke_agent", password: "smoke-pass", device_id: `smoke-device-${run}`, device_name: "Smoke test" },
      { auth: false }
    );
    expectThat(r.token && r.officer?.id, "no token or officer in the reply");
    await setToken(r.token);
    return `${r.officer.name}, token until ${r.expires_at}`;
  });

  await step("bootstrap brings the lookups", async () => {
    const r = await api.get<any>("bootstrap");
    lookups = r.lookups;
    since = r.server_time;
    for (const k of ["required", "enums", "provinces", "branches", "loan_products", "currencies"]) expectThat(lookups?.[k], `lookups.${k} missing`);
    expectThat(lookups.branches.length && lookups.loan_products.length, "no branch or loan product seeded");
    return `${lookups.branches.length} branch, ${lookups.loan_products.length} product, ${r.leads.length} leads`;
  });

  await step("lead_create (individual, full details and branch)", async () => {
    const r = await api.post<any>("lead_create", {
      customer_type: "individual",
      client_ref: ref("lead"),
      branch_id: lookups.branches[0].id,
      details: {
        Title: "Mrs", Firstname: "Smoke", Lastname: `Test ${run}`, Gender: "FEMALE", DateOfBirth: "1990-04-01",
        PhoneNumber: "+260977000111", Province: Object.keys(lookups.provinces)[0], City: "Lusaka",
        Profession: "Teacher", SourceOfIncome: "Salary", GrossMonthlyIncome: "8000",
        IDType: "NATIONAL_IDENTITY_CARD", IDNumber: `${run}/10/1`,
      },
    });
    leadId = r.lead?.id;
    expectThat(leadId && r.lead.status === "draft", `unexpected lead ${JSON.stringify(r.lead)}`);
    return `lead ${leadId} ${r.lead.reference}`;
  });

  await step("lead_location", async () => {
    const r = await api.post<any>(`lead_location/${leadId}`, { latitude: -15.4167, longitude: 28.2833 });
    expectThat(r.lead?.id === leadId, "lead not returned");
  });

  await step("document_upload: ID front, photograph, signature", async () => {
    await upload(leadId, "id_front", JPEG, "image/jpeg", "id.jpg", ref("doc1"));
    await upload(leadId, "photograph", JPEG, "image/jpeg", "photo.jpg", ref("doc2"));
    const r = await upload(leadId, "signature", PNG, "image/png", "signature.png", ref("doc3"));
    expectThat(r.lead.documents?.length === 3, `expected 3 documents, got ${r.lead.documents?.length}`);
    // Sending the same document again (a lost reply) stores nothing new.
    const again = await upload(leadId, "signature", PNG, "image/png", "signature.png", ref("doc3"));
    expectThat(again.lead.documents.length === 3, "a resent document was stored twice");
    return "3 documents, resend deduplicated";
  });

  await step("application_save", async () => {
    const r = await api.post<any>(`application_save/${leadId}`, {
      client_ref: ref("app"),
      data: { loan_product_id: lookups.loan_products[0].id, amount: "1000", months: "6", interest: "10", currency: lookups.currencies[0], loan_date: "2026-12-05" },
    });
    expectThat(r.lead.applications?.length === 1, "application not on the lead");
    return r.lead.applications[0].reference;
  });

  await step("lead_submit → submitted", async () => {
    const r = await api.post<any>(`lead_submit/${leadId}`);
    expectThat(r.lead.status === "submitted", `status is ${r.lead.status}, missing: ${JSON.stringify(r.lead.missing ?? null)}`);
  });

  await step("lead_create again with the same client_ref → the same lead", async () => {
    const r = await api.post<any>("lead_create", { customer_type: "individual", client_ref: ref("lead"), branch_id: lookups.branches[0].id, details: { Firstname: "Again" } });
    expectThat(r.lead.id === leadId, `got lead ${r.lead.id}, expected ${leadId}`);
  });

  await step("refresh shows the lead submitted and counts it this month", async () => {
    // As the app's sync does: everything changed since the bootstrap's server time.
    const r = await api.get<any>(`refresh?since=${encodeURIComponent(since)}`);
    const mine = r.leads.find((l: any) => l.id === leadId);
    expectThat(mine?.status === "submitted", `lead ${leadId} is ${mine?.status ?? "missing"}`);
    expectThat(r.dashboard.submitted_month >= 1, `dashboard.submitted_month = ${r.dashboard.submitted_month}`);
    return `dashboard ${JSON.stringify(r.dashboard)}`;
  });

  await step("sign_out, then bootstrap → 401 revoked", async () => {
    await api.post("sign_out");
    try {
      await api.get("bootstrap");
    } catch (err) {
      expectThat(err instanceof ApiError && err.status === 401 && err.code === "revoked", `expected 401 revoked, got ${String(err)}`);
      return;
    }
    throw new Error("bootstrap still answered after sign-out");
  });
});
