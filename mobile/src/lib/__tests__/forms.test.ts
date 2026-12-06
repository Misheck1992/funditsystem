import { BUSINESS_STEPS, checkPhone, fixWhere, listsMissing, phoneCodesFor, DOC_GROUPS, enumOptions, expiryApplies, INDIVIDUAL_STEPS, joinPhone, missingItems, optionsFor, splitPhone, type StepSpec } from "../forms";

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
  expect(Object.keys(missingItems("individual", data, [], [], REQUIRED))).toEqual(["doc:id_front", "doc:photograph"]);
  // A shareholder's file does not count for the lead, as on the server.
  expect(missingItems("individual", data, [{ doc_type: "id_front", shareholder_id: 10 }], [], REQUIRED)["doc:id_front"]).toBe("ID document (front)");
  expect(Object.keys(missingItems("individual", data, [{ doc_type: "id_front", shareholder_id: null }, { doc_type: "photograph", shareholder_id: null }], [], REQUIRED))).toEqual([]);
  expect(missingItems("individual", { details: { ...details, City: "  " }, branch_id: null }, [], [], REQUIRED)).toMatchObject({ City: "City", branch_id: "Branch" });
  expect(missingItems("business", { details: {}, branch_id: 1 }, [], [], REQUIRED)["shareholders:1"]).toBe("At least one shareholder");
  expect(missingItems("business", { details: {}, branch_id: 1 }, [], [{ first_name: "A" }], REQUIRED)["shareholders:1"]).toBeUndefined();
});

it("enum options come from the server's lists", () => {
  const lookups = { enums: { Gender: ["MALE", "FEMALE", "OTHER"] } };
  expect(enumOptions(lookups, "Gender")).toEqual(["MALE", "FEMALE", "OTHER"]);
  expect(enumOptions(lookups, "Nope")).toEqual([]);
});

it("countries as the admin posts them: names for individuals (Zambia first), two-letter codes for businesses, numeric codes for shareholder nationality", () => {
  const lookups = { countries: [{ id: "ZM", code: "894", name: "Zambia" }, { id: "MW", code: "454", name: "Malawi" }], provinces: { Lusaka: "Lusaka Province" } };
  const ind = INDIVIDUAL_STEPS.flatMap((s) => s.fields).find((f) => f.name === "Country")!;
  const biz = BUSINESS_STEPS.flatMap((s) => s.fields).find((f) => f.name === "Country")!;
  const nat = BUSINESS_STEPS.find((s) => s.rows?.kind === "shareholders")!.rows!.fields.find((f) => f.name === "nationality")!;
  expect(optionsFor(ind, lookups)).toEqual([{ slug: "Zambia", name: "Zambia" }, { slug: "Malawi", name: "Malawi" }]);
  expect(optionsFor(biz, lookups)).toEqual([{ slug: "ZM", name: "Zambia" }, { slug: "MW", name: "Malawi" }]);
  expect(optionsFor(nat, lookups)).toEqual([{ slug: "894", name: "Zambia" }, { slug: "454", name: "Malawi" }]);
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
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "PASSPORT" } }, [], [], req)).toEqual({ ExpiryDate: "Expiry date" });
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "PASSPORT", ExpiryDate: "2030-01-01" } }, [], [], req)).toEqual({});
    expect(missingItems("individual", { ...base, details: { Firstname: "A", IDType: "NATIONAL_IDENTITY_CARD" } }, [], [], req)).toEqual({});
  });
});

describe("option lists are the admin forms' lists, sent by the CRM", () => {
  const all = [...INDIVIDUAL_STEPS, ...BUSINESS_STEPS].flatMap((s) => [...s.fields, ...(s.rows?.fields ?? [])]);
  const field = (name: string, step?: string) =>
    (step ? [...INDIVIDUAL_STEPS, ...BUSINESS_STEPS].find((s) => s.key === step)!.rows!.fields : all).find((f) => f.name === name)!;

  it("takes every list from the CRM's enums, none typed into the app", () => {
    expect(field("Title").options).toEqual({ enum: "Title" });
    expect(field("marital").options).toEqual({ enum: "marital" });
    expect(field("ResidentialStatus").options).toEqual({ enum: "ResidentialStatus" });
    expect(field("nature_of_business").options).toEqual({ enum: "nature_of_business" });
    expect(field("industry_sector").options).toEqual({ enum: "industry_sector" });
    expect(field("title", "shareholders").options).toEqual({ enum: "shareholder_title" });
    expect(field("idtype", "shareholders").options).toEqual({ enum: "shareholder_idtype" });
    expect(all.filter((f) => f.options && "list" in f.options)).toEqual([]);
  });

  it("shows the admin's labels for coded values", () => {
    const lookups = { enums: { IDType: ["NATIONAL_IDENTITY_CARD", "PASSPORT", "DRIVING_LISENCE"] }, enum_labels: { DRIVING_LISENCE: "Driving Licence", NATIONAL_IDENTITY_CARD: "National ID" } };
    expect(optionsFor(field("IDType"), lookups)).toEqual([
      { slug: "NATIONAL_IDENTITY_CARD", name: "National ID" },
      { slug: "PASSPORT", name: "Passport" },
      { slug: "DRIVING_LISENCE", name: "Driving Licence" },
    ]);
  });

  it("uses the admin's phone picker for the customer's phones, a plain phone for a shareholder", () => {
    expect([field("PhoneNumber").kind, field("kinPhonenumber").kind]).toEqual(["phone", "phone"]);
    expect(BUSINESS_STEPS.find((s) => s.key === "address")!.fields.find((f) => f.name === "phone_number")!.kind).toBe("phone");
    expect(field("phone_number", "shareholders").kind).toBe("tel");
  });
});

