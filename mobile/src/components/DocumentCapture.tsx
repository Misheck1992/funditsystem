/**
 * One document type on a lead: take a photo, choose a file (image or PDF), or
 * for a signature, draw it. Shows what is already attached and whether it
 * has reached the server.
 */
import * as DocumentPicker from "expo-document-picker";
import * as ImagePicker from "expo-image-picker";
import { useState } from "react";
import { View } from "react-native";
import { storeFile, storeImage, storePng } from "@/lib/capture";
import { DOC_LABELS } from "@/lib/forms";
import { addDocument, type LocalDocument } from "@/lib/store";
import { colors, radius, space } from "@/theme";
import { DocumentThumbs } from "./DocumentPreview";
import { SignaturePad } from "./SignaturePad";
import { toast } from "./Toast";
import { Button, Icon, Text } from "./ui";

export function DocumentCapture({
  leadRef,
  docType,
  docs,
  maxKb,
  applicationRef = null,
  shareholderId = null,
  required,
  disabled,
  ensureApplication,
}: {
  leadRef: string;
  docType: string;
  docs: LocalDocument[];
  maxKb: number;
  applicationRef?: string | null;
  /** The shareholder's server id, for their ID file. */
  shareholderId?: number | null;
  required?: boolean;
  disabled?: boolean;
  /** For a loan application not saved yet: saves it as a draft and returns its ref (null if it cannot be saved). */
  ensureApplication?: () => Promise<string | null>;
}) {
  const [busy, setBusy] = useState(false);
  const [signing, setSigning] = useState(false);
  const mine = docs.filter(
    (d) => d.doc_type === docType && (d.application_ref ?? null) === applicationRef && (d.shareholder_id ?? null) === shareholderId
  );

  const save = async (stored: () => Promise<{ uri: string; bytes: number }>) => {
    setBusy(true);
    try {
      const file = await stored();
      const appRef = applicationRef ?? (ensureApplication ? await ensureApplication() : null);
      if (ensureApplication && !appRef) return;
      await addDocument(leadRef, { doc_type: docType, uri: file.uri, bytes: file.bytes, application_ref: appRef, shareholder_id: shareholderId });
      toast(`${DOC_LABELS[docType] ?? docType} added`);
    } catch (err) {
      toast(err instanceof Error ? err.message : "The document could not be saved.", "failure");
    } finally {
      setBusy(false);
    }
  };

  const camera = async () => {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) return toast("Allow the camera for Fundit Field in Android settings.", "failure");
    const r = await ImagePicker.launchCameraAsync({ mediaTypes: ["images"], quality: 1 });
    if (r.canceled || !r.assets[0]) return;
    const a = r.assets[0];
    await save(() => storeImage(a.uri, a.width, maxKb));
  };

  const pick = async () => {
    const r = await DocumentPicker.getDocumentAsync({ type: ["image/jpeg", "image/png", "application/pdf"], copyToCacheDirectory: true });
    if (r.canceled || !r.assets[0]) return;
    const a = r.assets[0];
    const mime = a.mimeType ?? (a.name.toLowerCase().endsWith(".pdf") ? "application/pdf" : "image/jpeg");
    await save(() => (mime === "image/jpeg" ? storeImage(a.uri, undefined, maxKb) : storeFile(a.uri, mime, maxKb)));
  };

  return (
    <View style={{ gap: space.sm, padding: space.md, borderRadius: radius.md, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.paper }}>
      <View style={{ flexDirection: "row", alignItems: "center", gap: space.sm }}>
        <Icon name={mine.length ? "check-circle" : "file-document-outline"} size={22} color={mine.length ? colors.success : colors.slate} />
        <Text variant="bodyBold" style={{ flex: 1 }}>
          {DOC_LABELS[docType] ?? docType}
          {required ? <Text color={colors.red}> *</Text> : null}
        </Text>
        <Text variant="caption" color={colors.slate}>
          {mine.length === 0 ? "None yet" : mine.map((d) => (d.server_id ? "Sent" : "Waiting to send")).join(", ")}
        </Text>
      </View>
      <DocumentThumbs docs={mine} label={DOC_LABELS[docType] ?? docType} />
      {disabled ? null : docType === "signature" ? (
        <Button label="Sign on screen" icon="draw" tone="secondary" onPress={() => setSigning(true)} busy={busy} />
      ) : (
        <View style={{ flexDirection: "row", gap: space.sm }}>
          <Button label="Take photo" icon="camera" tone="secondary" onPress={camera} busy={busy} style={{ flex: 1 }} />
          <Button label="Choose file" icon="paperclip" tone="quiet" onPress={pick} disabled={busy} style={{ flex: 1 }} />
        </View>
      )}
      <SignaturePad
        visible={signing}
        onCancel={() => setSigning(false)}
        onSave={(b64) => {
          setSigning(false);
          save(() => storePng(b64));
        }}
      />
    </View>
  );
}
