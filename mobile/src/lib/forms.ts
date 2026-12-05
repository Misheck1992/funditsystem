/**
 * The lead form, step by step, as on the admin's Leads page
 * (application/views/crm/partials/individual_steps.php and business_steps.php):
 * same steps, same order, same field names, so the server stores what the
 * admin would. Pure: no React Native, tested directly.
 */
export type FieldKind = "text" | "email" | "phone" | "number" | "date" | "select" | "textarea";

export type OptionSource =
  | { list: string[]; nice?: boolean }
  | { enum: string }
  | { lookup: "provinces" | "branches" | "countryNames" | "countryCodes" };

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
const TITLES: OptionSource = { list: ["Mr", "Mrs", "Miss", "Dr", "Rev"] };
const BRANCH = f("branch_id", "Branch", "select", { lookup: "branches" });

const NATURE = ["Agriculture", "Mining", "Manufacturing", "Construction", "Retail Trade", "Wholesale Trade", "Transportation", "Hospitality", "Financial Services", "Real Estate", "Information Technology", "Healthcare", "Education", "Energy", "Telecommunications", "Media", "Professional Services", "Food & Beverage", "Textile & Clothing", "Import/Export", "Non-profit Organization", "Other"];
const INDUSTRY = ["Agriculture", "Mining", "Manufacturing", "Construction", "Wholesale Trade", "Retail Trade", "Transportation", "Information Technology", "Finance", "Real Estate", "Professional Services", "Education", "Healthcare", "Arts", "Hospitality", "Public Administration", "Energy", "Telecommunications", "Media", "Other"];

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
      f("Title", "Title", "select", TITLES),
      f("Firstname", "First name"),
      f("Middlename", "Middle name"),
      f("Lastname", "Last name"),
      f("Gender", "Gender", "select", { enum: "Gender" }),
      f("marital", "Marital status", "select", { list: ["Single", "Married", "Separated", "Divorced", "Widowed"] }),
      f("DateOfBirth", "Date of birth", "date"),
      f("EmailAddress", "Email address", "email"),
      f("PhoneNumber", "Phone number (with country code)", "phone"),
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
      f("ResidentialStatus", "Residential status", "select", { list: ["Owned", "Rented"] }),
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
      f("nature_of_business", "Nature of business", "select", { list: NATURE }),
      f("industry_sector", "Industry sector", "select", { list: INDUSTRY }),
      f("Country", "Country", "select", { lookup: "countryCodes" }),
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
      f("phone_number", "Phone number (with country code)", "phone"),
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
        f("title", "Title", "select", TITLES),
        f("first_name", "First name"),
        f("last_name", "Last name"),
        f("gender", "Gender", "select", { enum: "shareholder_gender" }),
        f("nationality", "Nationality"),
        f("phone_number", "Phone", "phone"),
        f("email_address", "Email", "email"),
        f("full_address", "Address"),
        f("idtype", "ID type"),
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
  countries?: { code: string; name: string }[];
  branches?: { id: number; code: string; name: string }[];
  doc_types?: string[];
  upload_max_kb?: number;
  loan_products?: { id: number; name: string; minimum_principal: number | null; maximum_principal: number | null; interest_min: number | null; interest_max: number | null }[];
  currencies?: string[];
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
  if ("enum" in o) return enumOptions(lookups, o.enum).map((v) => ({ slug: v, name: /^[A-Z_]+$/.test(v) || v.includes("_") ? nice(v) : v }));
  switch (o.lookup) {
    case "provinces":
      return Object.entries(lookups.provinces ?? {}).map(([slug, name]) => ({ slug, name }));
    case "branches":
      return (lookups.branches ?? []).map((b) => ({ slug: String(b.id), name: b.name }));
    case "countryCodes":
      return (lookups.countries ?? []).map((c) => ({ slug: c.code, name: c.name }));
    case "countryNames": {
      // The admin offers Zambia first, then every country by name.
      const names = ["Zambia", ...(lookups.countries ?? []).map((c) => c.name).filter((n) => n !== "Zambia")];
      return names.map((n) => ({ slug: n, name: n }));
    }
  }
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
  shareholders: number,
  required: Record<string, Record<string, string>>
): Record<string, string> {
  const missing: Record<string, string> = {};
  for (const [key, label] of Object.entries(required[type] ?? {})) {
    let ok: boolean;
    if (key === "branch_id") ok = !!data.branch_id;
    else if (key.startsWith("doc:")) ok = docs.some((d) => d.doc_type === key.slice(4) && d.shareholder_id === null);
    else if (key.startsWith("shareholders:")) ok = shareholders >= Number(key.slice(13));
    else ok = String(data.details[key] ?? "").trim() !== "";
    if (!ok) missing[key] = label;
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
