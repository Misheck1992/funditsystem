import { applicationFieldsFor, checkAgainstProduct, searchCustomers, type Customer } from "../applications";

const open = { id: 1, name: "Open", minimum_principal: null, maximum_principal: null, interest_min: null, interest_max: null };
const capped = { ...open, minimum_principal: 500, maximum_principal: 5000, interest_min: 5, interest_max: 30 };

describe("checkAgainstProduct mirrors the server's loan rules", () => {
  it("refuses months 0, a negative amount and negative interest", () => {
    expect(checkAgainstProduct(open, { amount: "1000", months: "0", interest: "10" })).toEqual(["Months must be a whole number greater than zero."]);
    expect(checkAgainstProduct(open, { amount: "1000", months: "2.5", interest: "10" })).toEqual(["Months must be a whole number greater than zero."]);
    expect(checkAgainstProduct(open, { amount: "-1", months: "6", interest: "10" })).toEqual(["Amount must be a number greater than zero."]);
    expect(checkAgainstProduct(open, { amount: "1000", months: "6", interest: "-1" })).toEqual(["Interest must be a number of zero or more."]);
  });

  it("checks only the limits a product has", () => {
    expect(checkAgainstProduct(open, { amount: "1000000", months: "12", interest: "0" })).toEqual([]);
    expect(checkAgainstProduct(capped, { amount: "6000", months: "12", interest: "10" })).toEqual(["Amount must be between 500.00 and 5,000.00"]);
    expect(checkAgainstProduct({ ...capped, minimum_principal: null }, { amount: "100", months: "12", interest: "10" })).toEqual([]);
    expect(checkAgainstProduct(capped, { amount: "1000", months: "12", interest: "40" })).toEqual(["Interest must be between 5% and 30%"]);
  });

  it("leaves empty values to the missing list", () => {
    expect(checkAgainstProduct(capped, { amount: "", months: "", interest: "" })).toEqual([]);
    expect(checkAgainstProduct(null, { amount: "1000", months: "6", interest: "" })).toEqual([]);
  });
});

describe("searchCustomers", () => {
  const customers: Customer[] = [
    { id: 1, type: "individual", name: "Mary Banda", id_number: "123456/10/1", phone: "0977123456", branch: "LSK01", approval_status: "Approved" },
    { id: 2, type: "business", name: "Banda Farms Ltd", id_number: "TPIN-998", phone: "0966000111", branch: "LSK01", approval_status: "Approved" },
  ];

  it("finds by part of the ID number, by phone and by name, ignoring case", () => {
    expect(searchCustomers(customers, "456/10").map((c) => c.id)).toEqual([1]);
    expect(searchCustomers(customers, "0966").map((c) => c.id)).toEqual([2]);
    expect(searchCustomers(customers, "banda").map((c) => c.id)).toEqual([1, 2]);
    expect(searchCustomers(customers, "  ").map((c) => c.id)).toEqual([1, 2]);
    expect(searchCustomers(customers, "nobody")).toEqual([]);
  });
});

describe("missingForSubmit mirrors the server's completeness", () => {
  const { missingForSubmit } = require("../applications");
  const required = {
    individual: { Firstname: "First name", branch_id: "Branch", "doc:photograph": "Photograph" },
    application: { loan_product_id: "Loan product", amount: "Amount", months: "Months" },
  };
  const lead = (kind: "new" | "existing", details: object = { Firstname: "Ann" }) => ({
    data: { customer_type: "individual", applicant_kind: kind, details, branch_id: 1, shareholders: [] },
  });
  const photo = [{ doc_type: "photograph", shareholder_id: null }];
  const app = (data: object, status = "draft") => ({ status, data });

  it("needs at least one loan application, as the server refuses a submit without one", () => {
    expect(missingForSubmit(lead("new"), photo, [], required)).toEqual({ application: "At least one loan application" });
    // A deleted application does not count.
    expect(missingForSubmit(lead("new"), photo, [app({ loan_product_id: 1, amount: "5", months: "3" }, "deleted")], required)).toEqual({ application: "At least one loan application" });
  });

  it("checks every open application", () => {
    expect(missingForSubmit(lead("new"), photo, [app({ loan_product_id: 1, amount: "1000" })], required)).toEqual({ months: "Months" });
    // A submitted application is not open: only open ones count.
    expect(missingForSubmit(lead("new"), photo, [app({}, "submitted")], required)).toEqual({});
  });

  it("a repeat loan needs a complete application and no customer fields", () => {
    expect(missingForSubmit(lead("existing", {}), [], [], required)).toEqual({ loan_product_id: "Loan product", amount: "Amount", months: "Months", application: "At least one loan application" });
    expect(missingForSubmit(lead("existing", {}), [], [app({ loan_product_id: 1, amount: "5", months: "3" })], required)).toEqual({});
  });

  it("reports customer fields and documents for a new customer", () => {
    expect(missingForSubmit(lead("new", {}), [], [app({ loan_product_id: 1, amount: "5", months: "3" })], required)).toEqual({ Firstname: "First name", "doc:photograph": "Photograph" });
  });
});

