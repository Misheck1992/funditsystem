/**
 * Home: a welcome with this month's registrations, the officer's counts, the
 * two ways to start work, then every registration on the tablet, most urgent
 * first.
 */
import { router } from "expo-router";
import { useState } from "react";
import { Pressable, RefreshControl, ScrollView, StyleSheet, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { LABEL, shownOf } from "@/components/LeadRow";
import { Page } from "@/components/Screen";
import { Button, Icon, type IconName, StatusChip, Text } from "@/components/ui";
import { Waves, WaveHeader } from "@/components/Waves";
import { useAuth } from "@/lib/auth";
import { useStore } from "@/lib/events";
import { getDashboard, leadName, leadsByState, type LeadState, type LocalLead } from "@/lib/store";
import { isSyncing, syncNow } from "@/lib/sync";
import { colors, radius, space, TOUCH, type } from "@/theme";

/** Most urgent first: what a reviewer sent back, then what has not reached the server. */
const ORDER: LeadState[] = ["sent_back", "waiting", "draft", "submitted", "approved", "rejected"];
const FIRST = 3;
const YELLOW = "#F5C518";

const SMALL: { key: "approved_month" | "rejected" | "sent_back"; label: string; icon: IconName; color: string }[] = [
  { key: "approved_month", label: "Approved", icon: "check-circle-outline", color: colors.success },
  { key: "rejected", label: "Rejected", icon: "close-circle-outline", color: colors.redStrong },
  { key: "sent_back", label: "Sent back", icon: "clock-outline", color: colors.amber },
];

function Welcome({ name }: { name: string | null }) {
  return (
    <View style={[styles.card, { flexDirection: "row", alignItems: "center", padding: space.xl, gap: space.lg }]}>
      <View style={{ flex: 1, gap: space.xs }}>
        <Text variant="heading" color={colors.primaryDeep}>
          {name ? `Welcome, ${name}` : "Welcome"}
        </Text>
        <Text variant="title" color={colors.slate} style={{ fontFamily: type.body.fontFamily }}>
          Customer registrations this month
        </Text>
        <View style={{ width: 72, height: 6, borderRadius: 3, backgroundColor: YELLOW, marginTop: space.sm }} />
      </View>
      <View style={styles.art}>
        <Icon name="clipboard-check-multiple-outline" size={64} color={colors.primary} />
        <View style={styles.artBadge}>
          <Icon name="account" size={28} color={colors.paper} />
        </View>
      </View>
    </View>
  );
}

function Counts({ dashboard }: { dashboard: Awaited<ReturnType<typeof getDashboard>> | undefined }) {
  const show = (n: number | undefined) => (dashboard ? String(n ?? 0) : "–");
  return (
    <View style={{ gap: space.sm }}>
      <View style={{ flexDirection: "row", flexWrap: "wrap", gap: space.md }}>
        <View style={[styles.tile, styles.bigTile]}>
          <Icon name="account-group" size={44} color={colors.paper} />
          <View>
            <Text style={[type.display, { color: colors.paper }]}>{show(dashboard?.submitted_month)}</Text>
            <Text variant="bodyBold" color={colors.paper}>
              Registrations
            </Text>
            <Text color={colors.onPrimaryMuted}>This month</Text>
          </View>
        </View>
        {SMALL.map((t) => (
          <View key={t.key} style={[styles.tile, styles.smallTile]}>
            <Icon name={t.icon} size={32} color={t.color} />
            <Text style={type.figure}>{show(dashboard?.[t.key])}</Text>
            <Text variant="caption" color={colors.slate}>
              {t.label}
            </Text>
          </View>
        ))}
      </View>
      {!dashboard ? (
        <Text variant="caption" color={colors.slate}>
          Counts appear after the first sync with signal.
        </Text>
      ) : null}
    </View>
  );
}

function SubmissionRow({ lead, waiting, last }: { lead: LocalLead; waiting: boolean; last: boolean }) {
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
      style={{ flexDirection: "row", alignItems: "center", gap: space.md, paddingVertical: space.md, borderBottomWidth: last ? 0 : 1, borderBottomColor: colors.line }}
    >
      <View style={styles.avatar}>
        <Icon name={lead.data.customer_type === "business" ? "domain" : "account"} size={28} color={colors.primary} />
      </View>
      <View style={{ flex: 1, gap: 2 }}>
        <Text variant="bodyBold" numberOfLines={1}>
          {leadName(lead)}
        </Text>
        <Text variant="caption" color={colors.slate}>
          {[lead.data.reference ?? "Not sent yet", lead.data.applicant_kind === "existing" ? "Repeat loan" : null].filter(Boolean).join(" · ")}
        </Text>
        {note ? (
          <Text variant="caption" color={colors.red}>
            {note}
          </Text>
        ) : null}
      </View>
      <StatusChip status={shown} label={LABEL[shown]} />
    </Pressable>
  );
}

