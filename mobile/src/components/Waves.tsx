/** Blue waves for the background of the sign-in screens and the dashboard. */
import { router } from "expo-router";
import type { ReactNode } from "react";
import { Pressable, StyleSheet, View } from "react-native";
import { colors, space, TOUCH } from "@/theme";
import { ConnectionStrip } from "./ConnectionStrip";
import { Icon, Text } from "./ui";

/** A huge circle placed so only a gentle arc of it shows on screen. */
function Arc({ size, centerX, edge, from, color, opacity = 1 }: { size: number; centerX: `${number}%`; edge: number; from: "top" | "bottom"; color: string; opacity?: number }) {
  return (
    <View
      style={{
        position: "absolute",
        width: size,
        height: size,
        borderRadius: size / 2,
        left: centerX,
        marginLeft: -size / 2,
        [from]: edge - size,
        backgroundColor: color,
        opacity,
      }}
    />
  );
}

export function Waves() {
  return (
    <View pointerEvents="none" style={StyleSheet.absoluteFill}>
      <Arc size={2600} centerX="30%" edge={340} from="top" color={colors.skyMid} />
      <Arc size={2600} centerX="55%" edge={215} from="top" color={colors.primary} />
      <Arc size={2000} centerX="75%" edge={250} from="bottom" color={colors.skyMid} />
      <Arc size={2600} centerX="30%" edge={150} from="bottom" color={colors.primary} />
    </View>
  );
}

/**
 * A screen on the waves: the connection strip, then a title on the blue band
 * with an optional back arrow and a button on the right.
 */
export function WaveHeader({
  title,
  subtitle,
  back,
  onBack,
  right,
}: {
  title: string;
  subtitle?: string | null;
  back?: boolean;
  onBack?: () => void;
  right?: ReactNode;
}) {
  return (
    <View>
      <ConnectionStrip />
      <View style={{ flexDirection: "row", alignItems: "center", paddingHorizontal: space.sm, paddingTop: space.sm, paddingBottom: space.lg, gap: space.xs }}>
        {back ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Back"
            onPress={onBack ?? (() => (router.canGoBack() ? router.back() : router.replace("/")))}
            style={{ width: TOUCH, height: TOUCH, alignItems: "center", justifyContent: "center" }}
          >
            <Icon name="arrow-left" size={28} color={colors.paper} />
          </Pressable>
        ) : (
          <View style={{ width: space.sm }} />
        )}
        <View style={{ flex: 1 }}>
          <Text variant="heading" color={colors.paper}>
            {title}
          </Text>
          {subtitle ? <Text color={colors.onPrimaryMuted}>{subtitle}</Text> : null}
        </View>
        {right}
      </View>
    </View>
  );
}
