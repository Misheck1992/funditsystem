/**
 * The app's building blocks. Everything a finger touches is at least TOUCH
 * high; text is never below 14 pt.
 */
import { MaterialCommunityIcons } from "@expo/vector-icons";
import { useState, type ComponentProps, type ReactNode } from "react";
import {
  ActivityIndicator,
  FlatList,
  Modal,
  Pressable,
  Text as RNText,
  TextInput,
  View,
  type StyleProp,
  type TextProps,
  type TextStyle,
  type ViewStyle,
} from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { colors, fonts, radius, space, TOUCH, type } from "@/theme";

export type IconName = ComponentProps<typeof MaterialCommunityIcons>["name"];

export function Icon({ name, size = 24, color = colors.ink }: { name: IconName; size?: number; color?: string }) {
  return <MaterialCommunityIcons name={name} size={size} color={color} />;
}

type Variant = keyof typeof type;

export function Text({
  variant = "body",
  color = colors.ink,
  style,
  ...rest
}: TextProps & { variant?: Variant; color?: string }) {
  return <RNText {...rest} style={[type[variant], { color }, style]} />;
}

// ---- Buttons ----------------------------------------------------------------

type ButtonTone = "primary" | "secondary" | "quiet" | "danger";

export function Button({
  label,
  onPress,
  tone = "primary",
  icon,
  busy,
  disabled,
  style,
}: {
  label: string;
  onPress: () => void;
  tone?: ButtonTone;
  icon?: IconName;
  busy?: boolean;
  disabled?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  const palette = {
    primary: { bg: colors.primary, fg: colors.paper, border: colors.primary },
    secondary: { bg: colors.paper, fg: colors.primary, border: colors.primary },
    quiet: { bg: "transparent", fg: colors.primary, border: "transparent" },
    danger: { bg: colors.redStrong, fg: colors.paper, border: colors.redStrong },
  }[tone];
  const off = disabled || busy;
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: !!off, busy: !!busy }}
      onPress={onPress}
      disabled={off}
      style={({ pressed }) => [
        {
          minHeight: TOUCH,
          paddingHorizontal: space.lg,
          borderRadius: radius.md,
          backgroundColor: palette.bg,
          borderWidth: tone === "quiet" ? 0 : 2,
          borderColor: palette.border,
          flexDirection: "row",
          alignItems: "center",
          justifyContent: "center",
          gap: space.sm,
          opacity: off ? 0.5 : pressed ? 0.85 : 1,
        },
        style,
      ]}
    >
      {busy ? (
        <ActivityIndicator color={palette.fg} />
      ) : icon ? (
        <Icon name={icon} size={22} color={palette.fg} />
      ) : null}
      <Text variant="bodyBold" color={palette.fg}>
        {label}
      </Text>
    </Pressable>
  );
}

// ---- Status -----------------------------------------------------------------

/** How a lead is shown on the tablet: its server status, or held on the tablet. */
export type Shown = "draft" | "waiting" | "submitted" | "sent_back" | "approved" | "rejected" | "conflict";

const CHIP: Record<Shown, { bg: string; fg: string; icon: IconName }> = {
  waiting: { bg: colors.amberWash, fg: colors.amberInk, icon: "cloud-upload-outline" },
  draft: { bg: colors.slateWash, fg: colors.slate, icon: "pencil-outline" },
  submitted: { bg: "#FFF8E6", fg: colors.amberInk, icon: "clock-outline" },
  sent_back: { bg: colors.redWash, fg: colors.red, icon: "undo-variant" },
  approved: { bg: colors.successWash, fg: colors.success, icon: "check-decagram" },
  rejected: { bg: colors.slateWash, fg: colors.slate, icon: "close-circle-outline" },
  conflict: { bg: colors.redWash, fg: colors.red, icon: "call-split" },
};

export function StatusChip({ status, label }: { status: Shown; label: string }) {
  const c = CHIP[status];
  return (
    <View
      style={{
        flexDirection: "row",
        alignItems: "center",
        gap: 6,
        alignSelf: "flex-start",
        backgroundColor: c.bg,
        borderRadius: radius.pill,
        paddingVertical: 4,
        paddingHorizontal: 10,
      }}
    >
      <Icon name={c.icon} size={16} color={c.fg} />
      <Text variant="label" color={c.fg}>
        {label}
      </Text>
    </View>
  );
}

