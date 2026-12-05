/** After sign-in: a 4 to 6 digit PIN that unlocks the app on this tablet, asked twice. */
import { Redirect } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { AuthShell } from "@/components/AuthShell";
import { PinField } from "@/components/PinField";
import { Banner, Button } from "@/components/ui";
import { useAuth } from "@/lib/auth";
import { space } from "@/theme";

export default function SetPin() {
  const { signedIn, hasPin, officer, createPin } = useAuth();
  const [pin, setPin] = useState("");
  const [again, setAgain] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (!signedIn) return <Redirect href="/sign-in" />;
  if (hasPin) return <Redirect href="/" />;

  const save = async () => {
    setError(null);
    if (!/^\d{4,6}$/.test(pin)) return setError("The PIN must be 4 to 6 digits.");
    if (pin !== again) return setError("The two PINs are different. Type it again.");
    setBusy(true);
    try {
      await createPin(pin);
    } catch (err) {
      setError(err instanceof Error ? err.message : "The PIN could not be saved.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthShell
      title={officer ? `Welcome, ${officer.name}` : "Set your PIN"}
      subtitle="Choose a PIN of 4 to 6 digits. You will use it to open the app on this tablet, also without signal."
    >
      {error ? <Banner tone="red" icon="alert-circle-outline" title={error} /> : null}
      <View style={{ gap: space.lg }}>
        <PinField label="PIN" value={pin} onChange={setPin} />
        <PinField label="Same PIN again" value={again} onChange={setAgain} />
        <Button label="Save PIN" icon="check" onPress={save} busy={busy} />
      </View>
    </AuthShell>
  );
}
