/**
 * The lead form, step by step, as on the admin's Leads page
 * (application/views/crm/partials/individual_steps.php and business_steps.php):
 * same steps, same order, same field names, so the server stores what the
 * admin would. Pure: no React Native, tested directly.
 */
/** "phone": the admin's country code picker + number; "tel": a plain phone number (a shareholder's, as the admin asks it). */
export type FieldKind = "text" | "email" | "phone" | "tel" | "number" | "date" | "select" | "textarea";

export type OptionSource =
  | { list: string[]; nice?: boolean }
  | { enum: string }
  | { lookup: "provinces" | "branches" | "countryNames" | "countryIds" | "countryCodes" };

export interface FieldSpec {
  name: string;
  label: string;
  kind: FieldKind;
  options?: OptionSource;
}

export type DocGroup = "kyc" | "documents" | "shareholders" | "application";

export interface StepSpec {
  key: string;
  title: string;
  fields: FieldSpec[];
  /** Repeating rows saved as a whole (bank accounts, shareholders). */
  rows?: { kind: "bank" | "shareholders"; fields: FieldSpec[] };
  /** Documents asked for on this step. */
  docs?: DocGroup;
}

const f = (name: string, label: string, kind: FieldKind = "text", options?: OptionSource): FieldSpec => ({ name, label, kind, options });
/** Every option list comes from the CRM (config/crm.php crm_enums), which copies the admin forms' lists. */
const E = (name: string): OptionSource => ({ enum: name });
const BRANCH = f("branch_id", "Branch", "select", { lookup: "branches" });

/** The admin's document panel (documents_panel.php): which types each step asks for. */
export const DOC_GROUPS: Record<DocGroup, string[]> = {
  kyc: ["id_front", "id_back", "photograph", "signature"],
  documents: ["company_certificate", "proof_physical_address", "financial_statement", "tax_id_doc", "director_nrc_copies", "articles_of_association", "business_profile", "pacra_printout"],
  shareholders: ["id_file"],
  application: ["payslip", "bank_statement", "business_record", "collateral_photo", "other"],
};

export const DOC_LABELS: Record<string, string> = {
  id_front: "ID front",
  id_back: "ID back",
  photograph: "Photograph",
  signature: "Signature",
  company_certificate: "Company certificate",
  proof_physical_address: "Proof of physical address",
  financial_statement: "Financial statement",
  tax_id_doc: "Tax ID document",
  director_nrc_copies: "Director NRC copies",
  articles_of_association: "Articles of association",
  business_profile: "Business profile",
  pacra_printout: "PACRA printout",
  id_file: "Shareholder ID file",
  payslip: "Payslip",
  bank_statement: "Bank statement",
  business_record: "Business record",
  collateral_photo: "Collateral photo",
  other: "Other",
};

export const INDIVIDUAL_STEPS: StepSpec[] = [
  {
    key: "personal",
    title: "Personal",
    fields: [
      f("Title", "Title", "select", E("Title")),
      f("Firstname", "First name"),
      f("Middlename", "Middle name"),
      f("Lastname", "Last name"),
      f("Gender", "Gender", "select", { enum: "Gender" }),
      f("marital", "Marital status", "select", E("marital")),
      f("DateOfBirth", "Date of birth", "date"),
      f("EmailAddress", "Email address", "email"),
      f("PhoneNumber", "Phone number", "phone"),
    ],
  },
  {
    key: "contacts",
    title: "Contacts & address",
    fields: [
      f("AddressLine1", "Postal address", "textarea"),
      f("AddressLine2", "Physical address", "textarea"),
      f("AddressLine3", "Guarantor address", "textarea"),
      f("Country", "Country", "select", { lookup: "countryNames" }),
      f("Province", "Province", "select", { lookup: "provinces" }),
      f("City", "City / town"),
      f("district", "District"),
      f("chiefta", "Chief / TA"),
      f("village", "Street"),
      f("plot_number", "Plot number"),
    ],
  },
  {
    key: "employment",
    title: "Employment",
    fields: [
      f("Profession", "Profession"),
      f("SourceOfIncome", "Source of income"),
      f("GrossMonthlyIncome", "Monthly income", "number"),
      f("ResidentialStatus", "Residential status", "select", E("ResidentialStatus")),
      BRANCH,
    ],
  },
  {
    key: "kin",
    title: "Next of kin",
    fields: [f("kinFullname", "Full name"), f("kinPhonenumber", "Phone number", "phone"), f("kinEmailaddress", "Email address", "email")],
  },
  {
    key: "bank",
    title: "Bank",
    fields: [],
    rows: {
      kind: "bank",
      fields: [
        f("account_name", "Account name"),
        f("account_number", "Account number"),
        f("bank_name", "Bank name"),
        f("bank_branch", "Province", "select", { lookup: "provinces" }),
      ],
    },
  },
  {
    key: "kyc",
    title: "KYC & documents",
    fields: [
      f("IDType", "ID type", "select", { enum: "IDType" }),
      f("IDNumber", "ID number"),
      f("IssueDate", "Issue date", "date"),
      f("ExpiryDate", "Expiry date", "date"),
    ],
    docs: "kyc",
  },
];

