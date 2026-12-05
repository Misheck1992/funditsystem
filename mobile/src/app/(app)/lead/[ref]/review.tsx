/** Review and submit: what is still missing, by the server's rules; Submit only when nothing is. */
import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { BottomBar, Card, Page, ScreenHeader } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Banner, Button, Icon, Text } from "@/components/ui";
import { missingForSubmit } from "@/lib/applications";
import { useStore } from "@/lib/events";
import { applicationsOf, documentsOf, getLead, getLookups, leadName, submitLead } from "@/lib/store";
import { syncNow } from "@/lib/sync";
import { colors, space } from "@/theme";

export default function Review() {
  const insets = useSafeAreaInsets();
  const { ref } = useLocalSearchParams<{ ref: string }>();
  const state = useStore(
    async () => ({ lead: await getLead(ref), apps: await applicationsOf(ref), docs: await documentsOf(ref), lookups: await getLookups() }),
    [ref]
  );
  const [busy, setBusy] = useState(false);
  if (!state?.lead) return null;
  const { lead, apps, docs, lookups } = state;
  const missing = missingForSubmit(lead, docs, apps, lookups.required ?? {}, lookups.shareholder_required ?? {});
  const items = Object.entries(missing);
  const editable = lead.status === "draft" || lead.status === "sent_back";
  const noLists = !lookups.required;

  const submit = async () => {
    setBusy(true);
    try {
      await submitLead(ref);
      syncNow();
      toast("Submitted. It goes to the reviewer as soon as there is signal.");
      router.dismissTo("/");
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not submit.", "failure");
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title="Review and submit" subtitle={leadName(lead)} />
      <ScrollView contentContainerStyle={{ paddingBottom: 120 + insets.bottom }}>
        <Page style={{ padding: space.lg, gap: space.md }}>
          {!editable ? <Banner tone="amber" icon="lock-outline" title="Already submitted" body="This lead is with the reviewer." /> : null}
          {noLists ? (
            <Banner tone="amber" icon="cloud-off-outline" title="Rules not downloaded yet" body="Connect once so the tablet knows what the reviewer needs." />
          ) : null}
          <Card style={{ gap: space.sm }}>
            {items.length ? (
              <>
                <Text variant="title">Still missing ({items.length})</Text>
                {items.map(([key, label]) => (
                  <View key={key} style={{ flexDirection: "row", gap: space.sm, alignItems: "center" }}>
                    <Icon name="alert-circle-outline" size={20} color={colors.red} />
                    <Text>{label}</Text>
                  </View>
                ))}
              </>
            ) : (
              <View style={{ flexDirection: "row", gap: space.sm, alignItems: "center" }}>
                <Icon name="check-circle" size={22} color={colors.success} />
                <Text variant="bodyBold">Everything the reviewer needs is here.</Text>
              </View>
            )}
          </Card>
          <Text variant="caption" color={colors.slate}>
            The server checks again when the lead arrives. If it still finds something missing, the lead comes back here with the reason.
          </Text>
        </Page>
      </ScrollView>
      {editable ? (
        <BottomBar>
          <Button label="Submit for review" icon="send-check" onPress={submit} busy={busy} disabled={items.length > 0 || noLists} />
        </BottomBar>
      ) : null}
    </View>
  );
}
