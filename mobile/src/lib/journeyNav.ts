/** Opening a step of a lead's journey (journey.ts) on its screen. */
import { router } from "expo-router";
import type { JourneyStep } from "./journey";

/** replace: moving along the journey (Next/Back); push: opening it from the lead's page. */
export function openJourneyStep(ref: string, step: JourneyStep, appRef: string | null, how: "push" | "replace" = "replace") {
  const go = how === "push" ? router.push : router.replace;
  if (step.kind === "customer") go({ pathname: "/lead/[ref]/edit", params: { ref, step: String(step.index) } });
  else if (step.kind === "application") go({ pathname: "/lead/[ref]/application", params: { ref, app: appRef ?? "" } });
  else go({ pathname: "/lead/[ref]/review", params: { ref } });
}
