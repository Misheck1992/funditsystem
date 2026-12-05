/**
 * Online sign-in with the Fundit admin username and password. Needed once
 * before going to the field, then again only after 7 days without signal,
 * after five wrong PINs, or after signing out.
 */
import { Redirect } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { AuthShell } from "@/components/AuthShell";
import { Banner, Button, Field } from "@/components/ui";
import { signInMessage } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { space } from "@/theme";

export default function SignIn() {
  const { signedIn, expired, officer, signIn } = useAuth();
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (signedIn && !expired) return <Redirect href="/" />;

  const send = async () => {
    setError(null);
    if (!username.trim() || !password) return setError("Enter your username and password.");
    setBusy(true);
    try {
      await signIn(username, password);
      setPassword("");
    } catch (err) {
      setError(signInMessage(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthShell title="Fundit Field" subtitle="Register potential customers and capture their information in the field.">
      {officer ? (
        <Banner
          tone="amber"
          icon="account-clock-outline"
          title={`Sign in again, ${officer.name}`}
          body="Your work is safe on this tablet. Sign in to send it and get updates."
        />
      ) : null}
      {error ? <Banner tone="red" icon="alert-circle-outline" title={error} /> : null}
      <View style={{ gap: space.lg }}>
        <Field label="Username" icon="account-outline" value={username} onChangeText={setUsername} placeholder="Enter your username" autoCapitalize="none" autoComplete="username" />
        <Field
          label="Password"
          icon="lock-outline"
          value={password}
          onChangeText={setPassword}
          placeholder="Enter your password"
          secureTextEntry
          revealable
          autoCapitalize="none"
          autoComplete="current-password"
        />
        <Button label="Sign In" icon="login" onPress={send} busy={busy} />
      </View>
    </AuthShell>
  );
}
