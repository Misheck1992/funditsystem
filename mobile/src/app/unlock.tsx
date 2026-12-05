/** Open the app with the PIN. Five wrong PINs and a full online sign-in is needed; the work stays. */
import { Redirect } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { AuthShell } from "@/components/AuthShell";
import { PinField } from "@/components/PinField";
import { Banner, Button } from "@/components/ui";
import { useAuth } from "@/lib/auth";
import { triesLeft } from "@/lib/pin";
import { space } from "@/theme";

export default function Unlock() {
  const { locked, officer, unlock } = useAuth();
  const [pin, setPin] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (!locked) return <Redirect href="/" />;

  const send = async () => {
    setError(null);
    if (pin.length < 4) return setError("Enter your PIN.");
    setBusy(true);
    try {
      const r = await unlock(pin);
      if (r === "wrong") {
        const left = await triesLeft();
        setError(`Wrong PIN. ${left} ${left === 1 ? "try" : "tries"} left before you must sign in again.`);
      }
      setPin("");
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthShell title={officer ? officer.name : "Fundit Field"} subtitle="Enter your PIN to open the app.">
      {error ? <Banner tone="red" icon="alert-circle-outline" title={error} /> : null}
      <View style={{ gap: space.lg }}>
        <PinField label="PIN" value={pin} onChange={setPin} />
        <Button label="Unlock" icon="lock-open-variant-outline" onPress={send} busy={busy} />
      </View>
    </AuthShell>
  );
}
