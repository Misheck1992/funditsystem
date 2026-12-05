/**
 * The bar at the top of every screen: online or not on the left, what is
 * waiting on the right. Green when everything has reached Fundit, amber whenever
 * work is held on the tablet, grey when offline, so nobody walks away from
 * signal thinking an application has gone. Opens the send queue.
 */
import { router } from "expo-router";
import { ActivityIndicator, Pressable, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useAuth } from "@/lib/auth";
import { useOnline } from "@/lib/connectivity";
import { getMeta } from "@/lib/db";
import { useStore } from "@/lib/events";
import { isSyncing, waitingCount } from "@/lib/sync";
import { colors, space } from "@/theme";
import { ago, Icon, Text } from "./ui";

export function ConnectionStrip() {
  const insets = useSafeAreaInsets();
  const online = useOnline();
  const { expired } = useAuth();
  const state = useStore(async () => ({
    waiting: await waitingCount(),
    last: await getMeta("sync.last"),
    error: await getMeta("sync.error"),
    syncing: isSyncing(),
  }));
  const waiting = state?.waiting ?? 0;
  const failed = online && !expired && !state?.syncing && !!state?.error;
  const held = waiting > 0 || expired || failed;

  const bg = !online ? colors.offline : held ? colors.amberStrong : colors.successStrong;

  let right: string;
  if (expired) right = waiting ? `Sign in to send ${waiting}` : "Sign in again";
  else if (state?.syncing && online) right = waiting ? `Sending ${waiting}…` : "Checking…";
  else if (failed) right = "Refresh failed";
  else if (waiting) right = `${waiting} waiting to send`;
  else right = online ? "All synced" : `Synced ${ago(state?.last)}`;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${online ? "Online" : "Offline"}. ${right}${failed ? `: ${state?.error}` : ""}. Open the send queue.`}
      onPress={() => router.push(expired ? "/sign-in" : "/sync")}
      style={{ backgroundColor: bg, paddingTop: insets.top }}
    >
      <View style={{ minHeight: 36, flexDirection: "row", alignItems: "center", gap: space.sm, paddingHorizontal: space.lg }}>
        <Icon name={online ? "wifi" : "wifi-off"} size={18} color={colors.paper} />
        <Text variant="label" color={colors.paper} style={{ flex: 1 }}>
          {online ? "Online" : "Offline"}
        </Text>
        <Text variant="label" color={colors.paper} numberOfLines={1}>
          {right}
        </Text>
        {state?.syncing && online ? (
          <ActivityIndicator size="small" color={colors.paper} />
        ) : (
          <Icon name={expired ? "account-alert-outline" : failed ? "alert-circle-outline" : "sync"} size={18} color={colors.paper} />
        )}
      </View>
    </Pressable>
  );
}
