import { BUSINESS_STEPS, DOC_GROUPS, enumOptions, expiryApplies, INDIVIDUAL_STEPS, missingItems, optionsFor, type StepSpec } from "../forms";

// application/config/crm.php, crm_required
const REQUIRED = {
  individual: {
    Title: "Title", Firstname: "First name", Lastname: "Last name", Gender: "Gender", DateOfBirth: "Date of birth",
    PhoneNumber: "Phone number", Province: "Province", City: "City", Profession: "Profession", SourceOfIncome: "Source of income",
    GrossMonthlyIncome: "Gross monthly income", branch_id: "Branch", IDType: "ID type", IDNumber: "ID number",
    "doc:id_front": "ID document (front)", "doc:photograph": "Photograph",
  },
  business: {
    EntityName: "Entity name", category: "Category", DateOfIncorporation: "Date of incorporation",
    TaxIdentificationNumber: "Tax identification number", Country: "Country", branch_id: "Branch",
    contact_email: "Contact email", phone_number: "Phone number", "shareholders:1": "At least one shareholder",
    "doc:company_certificate": "Company certificate",
  },
};

// The name attributes in application/views/crm/partials/individual_steps.php and business_steps.php
const ADMIN_INDIVIDUAL = "Title Firstname Middlename Lastname Gender marital DateOfBirth EmailAddress PhoneNumber AddressLine1 AddressLine2 AddressLine3 Country Province City district chiefta village plot_number Profession SourceOfIncome GrossMonthlyIncome ResidentialStatus branch_id kinFullname kinPhonenumber kinEmailaddress IDType IDNumber IssueDate ExpiryDate".split(" ");
const ADMIN_BUSINESS = "EntityName entity_type category DateOfIncorporation RegistrationNumber TaxIdentificationNumber nature_of_business industry_sector Country branch_id street city_town province postal_code contact_email phone_number website financial_year_end casual_employees permanent_employees key_management_info business_info".split(" ");
const BANK_ROW = "account_name account_number bank_name bank_branch".split(" ");
const SHAREHOLDER_ROW = "title first_name last_name gender nationality phone_number email_address full_address idtype idnumber percentage_value".split(" ");

const fieldNames = (steps: StepSpec[]) => steps.flatMap((s) => s.fields.map((f) => f.name));
const rowNames = (steps: StepSpec[], kind: string) => steps.find((s) => s.rows?.kind === kind)!.rows!.fields.map((f) => f.name);

it("has exactly the admin form's fields, in the admin's step order", () => {
  expect(fieldNames(INDIVIDUAL_STEPS)).toEqual(ADMIN_INDIVIDUAL);
  expect(fieldNames(BUSINESS_STEPS)).toEqual(ADMIN_BUSINESS);
  expect(INDIVIDUAL_STEPS.map((s) => s.key)).toEqual(["personal", "contacts", "employment", "kin", "bank", "kyc"]);
  expect(BUSINESS_STEPS.map((s) => s.key)).toEqual(["entity", "address", "shareholders", "documents"]);
  expect(rowNames(INDIVIDUAL_STEPS, "bank")).toEqual(BANK_ROW);
  expect(rowNames(BUSINESS_STEPS, "shareholders")).toEqual(SHAREHOLDER_ROW);
});

it("has a field for every required key", () => {
  for (const [type, steps] of [["individual", INDIVIDUAL_STEPS], ["business", BUSINESS_STEPS]] as const) {
    const names = new Set(fieldNames(steps));
    for (const key of Object.keys(REQUIRED[type])) {
      if (key.startsWith("doc:") || key.startsWith("shareholders:")) continue;
      expect([type, key, names.has(key)]).toEqual([type, key, true]);
    }
  }
});

it("asks for the admin's document types on the same steps", () => {
  expect(DOC_GROUPS.kyc).toEqual(["id_front", "id_back", "photograph", "signature"]);
  expect(DOC_GROUPS.documents).toEqual([
    "company_certificate", "proof_physical_address", "financial_statement", "tax_id_doc",
    "director_nrc_copies", "articles_of_association", "business_profile", "pacra_printout",
  ]);
  expect(DOC_GROUPS.shareholders).toEqual(["id_file"]);
  expect(DOC_GROUPS.application).toEqual(["payslip", "bank_statement", "business_record", "collateral_photo", "other"]);
  expect(INDIVIDUAL_STEPS.find((s) => s.key === "kyc")!.docs).toBe("kyc");
  expect(BUSINESS_STEPS.find((s) => s.key === "documents")!.docs).toBe("documents");
});