export const BUSINESS_STEPS: StepSpec[] = [
  {
    key: "entity",
    title: "Entity",
    fields: [
      f("EntityName", "Entity name"),
      f("entity_type", "Entity type", "select", { enum: "entity_type" }),
      f("category", "Category", "select", { enum: "category" }),
      f("DateOfIncorporation", "Date of incorporation", "date"),
      f("RegistrationNumber", "Registration number"),
      f("TaxIdentificationNumber", "Tax identification number"),
      f("nature_of_business", "Nature of business", "select", E("nature_of_business")),
      f("industry_sector", "Industry sector", "select", E("industry_sector")),
      f("Country", "Country", "select", { lookup: "countryIds" }),
      BRANCH,
    ],
  },
  {
    key: "address",
    title: "Address & contacts",
    fields: [
      f("street", "Street"),
      f("city_town", "City / town"),
      f("province", "Province", "select", { lookup: "provinces" }),
      f("postal_code", "Postal code"),
      f("contact_email", "Contact email", "email"),
      f("phone_number", "Phone number", "phone"),
      f("website", "Website"),
      f("financial_year_end", "Financial year end", "date"),
      f("casual_employees", "Casual employees", "number"),
      f("permanent_employees", "Permanent employees", "number"),
      f("key_management_info", "Key management information", "textarea"),
      f("business_info", "Business information", "textarea"),
    ],
  },
  {
    key: "shareholders",
    title: "Shareholders",
    fields: [],
    rows: {
      kind: "shareholders",
      fields: [
        f("title", "Title", "select", E("shareholder_title")),
        f("first_name", "First name"),
        f("last_name", "Last name"),
        f("gender", "Gender", "select", { enum: "shareholder_gender" }),
        f("nationality", "Nationality", "select", { lookup: "countryCodes" }),
        f("phone_number", "Phone", "tel"),
        f("email_address", "Email", "email"),
        f("full_address", "Address"),
        f("idtype", "ID type", "select", E("shareholder_idtype")),
        f("idnumber", "ID number"),
        f("percentage_value", "Share %", "number"),
      ],
    },
    docs: "shareholders",
  },
  { key: "documents", title: "Documents", fields: [], docs: "documents" },
];

export const stepsFor = (type: string) => (type === "business" ? BUSINESS_STEPS : INDIVIDUAL_STEPS);

export interface Lookups {
  enums?: Record<string, string[]>;
  required?: Record<string, Record<string, string>>;
  provinces?: Record<string, string>;
  /** name: an individual's Country; id: a business's Country (two letters); code: a shareholder's nationality. */
  countries?: { id: string; code: string; name: string }[];
  branches?: { id: number; code: string; name: string }[];
  doc_types?: string[];
  upload_max_kb?: number;
  loan_products?: { id: number; name: string; minimum_principal: number | null; maximum_principal: number | null; interest_min: number | null; interest_max: number | null }[];
  /** The admin loan form posts the id and shows the code. */
  currencies?: { id: string; code: string }[];
  enum_labels?: Record<string, string>;
  phone_codes?: string[];
  /** Phone field => the admin input's pattern for the number after the code. */
  phone_fields?: Record<string, Record<string, string>>;
  /** A phone whose admin picker offers fewer codes (the next of kin's). */
  phone_field_codes?: Record<string, string[]>;
  shareholder_required?: Record<string, string>;
  /** Every approved off-taker, as the admin loan form lists them. */
  off_takers?: { id: number; name: string; registration_number: string | null }[];
  [key: string]: unknown;
}

