/** Review and submit: what is still missing, by the server's rules; Submit only when nothing is. */
import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { Pressable, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { BottomBar, Card, Page, ScreenHeader } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Banner, Button, Icon, Text } from "@/components/ui";
import { isOffTakerRegistration, missingForSubmit } from "@/lib/applications";
import { fixWhere, type FixPlace } from "@/lib/forms";
import { journeyFor } from "@/lib/journey";
import { openJourneyStep } from "@/lib/journeyNav";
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
  const type = lead.data.customer_type;
  const journey = journeyFor(type, lead.data.applicant_kind, isOffTakerRegistration(lead.data));
  const firstApp = apps.find((a) => a.status !== "deleted")?.client_ref ?? "";
  const openFix = (place: FixPlace | null) => {
    if (!place) return;
    if (place.kind === "step") router.replace({ pathname: "/lead/[ref]/edit", params: { ref, step: String(place.index) } });
    else router.replace({ pathname: "/lead/[ref]/application", params: { ref, app: firstApp } });
  };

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
      <ScreenHeader
        title="Review and submit"
        subtitle={`Step ${journey.length} of ${journey.length} · ${leadName(lead)}`}
        onBack={() => router.replace({ pathname: "/lead/[ref]", params: { ref } })}
      />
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
                <Text variant="caption" color={colors.slate}>
                  Tap an item to go to where it is filled in. Submit opens once the list is empty.
                </Text>
                {items.map(([key, label]) => {
                  const place = fixWhere(type, key);
                  return (
                    <Pressable
                      key={key}
                      accessibilityRole="button"
                      accessibilityLabel={`${label}. ${place ? `Fill it in on ${place.title}.` : ""}`}
                      onPress={() => openFix(place)}
                      style={({ pressed }) => ({
                        flexDirection: "row",
                        gap: space.sm,
                        alignItems: "center",
                        paddingVertical: space.sm,
                        borderTopWidth: 1,
                        borderColor: colors.line,
                        opacity: pressed ? 0.6 : 1,
                      })}
                    >
                      <Icon name="alert-circle-outline" size={22} color={colors.red} />
                      <View style={{ flex: 1 }}>
                        <Text variant="bodyBold">{label}</Text>
                        {place ? (
                          <Text variant="caption" color={colors.slate}>
                            {place.kind === "step" ? `Customer details, step ${place.index + 1}: ${place.title}` : place.title}
                          </Text>
                        ) : null}
                      </View>
                      {place ? <Icon name="chevron-right" size={22} color={colors.slate} /> : null}
                    </Pressable>
                  );
                })}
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
          <View style={{ flexDirection: "row", gap: space.md }}>
            <Button
              label="Back"
              tone="secondary"
              icon="arrow-left"
              onPress={() => openJourneyStep(ref, journey[journey.length - 2], firstApp || null)}
              style={{ flex: 1 }}
            />
            <Button label="Submit for review" icon="send-check" onPress={submit} busy={busy} disabled={items.length > 0 || noLists} style={{ flex: 1 }} />
          </View>
        </BottomBar>
      ) : null}
    </View>
  );
}