export default function Home() {
  const insets = useSafeAreaInsets();
  const { officer } = useAuth();
  const dashboard = useStore(getDashboard);
  const leads = useStore(leadsByState);
  const [all, setAll] = useState(false);

  const rows = leads ? ORDER.flatMap((state) => leads[state].map((lead) => ({ lead, waiting: state === "waiting" }))) : [];
  const shown = all ? rows : rows.slice(0, FIRST);

  return (
    <View style={{ flex: 1, backgroundColor: colors.skyWash }}>
      <Waves />
      <WaveHeader
        title="My Work"
        subtitle={officer?.name ?? null}
        right={
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Settings"
            onPress={() => router.push("/settings")}
            style={{ width: TOUCH, height: TOUCH, alignItems: "center", justifyContent: "center" }}
          >
            <Icon name="cog-outline" size={30} color={colors.paper} />
          </Pressable>
        }
      />
      <ScrollView
        contentContainerStyle={{ paddingBottom: insets.bottom + space.xxl }}
        refreshControl={
          <RefreshControl
            refreshing={false}
            onRefresh={() => {
              if (!isSyncing()) syncNow();
            }}
          />
        }
      >
        <Page style={{ paddingHorizontal: space.lg, paddingTop: space.md, gap: space.lg }}>
          <Welcome name={officer?.name ?? null} />
          <Counts dashboard={dashboard} />

          <View style={{ flexDirection: "row", gap: space.md }}>
            <Button label="New Registration" icon="account-plus" onPress={() => router.push("/lead/new")} style={{ flex: 1 }} />
            <Button label="Repeat Loan" icon="sync" tone="secondary" onPress={() => router.push("/repeat-loan")} style={{ flex: 1 }} />
          </View>

          <View style={{ flexDirection: "row", alignItems: "center", marginTop: space.sm }}>
            <Text variant="heading" style={{ flex: 1 }}>
              My Submissions
            </Text>
            {rows.length > FIRST ? (
              <Pressable accessibilityRole="button" onPress={() => setAll((a) => !a)} style={{ flexDirection: "row", alignItems: "center", minHeight: TOUCH }}>
                <Text variant="bodyBold" color={colors.primary}>
                  {all ? "Show less" : `View All (${rows.length})`}
                </Text>
                <Icon name={all ? "chevron-up" : "chevron-right"} size={24} color={colors.primary} />
              </Pressable>
            ) : null}
          </View>

          {rows.length ? (
            <View style={[styles.card, { paddingHorizontal: space.lg, paddingVertical: space.xs }]}>
              {shown.map(({ lead, waiting }, i) => (
                <SubmissionRow key={lead.client_ref} lead={lead} waiting={waiting} last={i === shown.length - 1} />
              ))}
            </View>
          ) : leads ? (
            <Text color={colors.slate}>No registrations yet. Start one with New Registration, or pull down to fetch your work from the server.</Text>
          ) : null}
        </Page>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.paper,
    borderRadius: radius.xl,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.12,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 6 },
    elevation: 6,
  },
  art: {
    width: 120,
    height: 120,
    borderRadius: 60,
    backgroundColor: colors.actionWash,
    alignItems: "center",
    justifyContent: "center",
  },
  artBadge: {
    position: "absolute",
    left: 0,
    bottom: 4,
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: YELLOW,
    alignItems: "center",
    justifyContent: "center",
    borderWidth: 3,
    borderColor: colors.paper,
  },
  tile: {
    borderRadius: radius.lg,
    padding: space.lg,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.1,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 3,
  },
  bigTile: {
    flexGrow: 2,
    flexBasis: 260,
    backgroundColor: colors.primary,
    flexDirection: "row",
    alignItems: "center",
    gap: space.lg,
  },
  smallTile: {
    flexGrow: 1,
    flexBasis: 110,
    backgroundColor: colors.paper,
    alignItems: "center",
    gap: 2,
  },
  avatar: {
    width: 56,
    height: 56,
    borderRadius: radius.md,
    backgroundColor: colors.actionWash,
    alignItems: "center",
    justifyContent: "center",
  },
});
