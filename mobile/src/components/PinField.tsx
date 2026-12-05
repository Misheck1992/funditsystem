/** A PIN: 4 to 6 digits, hidden as typed, number pad. */
import { Field } from "./ui";

export function PinField({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) {
  return (
    <Field
      label={label}
      icon="dialpad"
      value={value}
      onChangeText={(t) => onChange(t.replace(/\D/g, "").slice(0, 6))}
      keyboardType="number-pad"
      secureTextEntry
      autoComplete="off"
    />
  );
}
