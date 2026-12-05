/**
 * Before Android asks for location, say why: the visit's position shows the
 * reviewer where the customer was met. Shown only while Android has not been asked yet.
 */
import { Modal, View } from "react-native";
import { colors, radius, space } from "@/theme";
import { Button, Icon, Text } from "./ui";

export function LocationPrompt({ visible, onAllow, onLater }: { visible: boolean; onAllow: () => void; onLater: () => void }) {
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onLater} statusBarTranslucent>
      <View style={{ flex: 1, backgroundColor: "rgba(20,27,45,0.45)", alignItems: "center", justifyContent: "center", padding: space.xl }}>
        <View
          accessibilityRole="alert"
          style={{ width: "100%", maxWidth: 440, backgroundColor: colors.paper, borderRadius: radius.lg, padding: space.xl, gap: space.md, alignItems: "center" }}
        >
          <Icon name="map-marker-radius-outline" size={72} color={colors.primary} />
          <Text variant="heading" style={{ textAlign: "center" }}>
            Use your location?
          </Text>
          <Text color={colors.slate} style={{ textAlign: "center" }}>
            Fundit Field records where you met the customer, so the reviewer can see the visit took place. It works without
            signal, using GPS only, and only while you are capturing a loan application.
          </Text>
          <View style={{ alignSelf: "stretch", gap: space.sm, paddingTop: space.sm }}>
            <Button label="Allow location" icon="crosshairs-gps" onPress={onAllow} />
            <Button label="Not now" tone="quiet" onPress={onLater} />
          </View>
        </View>
      </View>
    </Modal>
  );
}
