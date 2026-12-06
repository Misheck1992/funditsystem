/**
 * The documents attached to one slot, as thumbnails. Tapping one shows it: a photo or signature
 * full screen in the app, a PDF in the tablet's PDF viewer. Works on drafts and on submitted leads.
 */
import { Image } from "expo-image";
import { File } from "expo-file-system";
import { useState } from "react";
import { ActivityIndicator, Modal, Pressable, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { docFile, docKind, localDocFile } from "@/lib/docFiles";
import type { LocalDocument } from "@/lib/store";
import { colors, radius, space } from "@/theme";
import { toast } from "./Toast";
import { Icon, Text } from "./ui";

const SIZE = 88;

export function DocumentThumbs({ docs, label }: { docs: LocalDocument[]; label: string }) {
  const [opening, setOpening] = useState<string | null>(null);
  const [shown, setShown] = useState<string | null>(null);
  // Re-render after a fetch so the thumbnail of a document fetched from the server appears.
  const [, setFetched] = useState(0);

  if (!docs.length) return null;

  const open = async (d: LocalDocument) => {
    setOpening(d.client_ref);
    try {
      const file = await docFile(d);
      setFetched((n) => n + 1);
      if (docKind(d) === "pdf") await File.preview(file, { mimeType: "application/pdf", title: label });
      else setShown(file.uri);
    } catch (err) {
      toast(err instanceof Error ? err.message : "The document could not be opened.", "failure");
    } finally {
      setOpening(null);
    }
  };

  return (
    <View style={{ flexDirection: "row", flexWrap: "wrap", gap: space.sm }}>
      {docs.map((d, i) => {
        const local = localDocFile(d);
        const pdf = docKind(d) === "pdf";
        return (
          <Pressable
            key={d.client_ref}
            accessibilityRole="button"
            accessibilityLabel={`View ${label}${docs.length > 1 ? ` ${i + 1}` : ""}`}
            onPress={() => open(d)}
            style={({ pressed }) => ({
              width: SIZE,
              height: SIZE,
              borderRadius: radius.md,
              borderWidth: 1,
              borderColor: colors.line,
              backgroundColor: colors.skyWash,
              overflow: "hidden",
              alignItems: "center",
              justifyContent: "center",
              opacity: pressed ? 0.7 : 1,
            })}
          >
            {local && !pdf ? (
              <Image source={{ uri: local.uri }} style={{ width: SIZE, height: SIZE }} contentFit="cover" />
            ) : (
              <View style={{ alignItems: "center", gap: 2 }}>
                <Icon name={pdf ? "file-pdf-box" : "image-outline"} size={30} color={colors.primary} />
                <Text variant="caption" color={colors.primary}>
                  {pdf ? "Open PDF" : "View"}
                </Text>
              </View>
            )}
            {opening === d.client_ref ? (
              <View style={{ position: "absolute", inset: 0, alignItems: "center", justifyContent: "center", backgroundColor: "rgba(255,255,255,0.7)" }}>
                <ActivityIndicator color={colors.primary} />
              </View>
            ) : null}
          </Pressable>
        );
      })}
      <ImageViewer uri={shown} title={label} onClose={() => setShown(null)} />
    </View>
  );
}

function ImageViewer({ uri, title, onClose }: { uri: string | null; title: string; onClose: () => void }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={uri !== null} animationType="fade" onRequestClose={onClose} statusBarTranslucent>
      <View style={{ flex: 1, backgroundColor: "#000" }}>
        <View style={{ flexDirection: "row", alignItems: "center", paddingTop: insets.top + space.sm, paddingHorizontal: space.md, paddingBottom: space.sm, gap: space.sm }}>
          <Text variant="bodyBold" color="#fff" style={{ flex: 1 }}>
            {title}
          </Text>
          <Pressable accessibilityRole="button" accessibilityLabel="Close" onPress={onClose} hitSlop={12} style={{ padding: space.sm }}>
            <Icon name="close" size={28} color="#fff" />
          </Pressable>
        </View>
        {uri ? <Image source={{ uri }} style={{ flex: 1, marginBottom: insets.bottom, backgroundColor: "#fff" }} contentFit="contain" /> : null}
      </View>
    </Modal>
  );
}