it("missingItems reports a document until it exists, as the server counts it", () => {
  const details = { Title: "Mrs", Firstname: "Ann", Lastname: "Phiri", Gender: "FEMALE", DateOfBirth: "1990-01-01", PhoneNumber: "097",
    Province: "Lusaka", City: "Lusaka", Profession: "Teacher", SourceOfIncome: "Salary", GrossMonthlyIncome: "9000",
    IDType: "NATIONAL_IDENTITY_CARD", IDNumber: "1" };
  const data = { details, branch_id: 1 };
  expect(Object.keys(missingItems("individual", data, [], 0, REQUIRED))).toEqual(["doc:id_front", "doc:photograph"]);
  // A shareholder's file does not count for the lead, as on the server.
  expect(missingItems("individual", data, [{ doc_type: "id_front", shareholder_id: 10 }], 0, REQUIRED)["doc:id_front"]).toBe("ID document (front)");
  expect(Object.keys(missingItems("individual", data, [{ doc_type: "id_front", shareholder_id: null }, { doc_type: "photograph", shareholder_id: null }], 0, REQUIRED))).toEqual([]);
  expect(missingItems("individual", { details: { ...details, City: "  " }, branch_id: null }, [], 0, REQUIRED)).toMatchObject({ City: "City", branch_id: "Branch" });
  expect(missingItems("business", { details: {}, branch_id: 1 }, [], 0, REQUIRED)["shareholders:1"]).toBe("At least one shareholder");
  expect(missingItems("business", { details: {}, branch_id: 1 }, [], 1, REQUIRED)["shareholders:1"]).toBeUndefined();
});

it("enum options come from the server's lists", () => {
  const lookups = { enums: { Gender: ["MALE", "FEMALE", "OTHER"] } };
  expect(enumOptions(lookups, "Gender")).toEqual(["MALE", "FEMALE", "OTHER"]);
  expect(enumOptions(lookups, "Nope")).toEqual([]);
});

it("countries: names for individuals (Zambia first), codes for businesses, as the admin posts them", () => {
  const lookups = { countries: [{ code: "ZM", name: "Zambia" }, { code: "MW", name: "Malawi" }], provinces: { Lusaka: "Lusaka Province" } };
  const ind = INDIVIDUAL_STEPS.flatMap((s) => s.fields).find((f) => f.name === "Country")!;
  const biz = BUSINESS_STEPS.flatMap((s) => s.fields).find((f) => f.name === "Country")!;
  expect(optionsFor(ind, lookups)).toEqual([{ slug: "Zambia", name: "Zambia" }, { slug: "Malawi", name: "Malawi" }]);
  expect(optionsFor(biz, lookups)).toEqual([{ slug: "ZM", name: "Zambia" }, { slug: "MW", name: "Malawi" }]);
  const province = INDIVIDUAL_STEPS.flatMap((s) => s.fields).find((f) => f.name === "Province")!;
  expect(optionsFor(province, lookups)).toEqual([{ slug: "Lusaka", name: "Lusaka Province" }]);
});

describe("ID expiry date, as the admin's customer form", () => {
  it("is hidden with no ID type or a national ID card, and shown for any other ID type", () => {
    expect(expiryApplies({})).toBe(false);
    expect(expiryApplies({ IDType: "NATIONAL_IDENTITY_CARD" })).toBe(false);
    expect(expiryApplies({ IDType: "PASSPORT" })).toBe(true);
  });
  it("is missing for a passport until given, as the server counts it", () => {
    const req = { individual: { Firstname: "First name" } };
    const base = { branch_id: 1 };
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "PASSPORT" } }, [], 0, req)).toEqual({ ExpiryDate: "Expiry date" });
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "PASSPORT", ExpiryDate: "2030-01-01" } }, [], 0, req)).toEqual({});
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "NATIONAL_IDENTITY_CARD" } }, [], 0, req)).toEqual({});
  });
});
