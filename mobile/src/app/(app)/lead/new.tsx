/** A new lead: individual or business. The form opens on its first step and asks for the visit's location. */
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { Page, ScreenHeader } from "@/components/Screen";
import { toast } from "@/components/Toast";
import { Button, Text } from "@/components/ui";
import { useAuth } from "@/lib/auth";
import { createLead, type CustomerType } from "@/lib/store";
import { colors, space } from "@/theme";

export default function NewLead() {
  const { officer } = useAuth();
  const [busy, setBusy] = useState<CustomerType | null>(null);

  const start = async (type: CustomerType) => {
    setBusy(type);
    try {
      const ref = await createLead(type, {}, officer?.branch_id ?? null);
      router.replace({ pathname: "/lead/[ref]/edit", params: { ref, gps: "1" } });
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not start the lead.", "failure");
      setBusy(null);
    }
  };

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title="New lead" subtitle="Who is applying?" />
      <Page style={{ padding: space.lg, gap: space.lg }}>
        <Text color={colors.slate}>Choose the kind of customer. For a new loan to an existing customer, use Repeat loan on the home screen instead.</Text>
        <Button label="Individual" icon="account" onPress={() => start("individual")} busy={busy === "individual"} disabled={busy !== null} />
        <Button label="Business" icon="domain" tone="secondary" onPress={() => start("business")} busy={busy === "business"} disabled={busy !== null} />
      </Page>
    </View>
  );
}
