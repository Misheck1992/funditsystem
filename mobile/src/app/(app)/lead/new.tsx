/** A new registration: individual or business. The form opens on its first step and asks for the visit's location. */
import { router } from "expo-router";
import { useState } from "react";
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, View } from "react-native";
import { Page } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Icon, type IconName, Text } from "@/components/ui";
import { Waves, WaveHeader } from "@/components/Waves";
import { useAuth } from "@/lib/auth";
import { createLead, type CustomerType } from "@/lib/store";
import { colors, radius, space } from "@/theme";

const YELLOW = "#F5C518";

const KINDS: { type: CustomerType; title: string; body: string; icon: IconName }[] = [
  { type: "individual", title: "Individual", body: "Register a single customer", icon: "account" },
  { type: "business", title: "Business", body: "Register a business or organisation", icon: "office-building" },
];

export default function NewLead() {
  const { officer } = useAuth();
  const [busy, setBusy] = useState<CustomerType | null>(null);

  const start = async (type: CustomerType) => {
    setBusy(type);
    try {
      const ref = await createLead(type, {}, officer?.branch_id ?? null);
      router.replace({ pathname: "/lead/[ref]/edit", params: { ref, gps: "1" } });
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not start the registration.", "failure");
      setBusy(null);
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.skyWash }}>
      <Waves />
      <WaveHeader title="New Registration" subtitle="Who is applying?" back />
      <ScrollView contentContainerStyle={{ paddingBottom: space.xxl }}>
        <Page style={{ paddingHorizontal: space.lg, paddingTop: space.xxl * 2, gap: space.xl, alignItems: "center" }}>
          <View style={styles.art}>
            <Icon name="clipboard-account-outline" size={80} color={colors.primary} />
            <View style={styles.plus}>
              <Icon name="plus" size={34} color={colors.paper} />
            </View>
          </View>
          <Text color={colors.ink} style={{ textAlign: "center", maxWidth: 560 }}>
            Choose the kind of customer. For a new loan to an existing customer, use Repeat Loan on the home screen instead.
          </Text>
          <View style={{ flexDirection: "row", flexWrap: "wrap", gap: space.lg, alignSelf: "stretch" }}>
            {KINDS.map((k) => (
              <Pressable
                key={k.type}
                accessibilityRole="button"
                accessibilityLabel={`${k.title}: ${k.body}`}
                disabled={busy !== null}
                onPress={() => start(k.type)}
                style={({ pressed }) => [styles.choice, { opacity: busy !== null && busy !== k.type ? 0.5 : pressed ? 0.85 : 1 }]}
              >
                <View style={{ flexDirection: "row", alignItems: "flex-start" }}>
                  <View style={styles.choiceIcon}>
                    <Icon name={k.icon} size={40} color={colors.primary} />
                  </View>
                  <View style={{ flex: 1 }} />
                  {busy === k.type ? <ActivityIndicator color={colors.primary} /> : <Icon name="chevron-right" size={32} color={colors.primary} />}
                </View>
                <Text variant="heading" color={colors.primaryDeep}>
                  {k.title}
                </Text>
                <Text color={colors.slate}>{k.body}</Text>
              </Pressable>
            ))}
          </View>
        </Page>
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  art: {
    width: 180,
    height: 150,
    borderRadius: 90,
    backgroundColor: colors.paper,
    elevation: 4,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.12,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    alignItems: "center",
    justifyContent: "center",
  },
  plus: {
    position: "absolute",
    right: 22,
    bottom: 4,
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: YELLOW,
    alignItems: "center",
    justifyContent: "center",
    borderWidth: 3,
    borderColor: colors.paper,
  },
  choice: {
    flexGrow: 1,
    flexBasis: 260,
    backgroundColor: colors.paper,
    borderRadius: radius.xl,
    padding: space.xl,
    gap: space.xs,
    borderBottomWidth: 6,
    borderBottomColor: colors.primary,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 6 },
    elevation: 5,
  },
  choiceIcon: {
    width: 72,
    height: 72,
    borderRadius: radius.lg,
    backgroundColor: colors.actionWash,
    alignItems: "center",
    justifyContent: "center",
  },
});
