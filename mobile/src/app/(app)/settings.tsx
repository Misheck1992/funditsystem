/** Who is signed in, where the server is (development builds), and sign-out. */
import { useState } from "react";
import { View } from "react-native";
import { Dialog } from "@/components/Dialog";
import { Card, Page, ScreenHeader } from "@/components/Screen";
import { Banner, Button, Text } from "@/components/ui";
import { useAuth } from "@/lib/auth";
import { API_URL } from "@/lib/config";
import { useStore } from "@/lib/events";
import { waitingCount } from "@/lib/sync";
import { colors, space } from "@/theme";

export default function Settings() {
  const { officer, signOut } = useAuth();
  const waiting = useStore(waitingCount) ?? 0;
  const [confirm, setConfirm] = useState(false);
  const [blocked, setBlocked] = useState(false);
  const [busy, setBusy] = useState(false);

  const doSignOut = async () => {
    setConfirm(false);
    setBusy(true);
    try {
      if ((await signOut()) === "queue-not-empty") setBlocked(true);
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title="Settings" />
      <Page style={{ padding: space.lg, gap: space.md }}>
        <Card style={{ gap: space.xs }}>
          <Text variant="caption" color={colors.slate}>
            Signed in as
          </Text>
          <Text variant="title">{officer?.name ?? "—"}</Text>
        </Card>
        {__DEV__ ? (
          <Card style={{ gap: space.xs }}>
            <Text variant="caption" color={colors.slate}>
              Server (development build)
            </Text>
            <Text selectable>{API_URL}</Text>
          </Card>
        ) : null}
        {blocked || waiting > 0 ? (
          <Banner
            tone="amber"
            icon="cloud-upload-outline"
            title="Send your waiting work first"
            body={`${waiting} ${waiting === 1 ? "item is" : "items are"} still on this tablet. Sign-out wipes the tablet, so it is allowed only once everything has been sent.`}
          />
        ) : null}
        <Button label="Sign out" tone="danger" icon="logout" onPress={() => setConfirm(true)} busy={busy} />
        <Dialog
          visible={confirm}
          title="Sign out of this tablet?"
          body="Everything stored on the tablet is deleted. You will need your password and signal to sign in again."
          onDismiss={() => setConfirm(false)}
          actions={[
            { label: "Cancel", tone: "plain", onPress: () => setConfirm(false) },
            { label: "Sign out", tone: "danger", onPress: doSignOut },
          ]}
        />
      </Page>
    </View>
  );
}