// ---- Forms ------------------------------------------------------------------

/** A white card of related fields: an optional icon tile, the title and a hint, then the fields. */
export function Section({ title, hint, icon, children }: { title: string; hint?: string; icon?: IconName; children: ReactNode }) {
  return (
    <View
      style={{
        gap: space.lg,
        padding: space.xl,
        backgroundColor: colors.paper,
        borderRadius: radius.xl,
        shadowColor: colors.primaryDeep,
        shadowOpacity: 0.08,
        shadowRadius: 14,
        shadowOffset: { width: 0, height: 4 },
        elevation: 3,
      }}
    >
      <View style={{ flexDirection: "row", alignItems: "center", gap: space.lg }}>
        {icon ? (
          <View style={{ width: 64, height: 64, borderRadius: radius.lg, backgroundColor: colors.actionWash, alignItems: "center", justifyContent: "center" }}>
            <Icon name={icon} size={34} color={colors.primary} />
          </View>
        ) : null}
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="heading" color={colors.primaryDeep}>
            {title}
          </Text>
          {hint ? <Text color={colors.slate}>{hint}</Text> : null}
        </View>
      </View>
      {children}
    </View>
  );
}

export function FieldLabel({ label, required }: { label: string; required?: boolean }) {
  return (
    <Text variant="label" color={colors.ink}>
      {label}
      {required ? <Text variant="label" color={colors.red}> *</Text> : null}
    </Text>
  );
}

/** The tinted tile with a glyph on the left of a field. */
export function FieldIcon({ name }: { name: IconName }) {
  return (
    <View
      style={{
        width: TOUCH,
        alignSelf: "stretch",
        alignItems: "center",
        justifyContent: "center",
        backgroundColor: colors.actionWash,
        borderRightWidth: 1,
        borderRightColor: colors.line,
      }}
    >
      <Icon name={name} size={22} color={colors.primaryDeep} />
    </View>
  );
}

export function Field({
  label,
  required,
  value,
  onChangeText,
  multiline,
  placeholder,
  keyboardType,
  autoCapitalize,
  secureTextEntry,
  autoComplete,
  error,
  inputStyle,
  icon,
  revealable,
}: {
  label: string;
  required?: boolean;
  value: string;
  onChangeText: (v: string) => void;
  multiline?: boolean;
  placeholder?: string;
  keyboardType?: ComponentProps<typeof TextInput>["keyboardType"];
  autoCapitalize?: ComponentProps<typeof TextInput>["autoCapitalize"];
  secureTextEntry?: boolean;
  autoComplete?: ComponentProps<typeof TextInput>["autoComplete"];
  error?: string | null;
  inputStyle?: StyleProp<TextStyle>;
  /** A glyph inside the field, on the left. */
  icon?: IconName;
  /** For a password: an eye that shows what was typed. */
  revealable?: boolean;
}) {
  const [focused, setFocused] = useState(false);
  const [revealed, setRevealed] = useState(false);
  return (
    <View style={{ gap: 6 }}>
      <FieldLabel label={label} required={required} />
      <View
        style={{
          flexDirection: "row",
          alignItems: multiline ? "flex-start" : "center",
          minHeight: multiline ? 132 : TOUCH + 4,
          paddingHorizontal: space.md,
          paddingLeft: icon ? 0 : space.md,
          gap: space.sm,
          overflow: "hidden",
          backgroundColor: colors.paper,
          borderRadius: radius.md,
          borderWidth: 1.5,
          borderColor: error ? colors.red : focused ? colors.primary : colors.line,
        }}
      >
        {icon ? <FieldIcon name={icon} /> : null}
        <TextInput
          accessibilityLabel={label}
          value={value}
          onChangeText={onChangeText}
          multiline={multiline}
          placeholder={placeholder}
          placeholderTextColor={colors.placeholder}
          keyboardType={keyboardType}
          autoCapitalize={autoCapitalize}
          secureTextEntry={secureTextEntry && !revealed}
          autoComplete={autoComplete}
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          textAlignVertical={multiline ? "top" : "center"}
          style={[
            type.body,
            { flex: 1, color: colors.ink, minHeight: multiline ? 132 : TOUCH, paddingVertical: multiline ? space.md : 0 },
            inputStyle,
          ]}
        />
        {revealable ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={revealed ? "Hide password" : "Show password"}
            onPress={() => setRevealed((r) => !r)}
            style={{ width: 44, height: 44, alignItems: "center", justifyContent: "center" }}
          >
            <Icon name={revealed ? "eye-outline" : "eye-off-outline"} size={22} color={colors.ink} />
          </Pressable>
        ) : null}
      </View>
      {error ? (
        <Text variant="caption" color={colors.red}>
          {error}
        </Text>
      ) : null}
    </View>
  );
}

