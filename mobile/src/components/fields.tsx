/** One form field from a FieldSpec: text, number, email, phone, long text, choice or date. */
import DateTimePicker, { DateTimePickerAndroid } from "@react-native-community/datetimepicker";
import { useState } from "react";
import { Platform, Pressable, View } from "react-native";
import { optionsFor, type FieldSpec, type Lookups } from "@/lib/forms";
import { colors, radius, space, TOUCH } from "@/theme";
import { Field, FieldLabel, Icon, Select, Text } from "./ui";

const pad = (n: number) => String(n).padStart(2, "0");
/** A local calendar date as the server stores it: YYYY-MM-DD. */
export const ymd = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parseYmd = (v: string) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v);
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date();
};

export function FormField({
  spec,
  value,
  onChange,
  lookups,
  required,
}: {
  spec: FieldSpec;
  value: string;
  onChange: (v: string) => void;
  lookups: Lookups;
  required?: boolean;
}) {
  switch (spec.kind) {
    case "select":
      return (
        <Select
          label={spec.label}
          required={required}
          value={value || null}
          options={optionsFor(spec, lookups)}
          onChange={(v) => onChange(v ?? "")}
          emptyHint="The lists have not been downloaded yet. Connect once to get them."
        />
      );
    case "date":
      return <DateField label={spec.label} required={required} value={value} onChange={onChange} />;
    default:
      return (
        <Field
          label={spec.label}
          required={required}
          value={value}
          onChangeText={onChange}
          multiline={spec.kind === "textarea"}
          keyboardType={spec.kind === "number" ? "decimal-pad" : spec.kind === "email" ? "email-address" : spec.kind === "phone" ? "phone-pad" : "default"}
          autoCapitalize={spec.kind === "email" ? "none" : "sentences"}
        />
      );
  }
}

export function DateField({ label, required, value, onChange }: { label: string; required?: boolean; value: string; onChange: (v: string) => void }) {
  const [iosOpen, setIosOpen] = useState(false);
  const open = () => {
    if (Platform.OS !== "android") return setIosOpen((o) => !o);
    DateTimePickerAndroid.open({
      value: parseYmd(value),
      mode: "date",
      onChange: (e, d) => {
        if (e.type === "set" && d) onChange(ymd(d));
      },
    });
  };
  return (
    <View style={{ gap: 6 }}>
      <FieldLabel label={label} required={required} />
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${value || "not set"}`}
        onPress={open}
        style={{
          minHeight: TOUCH,
          borderRadius: radius.md,
          borderWidth: 1.5,
          borderColor: colors.line,
          backgroundColor: colors.paper,
          paddingHorizontal: space.lg,
          flexDirection: "row",
          alignItems: "center",
          gap: space.sm,
        }}
      >
        <Icon name="calendar" size={20} color={colors.slate} />
        <Text style={{ flex: 1 }} color={value ? colors.ink : colors.placeholder}>
          {value || "Choose a date"}
        </Text>
        {value ? (
          <Pressable accessibilityRole="button" accessibilityLabel={`Clear ${label}`} onPress={() => onChange("")} hitSlop={12}>
            <Icon name="close-circle-outline" size={20} color={colors.slate} />
          </Pressable>
        ) : null}
      </Pressable>
      {iosOpen ? <DateTimePicker value={parseYmd(value)} mode="date" display="inline" onChange={(_, d) => d && onChange(ymd(d))} /> : null}
    </View>
  );
}
