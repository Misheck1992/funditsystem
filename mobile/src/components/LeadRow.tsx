/** One lead in a list: name, reference, state, and why it waits if it does. */
import { router } from "expo-router";
import { Pressable, View } from "react-native";
import { leadName, type LocalLead } from "@/lib/store";
import { colors, radius, space } from "@/theme";
import { Icon, StatusChip, Text, type Shown } from "./ui";

export const LABEL: Record<Shown, string> = {
  draft: "Draft",
  waiting: "Waiting to send",
  submitted: "Submitted",
  sent_back: "Sent back",
  approved: "Approved",
  rejected: "Rejected",
  conflict: "Conflict",
};

export function shownOf(lead: LocalLead, waiting: boolean): Shown {
  if (lead.conflict) return "conflict";
  if (waiting || lead.parked_error) return "waiting";
  return (lead.status in LABEL ? lead.status : "draft") as Shown;
}

export function LeadRow({ lead, waiting }: { lead: LocalLead; waiting: boolean }) {
  const shown = shownOf(lead, waiting);
  const note = lead.conflict
    ? "Changed on the server too: choose which copy to keep."
    : lead.parked_error
      ? `Refused: ${lead.parked_error}`
      : lead.status === "sent_back" && lead.comment
        ? `Reviewer: ${lead.comment}`
        : null;
  return (
    <Pressable
      accessibilityRole="button"
      onPress={() => router.push({ pathname: "/lead/[ref]", params: { ref: lead.client_ref } })}
      style={{ backgroundColor: colors.paper, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, padding: space.md, gap: space.xs }}
    >
      <View style={{ flexDirection: "row", alignItems: "center", gap: space.sm }}>
        <Icon name={lead.data.customer_type === "business" ? "domain" : "account"} size={22} color={colors.slate} />
        <Text variant="bodyBold" style={{ flex: 1 }} numberOfLines={1}>
          {leadName(lead)}
        </Text>
        <StatusChip status={shown} label={LABEL[shown]} />
      </View>
      <Text variant="caption" color={colors.slate}>
        {[lead.data.reference ?? "Not sent yet", lead.data.applicant_kind === "existing" ? "Repeat loan" : null].filter(Boolean).join(" · ")}
      </Text>
      {note ? (
        <Text variant="caption" color={lead.conflict || lead.parked_error || lead.status === "sent_back" ? colors.red : colors.slate}>
          {note}
        </Text>
      ) : null}
    </Pressable>
  );
}