/** A field that opens a full list to pick from: easier with one thumb than a dropdown. */
export function Select({
  label,
  required,
  value,
  options,
  onChange,
  placeholder = "Choose",
  emptyHint,
  icon,
}: {
  label: string;
  required?: boolean;
  value: string | null;
  options: { slug: string; name: string }[];
  onChange: (slug: string | null) => void;
  placeholder?: string;
  emptyHint?: string;
  /** A glyph in a tile on the left, as on text fields. */
  icon?: IconName;
}) {
  const [open, setOpen] = useState(false);
  const insets = useSafeAreaInsets();
  const current = options.find((o) => o.slug === value);
  return (
    <View style={{ gap: 6 }}>
      <FieldLabel label={label} required={required} />
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${current?.name ?? placeholder}`}
        onPress={() => setOpen(true)}
        style={{
          minHeight: TOUCH + 4,
          paddingHorizontal: space.md,
          paddingLeft: icon ? 0 : space.md,
          gap: space.sm,
          overflow: "hidden",
          backgroundColor: colors.paper,
          borderRadius: radius.md,
          borderWidth: 1.5,
          borderColor: colors.line,
          flexDirection: "row",
          alignItems: "center",
          justifyContent: "space-between",
        }}
      >
        {icon ? <FieldIcon name={icon} /> : null}
        <Text color={current ? colors.ink : colors.placeholder} numberOfLines={1} style={{ flex: 1 }}>
          {current?.name ?? (value || placeholder)}
        </Text>
        <Icon name="chevron-down" color={colors.slate} />
      </Pressable>

      <Modal visible={open} animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={{ flex: 1, backgroundColor: colors.paper, paddingTop: insets.top }}>
          <View
            style={{
              flexDirection: "row",
              alignItems: "center",
              paddingHorizontal: space.sm,
              borderBottomWidth: 1,
              borderBottomColor: colors.line,
            }}
          >
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Close"
              onPress={() => setOpen(false)}
              style={{ width: TOUCH, height: TOUCH, alignItems: "center", justifyContent: "center" }}
            >
              <Icon name="close" />
            </Pressable>
            <Text variant="title">{label}</Text>
          </View>
          {options.length === 0 ? (
            <View style={{ padding: space.xl }}>
              <Text color={colors.slate}>
                {emptyHint ?? "This list has not been downloaded yet. Connect, then open Settings and download the lists."}
              </Text>
            </View>
          ) : (
            <FlatList
              data={required ? options : [{ slug: "", name: "Not set" }, ...options]}
              keyExtractor={(o) => o.slug || "-"}
              contentContainerStyle={{ paddingBottom: insets.bottom + space.xl }}
              renderItem={({ item }) => {
                const selected = (item.slug || null) === value;
                return (
                  <Pressable
                    accessibilityRole="radio"
                    accessibilityState={{ selected }}
                    onPress={() => {
                      onChange(item.slug || null);
                      setOpen(false);
                    }}
                    style={({ pressed }) => ({
                      minHeight: TOUCH + 4,
                      paddingHorizontal: space.lg,
                      flexDirection: "row",
                      alignItems: "center",
                      justifyContent: "space-between",
                      borderBottomWidth: 1,
                      borderBottomColor: colors.mist,
                      backgroundColor: selected ? colors.actionWash : pressed ? colors.mist : colors.paper,
                    })}
                  >
                    <Text variant={selected ? "bodyBold" : "body"} color={item.slug ? colors.ink : colors.slate}>
                      {item.name}
                    </Text>
                    {selected ? <Icon name="check" color={colors.action} /> : null}
                  </Pressable>
                );
              }}
            />
          )}
        </View>
      </Modal>
    </View>
  );
}

/** A row of choices shown all at once, for short lists such as severity. */
export function Segmented({
  label,
  required,
  value,
  options,
  onChange,
}: {
  label: string;
  required?: boolean;
  value: string | null;
  options: { slug: string; name: string; color?: string | null }[];
  onChange: (slug: string) => void;
}) {
  return (
    <View style={{ gap: 6 }}>
      <FieldLabel label={label} required={required} />
      <View
        accessibilityRole="radiogroup"
        style={{
          flexDirection: "row",
          flexWrap: "wrap",
          gap: 4,
          padding: 4,
          borderRadius: radius.md,
          borderWidth: 1.5,
          borderColor: colors.line,
          backgroundColor: colors.paper,
        }}
      >
        {options.map((o) => {
          const selected = o.slug === value;
          return (
            <Pressable
              key={o.slug}
              accessibilityRole="radio"
              accessibilityState={{ selected }}
              onPress={() => onChange(o.slug)}
              style={{
                flexGrow: 1,
                flexBasis: "22%",
                minHeight: TOUCH - 4,
                paddingHorizontal: space.sm,
                borderRadius: radius.sm + 2,
                alignItems: "center",
                justifyContent: "center",
                flexDirection: "row",
                gap: 6,
                backgroundColor: selected ? (o.color ? tint(o.color) : colors.actionWash) : "transparent",
              }}
            >
              {o.color ? <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: o.color }} /> : null}
              <Text variant="label" color={selected ? colors.ink : colors.slate} numberOfLines={1}>
                {o.name}
              </Text>
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

/** A light wash of a colour from the server, for a selected chip. */
export function tint(hex: string, alpha = 0.18): string {
  const m = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
  if (!m) return colors.actionWash;
  const n = parseInt(m[1], 16);
  return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${alpha})`;
}

/** An on/off switch with its label, the whole row tappable. */
export function Toggle({ label, value, onChange }: { label: string; value: boolean; onChange: (v: boolean) => void }) {
  return (
    <Pressable
      accessibilityRole="switch"
      accessibilityState={{ checked: value }}
      onPress={() => onChange(!value)}
      style={{ minHeight: TOUCH, flexDirection: "row", alignItems: "center", gap: space.md }}
    >
      <View
        style={{
          width: 56,
          height: 32,
          borderRadius: 16,
          padding: 3,
          backgroundColor: value ? colors.primary : colors.line,
          alignItems: value ? "flex-end" : "flex-start",
        }}
      >
        <View style={{ width: 26, height: 26, borderRadius: 13, backgroundColor: colors.paper }} />
      </View>
      <Text style={{ flex: 1 }}>{label}</Text>
    </Pressable>
  );
}

/** A radio button with a title and a line of explanation. */
export function Radio({
  label,
  hint,
  selected,
  onPress,
}: {
  label: string;
  hint?: string;
  selected: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="radio"
      accessibilityState={{ selected }}
      onPress={onPress}
      style={{ flex: 1, minHeight: TOUCH, flexDirection: "row", gap: space.md, alignItems: "flex-start", paddingVertical: space.sm }}
    >
      <Icon name={selected ? "radiobox-marked" : "radiobox-blank"} size={26} color={selected ? colors.primary : colors.placeholder} />
      <View style={{ flex: 1 }}>
        <Text>{label}</Text>
        {hint ? (
          <Text variant="caption" color={colors.slate}>
            {hint}
          </Text>
        ) : null}
      </View>
    </Pressable>
  );
}

/** A rounded square holding a glyph, the mockups' leading icon. */
export function IconTile({ name, size = 48, color = colors.primary, bg = colors.tile }: { name: IconName; size?: number; color?: string; bg?: string }) {
  return (
    <View style={{ width: size, height: size, borderRadius: size * 0.28, backgroundColor: bg, alignItems: "center", justifyContent: "center" }}>
      <Icon name={name} size={Math.round(size * 0.5)} color={color} />
    </View>
  );
}

/** A figure with large minus and plus buttons, and typing for big numbers. */
export function Counter({
  label,
  value,
  onChange,
}: {
  label: string;
  value: number | null | undefined;
  onChange: (v: number | null) => void;
}) {
  const n = value ?? null;
  const step = (d: number) => onChange(Math.max(0, (n ?? 0) + d));
  const btn = (icon: IconName, d: number, name: string) => (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${name} ${label}`}
      onPress={() => step(d)}
      disabled={d < 0 && !n}
      hitSlop={6}
      style={({ pressed }) => ({
        width: 44,
        height: 44,
        borderRadius: 22,
        alignItems: "center",
        justifyContent: "center",
        backgroundColor: d > 0 ? colors.primary : colors.paper,
        borderWidth: d > 0 ? 0 : 2,
        borderColor: colors.ink,
        opacity: d < 0 && !n ? 0.35 : pressed ? 0.8 : 1,
      })}
    >
      <Icon name={icon} size={22} color={d > 0 ? colors.paper : colors.ink} />
    </Pressable>
  );
  return (
    <View
      style={{
        flexDirection: "row",
        alignItems: "center",
        gap: space.sm,
        minHeight: TOUCH + 20,
        borderBottomWidth: 1,
        borderBottomColor: colors.line,
      }}
    >
      <Text style={{ flex: 1 }}>{label}</Text>
      {btn("minus", -1, "Fewer")}
      <TextInput
        accessibilityLabel={label}
        value={n === null ? "" : String(n)}
        placeholder="–"
        placeholderTextColor={colors.placeholder}
        keyboardType="number-pad"
        onChangeText={(t) => {
          const digits = t.replace(/\D/g, "");
          onChange(digits === "" ? null : Number(digits));
        }}
        style={{
          width: 72,
          height: TOUCH,
          textAlign: "center",
          fontFamily: fonts.display,
          fontSize: 22,
          color: colors.ink,
        }}
      />
      {btn("plus", 1, "More")}
    </View>
  );
}

export function Banner({
  tone,
  icon,
  title,
  body,
  children,
}: {
  tone: "red" | "amber" | "green";
  icon: IconName;
  title: string;
  body?: string | null;
  children?: ReactNode;
}) {
  const c = {
    red: { bg: colors.redWash, fg: colors.red, edge: colors.redStrong },
    amber: { bg: colors.amberWash, fg: colors.amberInk, edge: colors.amber },
    green: { bg: colors.successWash, fg: colors.success, edge: colors.success },
  }[tone];
  return (
    <View
      style={{
        backgroundColor: c.bg,
        borderWidth: 1.5,
        borderColor: c.edge,
        borderRadius: 16,
        padding: space.lg,
        gap: space.sm,
      }}
    >
      <View style={{ flexDirection: "row", gap: space.sm, alignItems: "center" }}>
        <Icon name={icon} size={22} color={c.fg} />
        <Text variant="bodyBold" color={c.fg} style={{ flex: 1 }}>
          {title}
        </Text>
      </View>
      {body ? <Text color={colors.ink}>{body}</Text> : null}
      {children}
    </View>
  );
}

// ---- Dates ------------------------------------------------------------------

const pad = (n: number) => String(n).padStart(2, "0");
const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

/** "Today, 08:45", "Yesterday, 17:10", "12 Oct 2026, 09:00". */
export function when(iso: string | null | undefined): string {
  if (!iso) return "";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  const time = `${pad(d.getHours())}:${pad(d.getMinutes())}`;
  const today = new Date();
  const days = Math.round(
    (new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime() -
      new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()) /
      86_400_000
  );
  if (days === 0) return `Today, ${time}`;
  if (days === 1) return `Yesterday, ${time}`;
  return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}, ${time}`;
}

/** "5 minutes ago", for the last sync. */
export function ago(iso: string | null | undefined): string {
  if (!iso) return "never";
  const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 60) return "just now";
  if (s < 3600) return `${Math.floor(s / 60)} min ago`;
  if (s < 86_400) return `${Math.floor(s / 3600)} h ago`;
  return when(iso);
}