export function enumOptions(lookups: Lookups, field: string): string[] {
  return lookups.enums?.[field] ?? [];
}

/** "NATIONAL_IDENTITY_CARD" → "National identity card", "off_taker" → "Off taker". */
export function nice(value: string): string {
  const s = value.replace(/_/g, " ").toLowerCase();
  return s.charAt(0).toUpperCase() + s.slice(1);
}

export function optionsFor(field: FieldSpec, lookups: Lookups): { slug: string; name: string }[] {
  const o = field.options;
  if (!o) return [];
  if ("list" in o) return o.list.map((v) => ({ slug: v, name: o.nice ? nice(v) : v }));
  if ("enum" in o)
    return enumOptions(lookups, o.enum).map((v) => ({ slug: v, name: lookups.enum_labels?.[v] ?? (/^[A-Z_]+$/.test(v) || v.includes("_") ? nice(v) : v) }));
  switch (o.lookup) {
    case "provinces":
      return Object.entries(lookups.provinces ?? {}).map(([slug, name]) => ({ slug, name }));
    case "branches":
      return (lookups.branches ?? []).map((b) => ({ slug: String(b.id), name: b.name }));
    case "countryIds":
      return (lookups.countries ?? []).map((c) => ({ slug: c.id, name: c.name }));
    case "countryCodes":
      return (lookups.countries ?? []).map((c) => ({ slug: c.code, name: c.name }));
    case "countryNames": {
      // The admin offers Zambia first, then every country by name.
      const names = ["Zambia", ...(lookups.countries ?? []).map((c) => c.name).filter((n) => n !== "Zambia")];
      return names.map((n) => ({ slug: n, name: n }));
    }
  }
}

export const DEFAULT_PHONE_CODES = ["+260", "+27", "+263", "+265", "+258", "+267", "+264", "+243", "+255", "+254"];

/** The country codes the admin's picker offers for this phone field. */
export function phoneCodesFor(field: string, lookups: Lookups): string[] {
  const own = lookups.phone_field_codes?.[field];
  if (own?.length) return own;
  return lookups.phone_codes?.length ? lookups.phone_codes : DEFAULT_PHONE_CODES;
}

const LOOKUP_KEY = { provinces: "provinces", branches: "branches", countryNames: "countries", countryIds: "countries", countryCodes: "countries" } as const;

/**
 * The lists these steps use that the tablet's saved copy lacks (an older download, before a list moved
 * to the server). The form fetches the lists again when any is missing, rather than show an empty choice.
 */
export function listsMissing(steps: StepSpec[], lookups: Lookups): string[] {
  const missing: string[] = [];
  const add = (k: string) => {
    if (!missing.includes(k)) missing.push(k);
  };
  for (const field of steps.flatMap((s) => [...s.fields, ...(s.rows?.fields ?? [])])) {
    const o = field.options;
    if (!o || "list" in o) continue;
    if ("enum" in o) {
      if (!lookups.enums?.[o.enum]?.length) add(o.enum);
    } else {
      const key = LOOKUP_KEY[o.lookup];
      const v = lookups[key] as unknown;
      if (!v || (Array.isArray(v) ? v.length === 0 : Object.keys(v as object).length === 0)) add(key);
    }
  }
  return missing;
}

/** A stored phone (+260971234567) as the picker shows it: the code it starts with, and the rest. */
export function splitPhone(value: string, codes: string[]): { code: string; number: string } {
  const v = (value ?? "").trim();
  const code = [...codes].sort((a, b) => b.length - a.length).find((c) => v.startsWith(c));
  return code ? { code, number: v.slice(code.length) } : { code: codes[0] ?? "+260", number: v };
}

/** As the admin joins them: code + number without spaces; an empty number means no phone. */
export function joinPhone(code: string, number: string): string {
  const n = (number ?? "").replace(/[\s\-().]/g, "");
  return n === "" ? "" : `${code}${n}`;
}

