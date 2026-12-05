/** The lead's loan application (?app=<ref> edits one; empty starts a new one). */
import { useLocalSearchParams } from "expo-router";
import { ApplicationForm } from "@/components/ApplicationForm";
import { useStore } from "@/lib/events";
import { getApplication, getLead } from "@/lib/store";

export default function ApplicationScreen() {
  const { ref, app } = useLocalSearchParams<{ ref: string; app?: string }>();
  const loaded = useStore(async () => ({ lead: await getLead(ref), app: app ? await getApplication(app) : null }), [ref, app]);
  if (!loaded?.lead) return null;
  return <ApplicationForm key={`${ref}:${app ?? ""}`} lead={loaded.lead} app={loaded.app} />;
}
