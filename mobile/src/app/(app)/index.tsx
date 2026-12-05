/** Home: My performance, then the officer's leads by state. */
import { router } from "expo-router";
import { RefreshControl, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { LeadRow } from "@/components/LeadRow";
import { HeaderButton, Page, ScreenHeader } from "@/components/Screen";
import { Button, Text } from "@/components/ui";
import { useAuth } from "@/lib/auth";
import { useStore } from "@/lib/events";
import { getDashboard, leadsByState, type LeadState } from "@/lib/store";
import { isSyncing, syncNow } from "@/lib/sync";
import { colors, radius, space, type } from "@/theme";

const TILES: [keyof NonNullable<Awaited<ReturnType<typeof getDashboard>>>, string][] = [
  ["submitted_total", "Submissions to date"],
  ["submitted_month", "Submissions this month"],
  ["approved_month", "Approved this month"],
  ["rejected", "Rejected"],
  ["sent_back", "Sent back"],
];

const LISTS: [LeadState, string][] = [
  ["sent_back", "Sent back to you"],
  ["waiting", "Waiting to send"],
  ["draft", "Drafts"],
  ["submitted", "Submitted"],
  ["approved", "Approved"],
  ["rejected", "Rejected"],
];

export default function Home() {
  const insets = useSafeAreaInsets();
  const { officer } = useAuth();
  const dashboard = useStore(getDashboard);
  const leads = useStore(leadsByState);

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader
        title="My work"
        subtitle={officer?.name ?? null}
        back={null}
        right={<HeaderButton icon="cog-outline" label="Settings" onPress={() => router.push("/settings")} />}
      />
      <ScrollView
        contentContainerStyle={{ paddingBottom: insets.bottom + space.xxl }}
        refreshControl={<RefreshControl refreshing={false} onRefresh={() => {
          if (!isSyncing()) syncNow();
        }} />}
      >
        <Page style={{ padding: space.lg, gap: space.lg }}>
          <View style={{ gap: space.sm }}>
            <Text variant="overline" color={colors.primary}>
              MY PERFORMANCE
            </Text>
            <View style={{ flexDirection: "row", flexWrap: "wrap", gap: space.sm }}>
              {TILES.map(([key, label]) => (
                <View
                  key={key}
                  style={{ flexGrow: 1, flexBasis: "30%", minWidth: 140, backgroundColor: colors.paper, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, padding: space.md }}
                >
                  <Text style={type.figure}>{dashboard ? String(dashboard[key] ?? 0) : "–"}</Text>
                  <Text variant="caption" color={colors.slate}>
                    {label}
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

          <View style={{ flexDirection: "row", gap: space.md }}>
            <Button label="New lead" icon="account-plus" onPress={() => router.push("/lead/new")} style={{ flex: 1 }} />
            <Button label="Repeat loan" icon="account-convert" tone="secondary" onPress={() => router.push("/repeat-loan")} style={{ flex: 1 }} />
          </View>

          {leads
            ? LISTS.map(([state, title]) =>
                leads[state].length ? (
                  <View key={state} style={{ gap: space.sm }}>
                    <Text variant="title">
                      {title} ({leads[state].length})
                    </Text>
                    {leads[state].map((lead) => (
                      <LeadRow key={lead.client_ref} lead={lead} waiting={state === "waiting"} />
                    ))}
                  </View>
                ) : null
              )
            : null}
          {leads && Object.values(leads).every((l) => l.length === 0) ? (
            <Text color={colors.slate}>No leads yet. Start one with New lead, or pull down to fetch your work from the server.</Text>
          ) : null}
        </Page>
      </ScrollView>
    </View>
  );
}
