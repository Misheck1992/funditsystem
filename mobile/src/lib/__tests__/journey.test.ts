import { BUSINESS_STEPS, INDIVIDUAL_STEPS } from "../forms";
import { journeyFor, journeyProgress, resumeAt } from "../journey";

describe("one journey: customer steps, then the loan application, then review", () => {
  it("a new individual walks the six customer steps, the application, then review", () => {
    const j = journeyFor("individual", "new");
    expect(j.map((s) => s.title)).toEqual([...INDIVIDUAL_STEPS.map((s) => s.title), "Loan application", "Review and submit"]);
    expect(j[6]).toEqual({ kind: "application", title: "Loan application", number: 7 });
    expect(j[7]).toEqual({ kind: "review", title: "Review and submit", number: 8 });
    expect(j[0]).toEqual({ kind: "customer", index: 0, title: "Personal", number: 1 });
  });

  it("a business has its own customer steps before the application", () => {
    expect(journeyFor("business", "new").map((s) => s.title)).toEqual([...BUSINESS_STEPS.map((s) => s.title), "Loan application", "Review and submit"]);
  });

  it("a repeat loan is only the application and review", () => {
    expect(journeyFor("individual", "existing")).toEqual([
      { kind: "application", title: "Loan application", number: 1 },
      { kind: "review", title: "Review and submit", number: 2 },
    ]);
  });
});

describe("Continue opens the first step that still needs something", () => {
  it("the first customer step with a missing item, in journey order", () => {
    const missing = { IDType: "ID type", Firstname: "First name", application: "At least one loan application" };
    expect(resumeAt("individual", "new", missing)).toMatchObject({ kind: "customer", index: 0 });
  });
  it("the application once the customer is complete", () => {
    expect(resumeAt("individual", "new", { application: "At least one loan application" })).toMatchObject({ kind: "application" });
    expect(resumeAt("individual", "new", { amount: "Amount" })).toMatchObject({ kind: "application" });
  });
  it("review when nothing is missing", () => {
    expect(resumeAt("individual", "new", {})).toMatchObject({ kind: "review" });
  });
});

it("progress names what each step still needs; review is ready once nothing does", () => {
  const p = journeyProgress("individual", "new", { Firstname: "First name", "doc:photograph": "Photograph", application: "At least one loan application" });
  expect(p[0]).toMatchObject({ title: "Personal", needs: ["First name"] });
  expect(p[1]).toMatchObject({ title: INDIVIDUAL_STEPS[1].title, needs: [] });
  expect(p.find((s) => s.title === "Loan application")).toMatchObject({ needs: ["At least one loan application"] });
  expect(p[p.length - 1]).toMatchObject({ kind: "review", needs: [] });
  expect(p.find((s) => s.kind === "customer" && s.needs.includes("Photograph"))).toBeTruthy();
});

it("an off-taker registration is the business steps and review, with no loan application", () => {
  const j = journeyFor("business", "new", true);
  expect(j.map((s) => s.kind)).toEqual([...BUSINESS_STEPS.map(() => "customer"), "review"]);
  expect(j[j.length - 1].number).toBe(BUSINESS_STEPS.length + 1);
  expect(resumeAt("business", "new", {}, true).kind).toBe("review");
});