/** The server's phone rule (Crm_formats::phone), as a guide before saving. null = fine or empty. */
export function checkPhone(value: string, pattern: string, codes: string[]): string | null {
  const v = (value ?? "").replace(/[\s\-().]/g, "");
  if (v === "") return null;
  const code = [...codes].sort((a, b) => b.length - a.length).find((c) => v.startsWith(c));
  if (!code) return "Choose the country code and enter the number after it.";
  if (!new RegExp(`^${pattern}$`).test(v.slice(code.length))) {
    return pattern.startsWith("[789]") ? "Enter the number after the country code, starting 7, 8 or 9 (e.g. 971234567)." : "Enter at least 4 digits after the country code.";
  }
  return null;
}

export type FixPlace = { kind: "step"; index: number; title: string } | { kind: "application"; title: string };

/** Where the officer fixes a missing item (a key of missingItems / missingForSubmit or the server's list). */
export function fixWhere(type: string, key: string): FixPlace | null {
  const steps = stepsFor(type);
  const at = (i: number): FixPlace | null => (i >= 0 ? { kind: "step", index: i, title: steps[i].title } : null);
  if (key.startsWith("doc:")) {
    const doc = key.slice(4);
    if (DOC_GROUPS.application.includes(doc)) return { kind: "application", title: "Loan application" };
    return at(steps.findIndex((s) => s.docs && s.docs !== "application" && DOC_GROUPS[s.docs].includes(doc)));
  }
  if (key.startsWith("shareholders:") || key === "shareholder_details") return at(steps.findIndex((s) => s.rows?.kind === "shareholders"));
  const step = steps.findIndex((s) => s.fields.some((f) => f.name === key));
  if (step >= 0) return at(step);
  // Anything else the server lists is the loan application or one of its terms.
  return { kind: "application", title: "Loan application" };
}

/** As the admin's customer form: the ID's expiry date is asked for any ID type but a national ID card. */
export function expiryApplies(details: Record<string, any>): boolean {
  const t = String(details.IDType ?? "").trim();
  return t !== "" && t !== "NATIONAL_IDENTITY_CARD";
}

/**
 * What the lead still needs before it can be submitted, by the server's rules
 * (Crm_lead_model::refresh_completeness). A guide only: the server decides.
 */
export function missingItems(
  type: string,
  data: { details: Record<string, any>; branch_id: number | null },
  docs: { doc_type: string; shareholder_id: number | null }[],
  shareholders: Record<string, any>[],
  required: Record<string, Record<string, string>>,
  shareholderRequired: Record<string, string> = {}
): Record<string, string> {
  const missing: Record<string, string> = {};
  for (const [key, label] of Object.entries(required[type] ?? {})) {
    let ok: boolean;
    if (key === "branch_id") ok = !!data.branch_id;
    else if (key.startsWith("doc:")) ok = docs.some((d) => d.doc_type === key.slice(4) && d.shareholder_id === null);
    // An off-taker needs no shareholder or director (Crm_lead_model::refresh_completeness).
    else if (key.startsWith("shareholders:")) ok = data.details.category === "off_taker" || shareholders.length >= Number(key.slice(13));
    else ok = String(data.details[key] ?? "").trim() !== "";
    if (!ok) missing[key] = label;
  }
  // As the admin's corporate form: every shareholder carries all of the admin's required details.
  const need = Object.keys(shareholderRequired);
  if (type === "business" && need.length && shareholders.some((h) => need.some((k) => String(h[k] ?? "").trim() === ""))) {
    missing.shareholder_details = `Shareholder details (${Object.values(shareholderRequired).join(", ")})`;
  }
  if (type === "individual" && expiryApplies(data.details) && String(data.details.ExpiryDate ?? "").trim() === "") missing.ExpiryDate = "Expiry date";
  return missing;
}

/** Image compression tries, in order, until the file fits under the server's limit. */
export const COMPRESS_TRIES = [
  { width: 1600, compress: 0.7 },
  { width: 1600, compress: 0.5 },
  { width: 1200, compress: 0.5 },
  { width: 1000, compress: 0.4 },
] as const;
