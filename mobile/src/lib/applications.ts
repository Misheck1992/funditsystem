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
}

/** The application fields the server stores (Crm_application_model::FIELDS), as the admin form shows them. */
export const APPLICATION_FIELDS: { name: string; label: string; kind: "number" | "text" | "date" | "textarea" }[] = [
  { name: "amount", label: "Amount", kind: "number" },
  { name: "months", label: "Months", kind: "number" },
  { name: "interest", label: "Interest %", kind: "number" },
  { name: "currency", label: "Currency", kind: "text" },
  { name: "loan_date", label: "Loan date", kind: "date" },
  { name: "processing_fee", label: "Processing fee", kind: "number" },
  { name: "off_taker", label: "Off taker", kind: "text" },
  { name: "narration", label: "Narration (purpose)", kind: "textarea" },
  { name: "previous_facilities", label: "Previous facilities", kind: "textarea" },
  { name: "past_loans_comment", label: "Past loans comment", kind: "textarea" },
  { name: "security_notes", label: "Security notes", kind: "textarea" },
  { name: "bank_statement_notes", label: "Bank statement notes", kind: "textarea" },
  { name: "about_transaction", label: "About the transaction", kind: "textarea" },
  { name: "risk_analysis", label: "Risk analysis", kind: "textarea" },
];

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
  lead: { data: { customer_type: string; applicant_kind: string; details: Record<string, any>; branch_id: number | null; shareholders: unknown[] } },
  docs: { doc_type: string; shareholder_index: number | null }[],
  apps: { status: string | null; data: Record<string, any> }[],
  required: Record<string, Record<string, string>>
): Record<string, string> {
  const { data } = lead;
  const missing: Record<string, string> =
    data.applicant_kind === "existing" ? {} : missingItems(data.customer_type, data, docs, data.shareholders.length, required);
  const open = apps.filter((a) => !a.status || a.status === "draft" || a.status === "sent_back");
  if (data.applicant_kind === "existing" || open.length) {
    for (const [key, label] of Object.entries(required.application ?? {})) {
      const ok = open.length > 0 && open.every((a) => String(a.data[key] ?? "").trim() !== "");
      if (!ok) missing[key] = label;
    }
  }
  return missing;
}
