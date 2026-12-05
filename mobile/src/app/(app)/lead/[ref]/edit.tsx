/** Edit a lead's details, step by step (?step=<n> opens a given step; ?gps=1 asks for the location). */
import { useLocalSearchParams } from "expo-router";
import { View } from "react-native";
import { LeadForm } from "@/components/LeadForm";
import { Page, ScreenHeader } from "@/components/Screen";
import { Text } from "@/components/ui";
import { useStore } from "@/lib/events";
import { getLead } from "@/lib/store";
import { space } from "@/theme";

export default function EditLead() {
  const { ref, step, gps } = useLocalSearchParams<{ ref: string; step?: string; gps?: string }>();
  // Re-read on every store change; the form keeps its own field state, so a sync landing mid-edit does not reset what is typed.
  const lead = useStore(() => getLead(ref), [ref]);
  if (lead === undefined) return null;
  if (lead === null)
    return (
      <View style={{ flex: 1 }}>
        <ScreenHeader title="Lead" />
        <Page style={{ padding: space.lg }}>
          <Text>This lead is no longer on the tablet.</Text>
        </Page>
      </View>
    );
  return <LeadForm key={ref} lead={lead} startStep={Number(step) || 0} askLocation={gps === "1"} />;
}
