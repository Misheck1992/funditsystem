/** A new loan for one of the officer's own customers: search, pick, then fill the application. */
import { router } from "expo-router";
import { useState } from "react";
import { FlatList, Pressable, View } from "react-native";
import { KeyboardScreen, Page, ScreenHeader } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Field, Icon, Text } from "@/components/ui";
import { searchCustomers, type Customer } from "@/lib/applications";
import { useStore } from "@/lib/events";
import { getCustomers, startRepeatLoan } from "@/lib/store";
import { colors, radius, space } from "@/theme";

export default function RepeatLoan() {
  const customers = useStore(getCustomers) ?? [];
  const [query, setQuery] = useState("");
  const [busy, setBusy] = useState(false);
  const found = searchCustomers(customers, query);

  const pick = async (c: Customer) => {
    if (busy) return;
    setBusy(true);
    try {
      const { ref, existing } = await startRepeatLoan({ id: c.id, type: c.type, name: c.name });
      if (existing) {
        // An open loan for this customer is already on the tablet: carry on with that one.
        toast(`${c.name} already has an open loan here. Opening it.`);
        router.replace({ pathname: "/lead/[ref]", params: { ref } });
      } else {
        router.replace({ pathname: "/lead/[ref]/application", params: { ref, app: "" } });
      }
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not start the loan.", "failure");
      setBusy(false);
    }
  };

  return (
    <KeyboardScreen>
      <ScreenHeader title="Repeat loan" subtitle="Your customers" />
      <Page style={{ padding: space.lg, gap: space.md, flex: 1 }}>
        <Field label="Search" icon="magnify" value={query} onChangeText={setQuery} placeholder="Name, ID number or phone" autoCapitalize="none" />
        <FlatList
          data={found}
          keyExtractor={(c) => `${c.type}:${c.id}`}
          contentContainerStyle={{ gap: space.sm, paddingBottom: space.xxl }}
          keyboardShouldPersistTaps="handled"
          ListEmptyComponent={
            <Text color={colors.slate}>
              {customers.length ? "No customer matches." : "No customers on the tablet yet. They arrive with the first sync with signal."}
            </Text>
          }
          renderItem={({ item: c }) => {
            const rejected = (c.approval_status ?? "").toLowerCase() === "rejected";
            return (
              <Pressable
                accessibilityRole="button"
                disabled={rejected}
                onPress={() => pick(c)}
                style={{ backgroundColor: colors.paper, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, padding: space.md, gap: 2, opacity: rejected ? 0.6 : 1 }}
              >
                <View style={{ flexDirection: "row", gap: space.sm, alignItems: "center" }}>
                  <Icon name={c.type === "business" ? "domain" : "account"} size={22} color={colors.slate} />
                  <Text variant="bodyBold" style={{ flex: 1 }}>
                    {c.name}
                  </Text>
                </View>
                <Text variant="caption" color={colors.slate}>
                  {[c.id_number, c.phone, c.branch].filter(Boolean).join(" · ")}
                </Text>
                {rejected ? (
                  <Text variant="caption" color={colors.red}>
                    Rejected: cannot take a new loan.
                  </Text>
                ) : null}
              </Pressable>
            );
          }}
        />
      </Page>
    </KeyboardScreen>
  );
}