describe("the loan application follows the admin's loan form for each customer type", () => {
  const names = (t: "individual" | "business") => applicationFieldsFor(t).map((f) => f.name);

  it("individual: the admin's order, and no off-taker", () => {
    expect(names("individual")).toEqual([
      "amount", "currency", "loan_product_id", "months", "interest", "processing_fee", "loan_date",
      "narration", "crb_search", "pacra_search", "previous_facilities", "past_loans_comment", "security_notes", "bank_statement_notes", "about_transaction", "risk_analysis",
    ]);
  });

  it("business: the same, with Off-Taker Corporate after the start date", () => {
    expect(names("business")).toEqual([
      "amount", "currency", "loan_product_id", "months", "interest", "processing_fee", "loan_date", "off_taker",
      "narration", "crb_search", "pacra_search", "previous_facilities", "past_loans_comment", "security_notes", "bank_statement_notes", "about_transaction", "risk_analysis",
    ]);
    expect(applicationFieldsFor("business").find((f) => f.name === "off_taker")).toMatchObject({ label: "Off-Taker Corporate", kind: "off_taker" });
  });

  it("uses the admin's labels, and previous facilities is Yes or No", () => {
    const label = (n: string) => applicationFieldsFor("individual").find((f) => f.name === n)?.label;
    expect([label("amount"), label("months"), label("interest"), label("processing_fee"), label("loan_date")]).toEqual([
      "Loan Amount", "Term (Months)", "Interest Rate (%)", "Processing Fee (%)", "Start Date",
    ]);
    for (const n of ["crb_search", "pacra_search", "previous_facilities"]) expect(applicationFieldsFor("individual").find((f) => f.name === n)).toMatchObject({ kind: "yesno" });
    expect([label("crb_search"), label("pacra_search")]).toEqual(["CRB Search", "PACRA Search"]);
  });
});

describe("off-takers, as the admin loan form", () => {
  const { offTakerOptions, isOffTakerRegistration, missingForSubmit } = require("../applications");
  it("lists every approved off-taker as Name - Registration number", () => {
    expect(offTakerOptions([{ id: 9, name: "Buyer Ltd", registration_number: "RC-1" }, { id: 4, name: "No Reg", registration_number: null }])).toEqual([
      { slug: "9", name: "Buyer Ltd - RC-1" },
      { slug: "4", name: "No Reg" },
    ]);
    expect(offTakerOptions(undefined)).toEqual([]);
  });
  it("knows a business lead that registers an off-taker", () => {
    expect(isOffTakerRegistration({ customer_type: "business", details: { category: "off_taker" } })).toBe(true);
    expect(isOffTakerRegistration({ customer_type: "business", details: { category: "client" } })).toBe(false);
    expect(isOffTakerRegistration({ customer_type: "individual", details: {} })).toBe(false);
  });
  it("an off-taker registration needs no loan and no shareholder or director", () => {
    const required = { business: { EntityName: "Entity name", "shareholders:1": "At least one shareholder" }, application: { amount: "Amount" } };
    const lead = (category: string) => ({ data: { customer_type: "business", applicant_kind: "new", details: { EntityName: "B", category }, branch_id: 1, shareholders: [] } });
    expect(missingForSubmit(lead("off_taker"), [], [], required)).toEqual({});
    expect(missingForSubmit(lead("client"), [], [], required)).toEqual({ "shareholders:1": "At least one shareholder", application: "At least one loan application" });
  });
});

it("statement years: this year back ten years, newest first, as the CRM page offers them", () => {
  const { statementYears } = require("../applications");
  const years = statementYears(new Date(2026, 11, 6));
  expect(years[0]).toBe("2026");
  expect(years).toHaveLength(10);
  expect(years[9]).toBe("2017");
  expect(years).not.toContain("2027");
});
