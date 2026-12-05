/**
 * A 4-digit PIN as four boxes. One hidden input lies over the boxes, so a tap
 * anywhere opens the number pad; each typed digit shows as a dot.
 */
import { useState } from "react";
import { TextInput, View } from "react-native";
import { colors, radius, space } from "@/theme";
import { FieldLabel } from "./ui";

export const PIN_LENGTH = 4;
const BOX = 64;

export function PinField({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) {
  const [focused, setFocused] = useState(false);
  return (
    <View style={{ gap: space.sm }}>
      <FieldLabel label={label} />
      <View style={{ alignSelf: "center" }}>
        <View style={{ flexDirection: "row", gap: space.md }}>
          {Array.from({ length: PIN_LENGTH }, (_, i) => {
            const current = focused && (i === value.length || (i === PIN_LENGTH - 1 && value.length === PIN_LENGTH));
            return (
              <View
                key={i}
                style={{
                  width: BOX,
                  height: BOX,
                  borderRadius: radius.md,
                  borderWidth: current ? 2 : 1.5,
                  borderColor: current ? colors.primary : colors.line,
                  backgroundColor: colors.paper,
                  alignItems: "center",
                  justifyContent: "center",
                }}
              >
                {i < value.length ? <View style={{ width: 14, height: 14, borderRadius: 7, backgroundColor: colors.primaryDeep }} /> : null}
              </View>
            );
          })}
        </View>
        <TextInput
          accessibilityLabel={label}
          value={value}
          onChangeText={(t) => onChange(t.replace(/\D/g, "").slice(0, PIN_LENGTH))}
          keyboardType="number-pad"
          maxLength={PIN_LENGTH}
          secureTextEntry
          autoComplete="off"
          caretHidden
          contextMenuHidden
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          style={{ position: "absolute", top: 0, left: 0, right: 0, bottom: 0, opacity: 0.01, color: "transparent" }}
        />
      </View>
    </View>
  );
}
