/**
 * Loan application checks the tablet can make before sending, mirroring the
 * server (Crm_application_model::assert_loan_values and assert_within_product).
 * A guide only: the server decides. Pure, tested directly.
 */
import { missingItems } from "./forms";
export interface LoanProduct {
  id: number;
  name: string;
  minimum_principal: number | null;
  maximum_principal: number | null;
  interest_min: number | null;
  interest_max: number | null;
}

export interface Customer {
  id: number;
  type: "individual" | "business";
  name: string;
  id_number: string | null;
  phone: string | null;
  branch: string | null;
  approval_status: string | null;
  /** Business customers: "client" or "off_taker"; null for individuals. */
  category?: string | null;
}

export type ApplicationFieldKind = "number" | "text" | "date" | "textarea" | "product" | "currency" | "off_taker" | "yesno";
export interface ApplicationField {
  name: string;
  label: string;
  kind: ApplicationFieldKind;
}

const f = (name: string, label: string, kind: ApplicationFieldKind): ApplicationField => ({ name, label, kind });

/**
 * The loan application as the admin's loan form shows it (views/loan/loan_application.php):
 * the same order and labels for both tabs, with "Off-Taker Corporate" after the start date on the
 * corporate tab only. Only the fields the CRM stores (Crm_application_model::FIELDS) are asked.
 */
export function applicationFieldsFor(type: "individual" | "business"): ApplicationField[] {
  return [
    f("amount", "Loan Amount", "number"),
    f("currency", "Currency", "currency"),
    f("loan_product_id", "Loan Product", "product"),
    f("months", "Term (Months)", "number"),
    f("interest", "Interest Rate (%)", "number"),
    f("processing_fee", "Processing Fee (%)", "number"),
    f("loan_date", "Start Date", "date"),
    ...(type === "business" ? [f("off_taker", "Off-Taker Corporate", "off_taker")] : []),
    f("narration", "Narration", "textarea"),
    f("crb_search", "CRB Search", "yesno"),
    f("pacra_search", "PACRA Search", "yesno"),
    f("previous_facilities", "Previous facilities", "yesno"),
    f("past_loans_comment", "Past loans comment", "textarea"),
    f("security_notes", "Security notes", "textarea"),
    f("bank_statement_notes", "Bank statement notes", "textarea"),
    f("about_transaction", "About the transaction", "textarea"),
    f("risk_analysis", "Risk analysis", "textarea"),
  ];
}

/** The off-takers a business loan may name: every approved off-taker, shown as the admin loan form shows them. */
export function offTakerOptions(list: { id: number; name: string; registration_number: string | null }[] | undefined): { slug: string; name: string }[] {
  return (list ?? []).map((o) => ({ slug: String(o.id), name: o.registration_number ? `${o.name} - ${o.registration_number}` : o.name }));
}

/** A business lead that registers an off-taker (category Off-taker): no loan and no shareholders needed. */
export function isOffTakerRegistration(data: { customer_type: string; details: Record<string, any> }): boolean {
  return data.customer_type === "business" && data.details?.category === "off_taker";
}

/** Bank statement years: this year back ten years, newest first (the server refuses a future year). */
export function statementYears(now: Date = new Date()): string[] {
  return Array.from({ length: 10 }, (_, i) => String(now.getFullYear() - i));
}

const money = (n: number) => n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const given = (v: unknown) => v !== undefined && v !== null && String(v).trim() !== "";
const numeric = (v: unknown) => /^-?\d+(\.\d+)?$/.test(String(v).trim());

export function checkAgainstProduct(
  product: LoanProduct | null | undefined,
  v: { amount?: unknown; months?: unknown; interest?: unknown }
): string[] {
  const errors: string[] = [];
  if (given(v.amount) && (!numeric(v.amount) || Number(v.amount) <= 0)) errors.push("Amount must be a number greater than zero.");
  if (given(v.months) && (!/^\d+$/.test(String(v.months).trim()) || Number(v.months) <= 0)) errors.push("Months must be a whole number greater than zero.");
  if (given(v.interest) && (!numeric(v.interest) || Number(v.interest) < 0)) errors.push("Interest must be a number of zero or more.");
  if (errors.length || !product) return errors;

  const { minimum_principal: min, maximum_principal: max, interest_min: imin, interest_max: imax } = product;
  if (given(v.amount)) {
    const a = Number(v.amount);
    if ((min !== null && a < min) || (max !== null && a > max)) {
      errors.push(`Amount must be between ${min !== null ? money(min) : "any"} and ${max !== null ? money(max) : "any"}`);
    }
  }
  if (given(v.interest)) {
    const i = Number(v.interest);
    if ((imin !== null && i < imin) || (imax !== null && i > imax)) {
      errors.push(`Interest must be between ${imin !== null ? `${imin}%` : "any"} and ${imax !== null ? `${imax}%` : "any"}`);
    }
  }
  return errors;
}

/** The officer's own customers, by name, ID number or phone (any part, any case). */
export function searchCustomers(customers: Customer[], query: string): Customer[] {
  const q = query.trim().toLowerCase();
  if (!q) return customers;
  return customers.filter((c) => [c.name, c.id_number, c.phone].some((v) => (v ?? "").toLowerCase().includes(q)));
}

/**
 * Everything still missing before the lead can be submitted, by the server's
 * rule (Crm_lead_model::refresh_completeness): the customer's required fields
 * and documents (not for a repeat loan), and, when there is an open
 * application or it is a repeat loan, every required term on every open one.
 */
export function missingForSubmit(
  lead: { data: { customer_type: string; applicant_kind: string; details: Record<string, any>; branch_id: number | null; shareholders: Record<string, any>[] } },
  docs: { doc_type: string; shareholder_id: number | null }[],
  apps: { status: string | null; data: Record<string, any> }[],
  required: Record<string, Record<string, string>>,
  shareholderRequired: Record<string, string> = {}
): Record<string, string> {
  const { data } = lead;
  const missing: Record<string, string> =
    data.applicant_kind === "existing" ? {} : missingItems(data.customer_type, data, docs, data.shareholders, required, shareholderRequired);
  const open = apps.filter((a) => !a.status || a.status === "draft" || a.status === "sent_back");
  if (data.applicant_kind === "existing" || open.length) {
    for (const [key, label] of Object.entries(required.application ?? {})) {
      const ok = open.length > 0 && open.every((a) => String(a.data[key] ?? "").trim() !== "");
      if (!ok) missing[key] = label;
    }
  }
  // The server refuses a submit without a loan application (Crm_workflow_model::submit), except an off-taker's registration.
  if (!isOffTakerRegistration(data) && !apps.some((a) => a.status !== "deleted")) missing.application = "At least one loan application";
  return missing;
}
