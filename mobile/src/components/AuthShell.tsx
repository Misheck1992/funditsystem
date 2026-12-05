/** The frame of the sign-in, set-PIN and unlock screens: logo, title, then the form. */
import { Image } from "expo-image";
import type { ReactNode } from "react";
import { KeyboardAvoidingView, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { colors, space } from "@/theme";
import { ConnectionStrip } from "./ConnectionStrip";
import { Page } from "./Screen";
import { Text } from "./ui";

export function AuthShell({ title, subtitle, children }: { title: string; subtitle?: string; children: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <View style={{ flex: 1, backgroundColor: colors.paper }}>
      <ConnectionStrip />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{ flexGrow: 1, paddingHorizontal: space.xl, paddingTop: space.xxl * 1.5, paddingBottom: insets.bottom + space.xl }}
        >
          <Page style={{ maxWidth: 480, flex: 1, gap: space.xl }}>
            <View style={{ alignItems: "center", gap: space.sm }}>
              <Image
                source={require("@/assets/brand/fundit-logo.png")}
                style={{ width: 160, height: 96 }}
                contentFit="contain"
                accessibilityLabel="Fundit"
              />
              <Text variant="heading" color={colors.primary} style={{ textAlign: "center" }}>
                {title}
              </Text>
              {subtitle ? (
                <Text color={colors.slate} style={{ textAlign: "center" }}>
                  {subtitle}
                </Text>
              ) : null}
            </View>
            {children}
          </Page>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}