describe("phones as the admin form joins them: country code + number", () => {
  const codes = ["+260", "+27", "+263", "+265", "+258", "+267", "+264", "+243", "+255", "+254"];
  it("splits a stored phone into code and number, with the first code for an empty one", () => {
    expect(splitPhone("+260971234567", codes)).toEqual({ code: "+260", number: "971234567" });
    expect(splitPhone("+27821234567", codes)).toEqual({ code: "+27", number: "821234567" });
    expect(splitPhone("", codes)).toEqual({ code: "+260", number: "" });
    expect(splitPhone("0971234567", codes)).toEqual({ code: "+260", number: "0971234567" });
  });
  it("joins them without spaces, and an empty number clears the phone", () => {
    expect(joinPhone("+260", " 97 123-4567 ")).toBe("+260971234567");
    expect(joinPhone("+260", "  ")).toBe("");
  });
  it("checks the number after the code with the admin input's pattern", () => {
    expect(checkPhone("+260971234567", "[789][0-9]{3,}", codes)).toBeNull();
    expect(checkPhone("+260211234567", "[789][0-9]{3,}", codes)).toMatch(/7, 8 or 9|number/i);
    expect(checkPhone("0971234567", "[789][0-9]{3,}", codes)).toMatch(/country code/i);
    expect(checkPhone("", "[789][0-9]{3,}", codes)).toBeNull();
  });
});

it("missingItems: every shareholder needs the admin's required details, as the server counts it", () => {
  const need = { title: "Title", first_name: "First name", nationality: "Nationality" };
  const req = { business: { EntityName: "Entity name" } };
  const full = { title: "Mr", first_name: "A", nationality: "894" };
  expect(missingItems("business", { details: { EntityName: "X" }, branch_id: 1 }, [], [full], req, need)).toEqual({});
  expect(missingItems("business", { details: { EntityName: "X" }, branch_id: 1 }, [], [full, { first_name: "B" }], req, need).shareholder_details).toMatch(/Title, First name, Nationality/);
});

it("phone codes per field, as the admin pickers: the kin picker offers seven", () => {
  const all = ["+260", "+27", "+263", "+265", "+258", "+267", "+264", "+243", "+255", "+254"];
  const kin = ["+260", "+27", "+263", "+265", "+267", "+264", "+254"];
  const lookups = { phone_codes: all, phone_field_codes: { kinPhonenumber: kin } };
  expect(phoneCodesFor("kinPhonenumber", lookups)).toEqual(kin);
  expect(phoneCodesFor("PhoneNumber", lookups)).toEqual(all);
  expect(phoneCodesFor("PhoneNumber", {})).toEqual(all);
});

describe("lists the tablet has not downloaded yet", () => {
  const business = BUSINESS_STEPS;
  const full = {
    enums: Object.fromEntries(["entity_type", "category", "nature_of_business", "industry_sector", "shareholder_title", "shareholder_gender", "shareholder_idtype"].map((k) => [k, ["x"]])),
    countries: [{ id: "ZM", code: "894", name: "Zambia" }], provinces: { Lusaka: "Lusaka" }, branches: [{ id: 1, code: "B1", name: "Main" }],
  };
  it("none when every list a form uses is there", () => {
    expect(listsMissing(business, full)).toEqual([]);
  });
  it("names a list missing from an older download, so the app fetches the lists again", () => {
    const old = { ...full, enums: { ...full.enums, nature_of_business: undefined as any, industry_sector: [] } };
    expect(listsMissing(business, old)).toEqual(["nature_of_business", "industry_sector"]);
    expect(listsMissing(business, { ...full, countries: [] })).toEqual(["countries"]);
  });
});

describe("every missing item says where to fix it", () => {
  it("a customer field, document, branch or ID expiry opens its step", () => {
    expect(fixWhere("individual", "Firstname")).toEqual({ kind: "step", index: 0, title: "Personal" });
    expect(fixWhere("individual", "kinPhonenumber")).toMatchObject({ kind: "step", title: "Next of kin" });
    expect(fixWhere("individual", "ExpiryDate")).toMatchObject({ kind: "step", title: INDIVIDUAL_STEPS.find((s) => s.key === "kyc")!.title });
    expect(fixWhere("individual", "doc:photograph")).toMatchObject({ kind: "step", title: INDIVIDUAL_STEPS.find((s) => s.key === "kyc")!.title });
    expect(fixWhere("individual", "branch_id")).toMatchObject({ kind: "step" });
  });
  it("shareholders open the shareholders step; business documents the documents step", () => {
    const sh = BUSINESS_STEPS.findIndex((s) => s.key === "shareholders");
    expect(fixWhere("business", "shareholders:1")).toMatchObject({ kind: "step", index: sh });
    expect(fixWhere("business", "shareholder_details")).toMatchObject({ kind: "step", index: sh });
    expect(fixWhere("business", "doc:company_certificate")).toMatchObject({ kind: "step", title: "Documents" });
  });
  it("the loan application and its terms open the application", () => {
    expect(fixWhere("individual", "application")).toEqual({ kind: "application", title: "Loan application" });
    expect(fixWhere("business", "loan_product_id")).toEqual({ kind: "application", title: "Loan application" });
    expect(fixWhere("individual", "doc:payslip")).toEqual({ kind: "application", title: "Loan application" });
  });
});
