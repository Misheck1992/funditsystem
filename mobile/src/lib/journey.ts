/**
 * One journey per lead, so nothing is skipped: the customer's steps, then the loan application,
 * then review and submit. A repeat loan (an existing customer) is only the application and review.
 * Pure, tested directly.
 */
import { fixWhere, stepsFor } from "./forms";

export type JourneyStep =
  | { kind: "customer"; index: number; title: string; number: number }
  | { kind: "application"; title: string; number: number }
  | { kind: "review"; title: string; number: number };

export function journeyFor(type: string, applicantKind: string): JourneyStep[] {
  const customer = applicantKind === "existing" ? [] : stepsFor(type).map((s, index) => ({ kind: "customer" as const, index, title: s.title }));
  const all = [...customer, { kind: "application" as const, title: "Loan application" }, { kind: "review" as const, title: "Review and submit" }];
  return all.map((s, i) => ({ ...s, number: i + 1 }) as JourneyStep);
}

const placeOf = (type: string, key: string) => {
  const p = fixWhere(type, key);
  return p?.kind === "step" ? `customer:${p.index}` : "application";
};
const keyOf = (s: JourneyStep) => (s.kind === "customer" ? `customer:${s.index}` : s.kind);

/** Each step of the journey with what it still needs (labels), by the submit check's missing list. */
export function journeyProgress(type: string, applicantKind: string, missing: Record<string, string>) {
  return journeyFor(type, applicantKind).map((s) => ({
    ...s,
    needs: Object.entries(missing)
      .filter(([k]) => placeOf(type, k) === keyOf(s))
      .map(([, label]) => label),
  }));
}

/** Where Continue goes: the first step that still needs something, else review. */
export function resumeAt(type: string, applicantKind: string, missing: Record<string, string>): JourneyStep {
  const p = journeyProgress(type, applicantKind, missing);
  return p.find((s) => s.needs.length) ?? p[p.length - 1];
}
