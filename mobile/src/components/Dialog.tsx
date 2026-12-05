/**
 * A question that has to be answered before going on: "Leave without saving?",
 * "Discard this draft?". The action that loses work is red and says what it
 * does; the safe one is plain.
 */
import { Modal, Pressable, View } from "react-native";
import { colors, radius, space, TOUCH } from "@/theme";
import { Text } from "./ui";

export interface DialogAction {
  label: string;
  onPress: () => void;
  tone?: "plain" | "primary" | "danger";
}

export function Dialog({
  visible,
  title,
  body,
  actions,
  onDismiss,
}: {
  visible: boolean;
  title: string;
  body?: string;
  actions: DialogAction[];
  onDismiss: () => void;
}) {
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onDismiss} statusBarTranslucent>
      <Pressable
        accessibilityLabel="Close"
        onPress={onDismiss}
        style={{ flex: 1, backgroundColor: "rgba(20,27,45,0.45)", alignItems: "center", justifyContent: "center", padding: space.xl }}
      >
        <Pressable
          onPress={() => {}}
          accessibilityRole="alert"
          style={{ width: "100%", maxWidth: 440, backgroundColor: colors.paper, borderRadius: radius.lg, padding: space.xl, gap: space.md, elevation: 8 }}
        >
          <Text variant="heading">{title}</Text>
          {body ? <Text color={colors.slate}>{body}</Text> : null}
          <View style={{ flexDirection: "row", flexWrap: "wrap", justifyContent: "flex-end", gap: space.sm, paddingTop: space.md }}>
            {actions.map((a) => {
              const tone = a.tone ?? "plain";
              const bg = tone === "danger" ? colors.redStrong : tone === "primary" ? colors.primary : "transparent";
              return (
                <Pressable
                  key={a.label}
                  accessibilityRole="button"
                  onPress={a.onPress}
                  style={({ pressed }) => ({
                    minHeight: TOUCH - 4,
                    paddingHorizontal: space.lg,
                    borderRadius: radius.md,
                    alignItems: "center",
                    justifyContent: "center",
                    backgroundColor: bg,
                    opacity: pressed ? 0.85 : 1,
                  })}
                >
                  <Text variant="bodyBold" color={tone === "plain" ? colors.primary : colors.paper}>
                    {a.label}
                  </Text>
                </Pressable>
              );
            })}
          </View>
        </Pressable>
      </Pressable>
    </Modal>
  );
}
