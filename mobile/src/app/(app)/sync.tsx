/** The send queue: what is waiting, why, and Send now. */
import { ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { Card, Page, ScreenHeader } from "@/components/Screen";
import { Button, Text, ago } from "@/components/ui";
import { getMeta } from "@/lib/db";
import { useStore } from "@/lib/events";
import { queueItems, retryAll } from "@/lib/store";
import { isSyncing, syncNow } from "@/lib/sync";
import { colors, space } from "@/theme";

const WHAT: Record<string, string> = {
  lead_create: "New lead",
  repeat_loan: "Repeat loan",
  lead_details: "Customer details",
  lead_shareholders: "Shareholders",
  lead_bank: "Bank details",
  lead_branch: "Branch",
  lead_location: "Visit location",
  application_save: "Loan application",
  application_delete: "Remove application",
  application_statements: "Bank statement summary",
  document_upload: "Document",
  lead_submit: "Submit for review",
};

export default function Sync() {
  const insets = useSafeAreaInsets();
  const items = useStore(queueItems) ?? [];
  const last = useStore(() => getMeta("sync.last"));
  const error = useStore(() => getMeta("sync.error"));

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title="Send queue" subtitle={last ? `Last synced ${ago(last)}` : "Not synced yet"} />
      <ScrollView contentContainerStyle={{ paddingBottom: insets.bottom + space.xxl }}>
        <Page style={{ padding: space.lg, gap: space.md }}>
          <Button
            label={isSyncing() ? "Sending…" : "Send now"}
            icon="sync"
            onPress={async () => {
              await retryAll();
              syncNow();
            }}
          />
          {error ? <Text color={colors.red}>Last attempt: {error}</Text> : null}
          {items.length === 0 ? <Text color={colors.slate}>Nothing waiting. Everything on this tablet has reached Fundit.</Text> : null}
          {items.map((q) => (
            <Card key={q.id} style={{ gap: 2 }}>
              <Text variant="bodyBold">{WHAT[q.kind] ?? q.kind}</Text>
              <Text variant="caption" color={colors.slate}>
                {q.lead_name}
              </Text>
              {q.last_error ? (
                <Text variant="caption" color={colors.red}>
                  {q.last_error}
                  {q.retry_minutes ? ` · retry in ${q.retry_minutes} min` : ""}
                </Text>
              ) : null}
            </Card>
          ))}
          <View />
        </Page>
      </ScrollView>
    </View>
  );
}
