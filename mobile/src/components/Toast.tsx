/**
 * Short confirmations at the bottom of the screen: "Saved on this phone",
 * "Could not download the lists". One at a time; each says what happened.
 */
import { useEffect, useState } from "react";
import { Animated, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { colors, radius, space } from "@/theme";
import { Icon, Text } from "./ui";

type Tone = "success" | "failure";
interface Toast {
  id: number;
  tone: Tone;
  message: string;
}

let show: ((t: Toast) => void) | null = null;
let next = 1;

export function toast(message: string, tone: Tone = "success") {
  show?.({ id: next++, tone, message });
}

export function ToastHost() {
  const insets = useSafeAreaInsets();
  const [current, setCurrent] = useState<Toast | null>(null);
  const [opacity] = useState(() => new Animated.Value(0));

  useEffect(() => {
    show = setCurrent;
    return () => {
      show = null;
    };
  }, []);

  useEffect(() => {
    if (!current) return;
    Animated.timing(opacity, { toValue: 1, duration: 160, useNativeDriver: true }).start();
    const t = setTimeout(
      () => Animated.timing(opacity, { toValue: 0, duration: 200, useNativeDriver: true }).start(() => setCurrent(null)),
      current.tone === "failure" ? 5000 : 3000
    );
    return () => clearTimeout(t);
  }, [current, opacity]);

  if (!current) return null;
  const failure = current.tone === "failure";
  return (
    <View pointerEvents="none" style={{ position: "absolute", left: 0, right: 0, bottom: insets.bottom + 96, alignItems: "center" }}>
      <Animated.View
        accessibilityLiveRegion="polite"
        style={{
          opacity,
          maxWidth: 560,
          marginHorizontal: space.lg,
          flexDirection: "row",
          alignItems: "center",
          gap: space.md,
          paddingVertical: space.md,
          paddingHorizontal: space.lg,
          borderRadius: radius.md,
          backgroundColor: failure ? colors.redStrong : colors.ink,
          elevation: 6,
        }}
      >
        <Icon name={failure ? "alert-circle" : "check-circle"} color={failure ? colors.paper : "#6EE7A8"} />
        <Text variant="bodyBold" color={colors.paper} style={{ flexShrink: 1 }}>
          {current.message}
        </Text>
      </Animated.View>
    </View>
  );
}
