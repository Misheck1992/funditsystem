/**
 * A screen's frame: the connection bar at the very top, then a header (blue,
 * or white for forms and lists), the content, and an optional bar of actions
 * at the bottom. On a tablet the content keeps a phone-like width.
 */
import { router } from "expo-router";
import type { ReactNode } from "react";
import { KeyboardAvoidingView, Pressable, View, type StyleProp, type ViewStyle } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { colors, MAX_WIDTH, space, TOUCH } from "@/theme";
import { ConnectionStrip } from "./ConnectionStrip";
import { Icon, Text, type IconName } from "./ui";

export function ScreenHeader({
  title,
  subtitle,
  back = "arrow-left",
  onBack,
  right,
  tone = "dark",
  strip = true,
}: {
  title: string;
  subtitle?: string | null;
  back?: IconName | null;
  onBack?: () => void;
  right?: ReactNode;
  tone?: "dark" | "light";
  strip?: boolean;
}) {
  const insets = useSafeAreaInsets();
  const dark = tone === "dark";
  const fg = dark ? colors.paper : colors.ink;
  return (
    <View>
      {strip ? <ConnectionStrip /> : null}
      <View
        style={{
          backgroundColor: dark ? colors.primary : colors.paper,
          paddingTop: strip ? 0 : insets.top,
          borderBottomWidth: dark ? 0 : 1,
          borderBottomColor: colors.line,
        }}
      >
        <View style={{ minHeight: TOUCH + 20, flexDirection: "row", alignItems: "center", paddingHorizontal: space.xs, gap: space.xs }}>
          {back ? (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel={back === "close" ? "Close" : "Back"}
              onPress={onBack ?? (() => (router.canGoBack() ? router.back() : router.replace("/")))}
              style={{ width: TOUCH, height: TOUCH, alignItems: "center", justifyContent: "center" }}
            >
              <Icon name={back} color={fg} size={26} />
            </Pressable>
          ) : (
            <View style={{ width: space.md }} />
          )}
          <View style={{ flex: 1, paddingVertical: space.sm }}>
            <Text variant="title" color={fg} numberOfLines={1}>
              {title}
            </Text>
            {subtitle ? (
              <Text variant="caption" color={dark ? colors.onPrimaryMuted : colors.slate} numberOfLines={1}>
                {subtitle}
              </Text>
            ) : null}
          </View>
          {right}
        </View>
      </View>
    </View>
  );
}

export function HeaderButton({
  icon,
  label,
  onPress,
  tone = "dark",
}: {
  icon: IconName;
  label: string;
  onPress: () => void;
  tone?: "dark" | "light";
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={onPress}
      style={{ width: TOUCH, height: TOUCH, alignItems: "center", justifyContent: "center" }}
    >
      <Icon name={icon} color={tone === "dark" ? colors.paper : colors.ink} size={26} />
    </Pressable>
  );
}

/** A text action in the header, such as "Save draft". */
export function HeaderTextButton({ label, onPress, disabled }: { label: string; onPress: () => void; disabled?: boolean }) {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      disabled={disabled}
      style={{ minHeight: TOUCH, paddingHorizontal: space.md, justifyContent: "center", opacity: disabled ? 0.4 : 1 }}
    >
      <Text variant="bodyBold" color={colors.primary}>
        {label}
      </Text>
    </Pressable>
  );
}

/** Keeps content at a readable width on a tablet. */
export function Page({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  return <View style={[{ width: "100%", maxWidth: MAX_WIDTH, alignSelf: "center" }, style]}>{children}</View>;
}

/** Actions pinned to the bottom of the screen, above the system bar. */
export function BottomBar({ children }: { children: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <View
      style={{
        backgroundColor: colors.paper,
        borderTopWidth: 1,
        borderTopColor: colors.line,
        paddingTop: space.md,
        paddingHorizontal: space.lg,
        paddingBottom: insets.bottom + space.md,
      }}
    >
      <Page style={{ gap: space.sm }}>{children}</Page>
    </View>
  );
}

/** A small heading over a group, like "WHAT" or "OFFICER DETAILS". */
export function Overline({ children, color = colors.primary }: { children: string; color?: string }) {
  return (
    <Text variant="overline" color={color} style={{ paddingHorizontal: space.xs, paddingTop: space.xl, paddingBottom: space.sm }}>
      {children.toUpperCase()}
    </Text>
  );
}

/** A white card with a hairline border, the mockups' basic container. */
export function Card({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  return (
    <View
      style={[
        {
          backgroundColor: colors.paper,
          borderRadius: 24,
          padding: space.xl,
          shadowColor: colors.primaryDeep,
          shadowOpacity: 0.08,
          shadowRadius: 14,
          shadowOffset: { width: 0, height: 4 },
          elevation: 3,
        },
        style,
      ]}
    >
      {children}
    </View>
  );
}

/**
 * A screen with text inputs. Android draws the app under the keyboard (edge to edge), so the
 * screen must shrink itself when the keyboard opens; otherwise the keyboard covers the field
 * being typed in and the buttons at the bottom.
 */
export function KeyboardScreen({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  return (
    <KeyboardAvoidingView behavior="padding" style={[{ flex: 1 }, style]}>
      {children}
    </KeyboardAvoidingView>
  );
}
