/** A lead: its state, the reviewer's comment, what the server refused, conflicts, history, applications and next steps. */
import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { shownOf } from "@/components/LeadRow";
import { Card, Page, ScreenHeader } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Banner, Button, StatusChip, Text, when } from "@/components/ui";
import { useStore } from "@/lib/events";
import { db } from "@/lib/db";
import { applicationsOf, discardable, discardLead, getLead, leadName } from "@/lib/store";
import { resolveConflict } from "@/lib/sync";
import { colors, space } from "@/theme";

const STATUS_LABEL: Record<string, string> = {
  draft: "Draft",
  waiting: "Waiting to send",
  submitted: "Submitted",
  sent_back: "Sent back",
  approved: "Approved",
  rejected: "Rejected",
  conflict: "Conflict",
};

export default function LeadDetail() {
  const insets = useSafeAreaInsets();
  const { ref } = useLocalSearchParams<{ ref: string }>();
  const lead = useStore(() => getLead(ref), [ref]);
  const apps = useStore(() => applicationsOf(ref), [ref]) ?? [];
  const waiting = useStore(async () => !!(await (await db()).getFirstAsync("SELECT id FROM queue WHERE lead_ref = ?", ref)), [ref]);
  const [busy, setBusy] = useState(false);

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

  const shown = shownOf(lead, !!waiting);
  const editable = lead.status === "draft" || lead.status === "sent_back";
  const existing = lead.data.applicant_kind === "existing";

  const keep = async (choice: "mine" | "server") => {
    setBusy(true);
    try {
      await resolveConflict(lead.client_ref, choice);
      toast(choice === "mine" ? "Your copy will be sent again" : "The server's copy was kept");
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title={leadName(lead)} subtitle={lead.data.reference ?? "Not sent yet"} />
      <ScrollView contentContainerStyle={{ paddingBottom: insets.bottom + space.xxl }}>
        <Page style={{ padding: space.lg, gap: space.md }}>
          <View style={{ flexDirection: "row", gap: space.sm, alignItems: "center" }}>
            <StatusChip status={shown} label={STATUS_LABEL[shown]} />
            <Text variant="caption" color={colors.slate}>
              {lead.data.customer_type === "business" ? "Business" : "Individual"}
              {existing ? " · Repeat loan" : ""}
            </Text>
          </View>

          {lead.status === "sent_back" && lead.comment ? (
            <Banner tone="red" icon="undo-variant" title="Sent back by the reviewer" body={lead.comment} />
          ) : null}
          {lead.parked_error ? (
            <Banner tone="red" icon="alert-circle-outline" title="The server refused a change" body={`${lead.parked_error} Fix it and the lead is sent again.`}>
              {editable ? (
                <View style={{ paddingTop: space.sm }}>
                  <Button label="Show what to fix" icon="format-list-checks" onPress={() => router.push({ pathname: "/lead/[ref]/review", params: { ref } })} />
                </View>
              ) : null}
              {discardable(lead) ? (
                <View style={{ paddingTop: space.sm }}>
                  <Button
                    label="Discard this lead"
                    tone="danger"
                    icon="delete-outline"
                    onPress={async () => {
                      await discardLead(lead.client_ref);
                      toast("Lead discarded");
                      router.back();
                    }}
                  />
                </View>
              ) : null}
            </Banner>
          ) : null}
          {lead.conflict ? (
            <Banner
              tone="amber"
              icon="call-split"
              title="Changed on the server too"
              body="Someone changed this lead while your edit was waiting. Keep yours to send it on top of theirs, or keep the server's and drop yours."
            >
              <View style={{ flexDirection: "row", gap: space.sm, paddingTop: space.sm }}>
                <Button label="Keep mine" onPress={() => keep("mine")} busy={busy} style={{ flex: 1 }} />
                <Button label="Keep the server's" tone="secondary" onPress={() => keep("server")} disabled={busy} style={{ flex: 1 }} />
              </View>
            </Banner>
          ) : null}

          {editable ? (
            <View style={{ gap: space.sm }}>
              {!existing ? (
                <Button label="Customer details" icon="account-edit" tone="secondary" onPress={() => router.push({ pathname: "/lead/[ref]/edit", params: { ref } })} />
              ) : null}
              <Button
                label={apps.length ? "Loan application" : "Add the loan application"}
                icon="cash"
                tone="secondary"
                onPress={() => router.push({ pathname: "/lead/[ref]/application", params: { ref, app: apps[0]?.client_ref ?? "" } })}
              />
              <Button label="Review and submit" icon="send-check" onPress={() => router.push({ pathname: "/lead/[ref]/review", params: { ref } })} />
            </View>
          ) : null}

          {apps.length ? (
            <Card style={{ gap: space.sm }}>
              <Text variant="title">Applications</Text>
              {apps.map((a) => (
                <Text key={a.client_ref}>
                  {[a.data.reference, a.data.amount ? `${a.data.currency ?? ""} ${a.data.amount}`.trim() : null, a.data.months ? `${a.data.months} months` : null, a.status]
                    .filter(Boolean)
                    .join(" · ")}
                </Text>
              ))}
            </Card>
          ) : null}

          <Card style={{ gap: space.sm }}>
            <Text variant="title">History</Text>
            {lead.data.events?.length ? (
              lead.data.events.map((e, i) => (
                <View key={i}>
                  <Text variant="bodyBold">
                    {e.action.replace(/_/g, " ")} · {when(e.at)}
                  </Text>
                  <Text variant="caption" color={colors.slate}>
                    {[e.actor_name, e.comment].filter(Boolean).join(": ")}
                  </Text>
                </View>
              ))
            ) : (
              <Text color={colors.slate}>Nothing yet: the history arrives once the lead reaches the server.</Text>
            )}
          </Card>
        </Page>
      </ScrollView>
    </View>
  );
}
