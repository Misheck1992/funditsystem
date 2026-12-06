/** One form field from a FieldSpec: text, number, email, phone, long text, choice or date. */
import DateTimePicker, { DateTimePickerAndroid } from "@react-native-community/datetimepicker";
import { useState } from "react";
import { Platform, Pressable, View } from "react-native";
import { checkPhone, joinPhone, optionsFor, phoneCodesFor, splitPhone, type FieldSpec, type Lookups } from "@/lib/forms";
import { colors, radius, space, TOUCH } from "@/theme";
import { Field, FieldIcon, FieldLabel, Icon, type IconName, Select, Text } from "./ui";

const pad = (n: number) => String(n).padStart(2, "0");
/** A local calendar date as the server stores it: YYYY-MM-DD. */
export const ymd = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parseYmd = (v: string) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v);
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date();
};

/** The glyph beside a field: by what the field holds. */
export function iconFor(spec: FieldSpec): IconName {
  const n = spec.name.toLowerCase();
  if (spec.kind === "email") return "email-outline";
  if (spec.kind === "phone" || spec.kind === "tel") return "phone-outline";
  if (spec.kind === "date") return "calendar-month-outline";
  if (n === "title") return "card-account-details-outline";
  if (n.includes("gender")) return "gender-male-female";
  if (n === "marital") return "account-heart-outline";
  if (n.includes("country") || n === "nationality") return "earth";
  if (n.includes("province") || n.includes("district") || n.includes("city") || n === "village" || n === "street" || n.includes("address") || n === "plot_number" || n === "postal_code" || n === "chiefta" || n === "bank_branch")
    return "map-marker-outline";
  if (n.includes("branch")) return "office-building-marker-outline";
  if (n.includes("bank") || n.includes("account")) return "bank-outline";
  if (n.includes("income") || n.includes("percentage")) return "cash";
  if (n.includes("idtype") || n.includes("idnumber") || n === "registrationnumber" || n === "taxidentificationnumber") return "card-account-details-outline";
  if (n === "website") return "web";
  if (n.includes("employees")) return "account-group-outline";
  if (spec.kind === "select") return "format-list-bulleted";
  if (spec.kind === "textarea") return "text-box-outline";
  if (spec.kind === "number") return "numeric";
  if (n.includes("name") || n === "profession" || n.includes("kin")) return "account-outline";
  return "pencil-outline";
}

/** A value shown, not edited: a submitted lead viewed by its officer. */
export function ReadOnlyValue({ label, value }: { label: string; value: string }) {
  return (
    <View style={{ gap: 4 }}>
      <FieldLabel label={label} />
      <Text variant="body" color={value ? colors.ink : colors.slate}>
        {value || "Not given"}
      </Text>
    </View>
  );
}

export function FormField({
  spec,
  value,
  onChange,
  lookups,
  required,
  readOnly,
}: {
  spec: FieldSpec;
  value: string;
  onChange: (v: string) => void;
  lookups: Lookups;
  required?: boolean;
  readOnly?: boolean;
}) {
  if (readOnly) {
    const shown = spec.kind === "select" ? (optionsFor(spec, lookups).find((o) => o.slug === value)?.name ?? value) : value;
    return <ReadOnlyValue label={spec.label} value={shown} />;
  }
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
          icon={iconFor(spec)}
        />
      );
    case "date":
      return <DateField label={spec.label} required={required} value={value} onChange={onChange} />;
    case "phone":
      return <PhoneField spec={spec} value={value} onChange={onChange} lookups={lookups} required={required} />;
    default:
      return (
        <Field
          label={spec.label}
          required={required}
          value={value}
          onChangeText={onChange}
          multiline={spec.kind === "textarea"}
          keyboardType={spec.kind === "number" ? "decimal-pad" : spec.kind === "email" ? "email-address" : spec.kind === "tel" ? "phone-pad" : "default"}
          autoCapitalize={spec.kind === "email" ? "none" : "sentences"}
          placeholder={`Enter ${spec.label.replace(/\s*\(.*\)$/, "").toLowerCase()}`}
          icon={spec.kind === "textarea" ? undefined : iconFor(spec)}
        />
      );
  }
}

/** As the admin's customer form: a country code picker and the number after it, stored joined (+260971234567). */
function PhoneField({ spec, value, onChange, lookups, required }: { spec: FieldSpec; value: string; onChange: (v: string) => void; lookups: Lookups; required?: boolean }) {
  const codes = phoneCodesFor(spec.name, lookups);
  const pattern = Object.values(lookups.phone_fields ?? {}).find((g) => g[spec.name])?.[spec.name] ?? "[0-9]{4,}";
  const { code, number } = splitPhone(value, codes);
  return (
    <View style={{ gap: 6 }}>
      <Select
        label={`${spec.label}: country code`}
        required={required}
        value={code}
        options={codes.map((c) => ({ slug: c, name: c }))}
        onChange={(c) => onChange(joinPhone(c ?? codes[0], number))}
        icon="earth"
      />
      <Field
        label={spec.label}
        required={required}
        value={number}
        onChangeText={(n) => onChange(joinPhone(code, n))}
        keyboardType="phone-pad"
        placeholder={pattern.startsWith("[789]") ? "971234567" : "Number after the code"}
        error={checkPhone(value, pattern, codes)}
        icon="phone-outline"
      />
    </View>
  );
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
          minHeight: TOUCH + 4,
          borderRadius: radius.md,
          borderWidth: 1.5,
          borderColor: colors.line,
          backgroundColor: colors.paper,
          paddingRight: space.lg,
          overflow: "hidden",
          flexDirection: "row",
          alignItems: "center",
          gap: space.sm,
        }}
      >
        <FieldIcon name="calendar-month-outline" />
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
