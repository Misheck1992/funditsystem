/**
 * The frame of the sign-in, set-PIN and unlock screens: blue waves behind a
 * white card holding the logo, title, then the form. The waves are plain
 * rounded views, so no SVG library is needed.
 */
import { Image } from "expo-image";
import type { ReactNode } from "react";
import { KeyboardAvoidingView, ScrollView, StyleSheet, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { colors, radius, space } from "@/theme";
import { ConnectionStrip } from "./ConnectionStrip";
import { Page } from "./Screen";
import { Icon, type IconName, Text } from "./ui";
import { Waves } from "./Waves";

function Logo({ width, height }: { width: number; height: number }) {
  return (
    <Image
      source={require("@/assets/brand/fundit-logo.png")}
      style={{ width, height }}
      contentFit="contain"
      accessibilityLabel="Fundit Capital Solutions"
    />
  );
}

/** A soft tile with a glyph and a small round badge on its corner, like a keypad with a lock. */
function Badge({ icon, corner }: { icon: IconName; corner: IconName }) {
  return (
    <View style={styles.badge}>
      <Icon name={icon} size={60} color={colors.primary} />
      <View style={styles.badgeCorner}>
        <Icon name={corner} size={26} color={colors.primary} />
      </View>
    </View>
  );
}

/**
 * With a badge, the logo sits above the card and the badge leads the card
 * (set-PIN); without one, the logo leads the card (sign-in, unlock).
 */
export function AuthShell({
  title,
  subtitle,
  badge,
  children,
}: {
  title: string;
  subtitle?: string;
  badge?: { icon: IconName; corner: IconName };
  children: ReactNode;
}) {
  const insets = useSafeAreaInsets();
  return (
    <View style={{ flex: 1, backgroundColor: colors.skyWash }}>
      <Waves />
      <ConnectionStrip />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior="padding">
        <ScrollView
          keyboardShouldPersistTaps="handled"
          contentContainerStyle={{
            flexGrow: 1,
            justifyContent: "center",
            paddingHorizontal: space.xl,
            paddingTop: space.xxl,
            paddingBottom: insets.bottom + space.xxl,
          }}
        >
          <Page style={{ maxWidth: 560, gap: space.lg }}>
            {badge ? (
              <View style={{ alignItems: "center" }}>
                <Logo width={190} height={140} />
              </View>
            ) : null}
            <View style={styles.card}>
              <View style={{ alignItems: "center", gap: space.sm }}>
                {badge ? <Badge icon={badge.icon} corner={badge.corner} /> : <Logo width={220} height={160} />}
                <Text variant="display" color={colors.primaryDeep} style={{ textAlign: "center", marginTop: space.sm }}>
                  {title}
                </Text>
                {subtitle ? (
                  <Text color={colors.slate} style={{ textAlign: "center", maxWidth: 400 }}>
                    {subtitle}
                  </Text>
                ) : null}
              </View>
              {children}
            </View>
          </Page>
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

const styles = StyleSheet.create({
  badge: {
    width: 112,
    height: 112,
    borderRadius: radius.xl,
    backgroundColor: colors.actionWash,
    alignItems: "center",
    justifyContent: "center",
  },
  badgeCorner: {
    position: "absolute",
    right: -12,
    bottom: -12,
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: colors.paper,
    alignItems: "center",
    justifyContent: "center",
    elevation: 4,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.15,
    shadowRadius: 6,
    shadowOffset: { width: 0, height: 2 },
  },
  card: {
    backgroundColor: colors.paper,
    borderRadius: radius.xl,
    paddingHorizontal: space.xl + space.sm,
    paddingVertical: space.xxl,
    gap: space.xl,
    shadowColor: colors.primaryDeep,
    shadowOpacity: 0.18,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 10 },
    elevation: 10,
  },
});
