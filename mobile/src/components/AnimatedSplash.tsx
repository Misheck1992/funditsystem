/**
 * The opening moment: picks up from the still native splash (the logo on
 * blue), settles the logo, sends two rings out from it like an alert beacon,
 * brings in the name, then fades to reveal the app. About 1.6 s; a plain fade
 * when the phone asks for reduced motion. It waits for the app to be ready,
 * so it never ends on a blank screen.
 */
import { Image } from "expo-image";
import { useEffect, useState } from "react";
import { AccessibilityInfo, Animated, Easing, StyleSheet, View } from "react-native";
import { colors, space } from "@/theme";
import { Text } from "./ui";

const LOGO = 132;

export function AnimatedSplash({ ready, onShown, onDone }: { ready: boolean; onShown: () => void; onDone: () => void }) {
  const [{ logo, ring1, ring2, words, exit }] = useState(() => ({
    logo: new Animated.Value(0),
    ring1: new Animated.Value(0),
    ring2: new Animated.Value(0),
    words: new Animated.Value(0),
    exit: new Animated.Value(1),
  }));
  const [introDone, setIntroDone] = useState(false);
  const [reduced, setReduced] = useState<boolean | null>(null);

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled().then(setReduced, () => setReduced(false));
  }, []);

  // The intro plays while the app gets ready behind it.
  useEffect(() => {
    if (reduced === null) return;
    if (reduced) {
      // No movement: everything simply appears, then the fade out follows.
      Animated.parallel([
        Animated.timing(logo, { toValue: 1, duration: 0, useNativeDriver: true }),
        Animated.timing(words, { toValue: 1, duration: 0, useNativeDriver: true }),
      ]).start(() => setIntroDone(true));
      return;
    }
    const pulse = (v: Animated.Value) => Animated.timing(v, { toValue: 1, duration: 900, easing: Easing.out(Easing.cubic), useNativeDriver: true });
    Animated.parallel([
      Animated.spring(logo, { toValue: 1, friction: 6, tension: 60, useNativeDriver: true }),
      Animated.sequence([Animated.delay(150), pulse(ring1)]),
      Animated.sequence([Animated.delay(450), pulse(ring2)]),
      Animated.sequence([
        Animated.delay(350),
        Animated.timing(words, { toValue: 1, duration: 450, easing: Easing.out(Easing.cubic), useNativeDriver: true }),
      ]),
    ]).start(() => setIntroDone(true));
  }, [reduced, logo, ring1, ring2, words]);

  // Then it leaves, once the app is ready to be seen.
  useEffect(() => {
    if (!introDone || !ready) return;
    Animated.timing(exit, { toValue: 0, duration: reduced ? 200 : 320, delay: reduced ? 0 : 150, useNativeDriver: true }).start(onDone);
  }, [introDone, ready, reduced, exit, onDone]);

  const ring = (v: Animated.Value) => ({
    opacity: v.interpolate({ inputRange: [0, 0.15, 1], outputRange: [0, 0.55, 0] }),
    transform: [{ scale: v.interpolate({ inputRange: [0, 1], outputRange: [1, 2.6] }) }],
  });

  return (
    <Animated.View
      onLayout={onShown}
      pointerEvents={introDone && ready ? "none" : "auto"}
      accessibilityLabel="Fundit Field is starting"
      style={[StyleSheet.absoluteFill, { backgroundColor: colors.primary, alignItems: "center", justifyContent: "center", opacity: exit }]}
    >
      <View style={{ width: LOGO, height: LOGO, alignItems: "center", justifyContent: "center" }}>
        <Animated.View style={[styles.ring, ring(ring1)]} />
        <Animated.View style={[styles.ring, ring(ring2)]} />
        <Animated.View
          style={{
            width: LOGO,
            height: LOGO,
            borderRadius: LOGO / 2,
            backgroundColor: colors.paper,
            alignItems: "center",
            justifyContent: "center",
            opacity: logo.interpolate({ inputRange: [0, 0.4, 1], outputRange: [0, 1, 1] }),
            transform: [{ scale: logo.interpolate({ inputRange: [0, 1], outputRange: [0.82, 1] }) }],
          }}
        >
          <Image source={require("@/assets/brand/fundit-mark.png")} style={{ width: LOGO - 16, height: LOGO - 16 }} contentFit="contain" />
        </Animated.View>
      </View>

      <Animated.View
        style={{
          alignItems: "center",
          gap: space.xs,
          marginTop: space.xxl,
          opacity: words,
          transform: [{ translateY: words.interpolate({ inputRange: [0, 1], outputRange: [14, 0] }) }],
        }}
      >
        <Text variant="display" color={colors.paper}>
          Fundit Field
        </Text>
        <Text color={colors.onPrimaryMuted}>Loan applications in the field</Text>
      </Animated.View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  ring: {
    position: "absolute",
    width: LOGO,
    height: LOGO,
    borderRadius: LOGO / 2,
    borderWidth: 3,
    borderColor: "#FFFFFF",
  },
});
