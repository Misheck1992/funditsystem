/**
 * The lead form, one step per screen, in the admin's order. Moving to another
 * step saves this one on the tablet and queues it, so a draft survives the
 * app closing. The visit's GPS point sits at the top and can be retaken.
 */
import * as Location from "expo-location";
import { router } from "expo-router";
import { useEffect, useEffectEvent, useState } from "react";
import { ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useStore } from "@/lib/events";
import { DOC_GROUPS, expiryApplies, fixWhere, listsMissing, missingItems, stepsFor, type StepSpec } from "@/lib/forms";
import { useListsRefresh } from "@/lib/useListsRefresh";
import { isOffTakerRegistration } from "@/lib/applications";
import { journeyFor } from "@/lib/journey";
import { openJourneyStep } from "@/lib/journeyNav";
import { applicationsOf, documentsOf, getLookups, loanNamingOffTaker, saveLeadDraft, type LeadData, type LocalLead } from "@/lib/store";
import { colors, radius, space } from "@/theme";
import { DocumentCapture } from "./DocumentCapture";
import { FormField } from "./fields";
import { LocationPrompt } from "./LocationPrompt";
import { BottomBar, Card, Page, KeyboardScreen } from "./Screen";
import { toast } from "./Toast";
import { Banner, Button, Icon, type IconName, Section, Text } from "./ui";
import { WaveHeader } from "./Waves";

/** The glyph on each step's card. */
const STEP_ICON: Record<string, IconName> = {
  personal: "account",
  contacts: "map-marker-radius",
  employment: "briefcase-outline",
  kin: "account-heart-outline",
  bank: "bank-outline",
  kyc: "card-account-details-outline",
  entity: "domain",
  address: "map-marker-radius",
  shareholders: "account-group",
  documents: "file-document-multiple-outline",
};

type Row = Record<string, string>;

const asRows = (rows: Record<string, any>[]): Row[] =>
  rows.map((r) => Object.fromEntries(Object.entries(r).map(([k, v]) => [k, v === null || v === undefined ? "" : String(v)])));

const sameJson = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b);

export function LeadForm({ lead, startStep = 0, askLocation = false }: { lead: LocalLead; startStep?: number; askLocation?: boolean }) {
  const insets = useSafeAreaInsets();
  const steps = stepsFor(lead.data.customer_type);
  const [index, setIndex] = useState(Math.min(Math.max(startStep, 0), steps.length - 1));
  const step: StepSpec = steps[index];
  const savedLookups = useStore(getLookups);
  const lookups = savedLookups ?? {};
  useListsRefresh(savedLookups !== undefined, listsMissing(steps, lookups));
  const docs = useStore(() => documentsOf(lead.client_ref), [lead.client_ref]) ?? [];
  const apps = useStore(() => applicationsOf(lead.client_ref), [lead.client_ref]) ?? [];
  const [details, setDetails] = useState<Record<string, string>>(() => ({ ...asRows([lead.data.details])[0] }));
  // An off-taker's registration takes no loan: its last step leads to review.
  const offTaker = isOffTakerRegistration({ customer_type: lead.data.customer_type, details });
  const forLoan = useStore(() => loanNamingOffTaker(lead.client_ref), [lead.client_ref]);
  const journey = journeyFor(lead.data.customer_type, lead.data.applicant_kind, offTaker);
  const required = lookups.required?.[lead.data.customer_type] ?? {};
  const maxKb = lookups.upload_max_kb ?? 5120;

  const [branch, setBranch] = useState(lead.data.branch_id ? String(lead.data.branch_id) : "");
  const [bank, setBank] = useState<Row[]>(() => asRows(lead.data.bank_details));
  const [holders, setHolders] = useState<Row[]>(() => asRows(lead.data.shareholders));
  const [saving, setSaving] = useState(false);

  const editable = lead.status === "draft" || lead.status === "sent_back";

  /** Saves what changed on this step; queued only when something did. */
  async function saveStep() {
    const data = lead.data;
    const fieldNames = step.fields.filter((f) => f.name !== "branch_id").map((f) => f.name);
    const patch: Record<string, string> = {};
    for (const n of fieldNames) if ((details[n] ?? "") !== String(data.details[n] ?? "")) patch[n] = details[n] ?? "";
    if (Object.keys(patch).length) await saveLeadDraft(lead.client_ref, { details: { ...data.details, ...patch } }, "details");
    if (step.fields.some((f) => f.name === "branch_id") && branch !== (data.branch_id ? String(data.branch_id) : "")) {
      await saveLeadDraft(lead.client_ref, { branch_id: branch ? Number(branch) : null }, "branch");
    }
    if (step.rows?.kind === "bank") {
      const rows = bank.filter((r) => Object.values(r).some((v) => v.trim() !== ""));
      if (!sameJson(rows, asRows(data.bank_details))) await saveLeadDraft(lead.client_ref, { bank_details: rows }, "bank");
    }
    if (step.rows?.kind === "shareholders") {
      const rows = holders.filter((r) => Object.entries(r).some(([k, v]) => k !== "id" && v.trim() !== ""));
      if (!sameJson(rows, asRows(data.shareholders))) await saveLeadDraft(lead.client_ref, { shareholders: rows }, "shareholders");
    }
  }

  async function go(to: number | "done" | "application" | "review") {
    if (editable) {
      setSaving(true);
      try {
        await saveStep();
      } catch (err) {
        toast(err instanceof Error ? err.message : "Could not save.", "failure");
        return;
      } finally {
        setSaving(false);
      }
    }
    if (to === "done") router.replace({ pathname: "/lead/[ref]", params: { ref: lead.client_ref } });
    else if (to === "review") router.replace({ pathname: "/lead/[ref]/review", params: { ref: lead.client_ref } });
    else if (to === "application") {
      const app = apps.find((a) => a.status !== "deleted");
      openJourneyStep(lead.client_ref, journey.find((s) => s.kind === "application")!, app?.client_ref ?? null);
    } else setIndex(to);
  }

  const missing = missingItems(
    lead.data.customer_type,
    { details, branch_id: branch ? Number(branch) : null },
    docs,
    holders.filter((r) => Object.entries(r).some(([k, v]) => k !== "id" && v.trim() !== "")),
    lookups.required ?? {},
    lookups.shareholder_required ?? {}
  );
  // What is still missing on this step, by name (fields, its documents, shareholders).
  const missingHere = Object.entries(missing)
    .filter(([key]) => {
      const place = fixWhere(lead.data.customer_type, key);
      return place?.kind === "step" && place.index === index;
    })
    .map(([, label]) => label);

  const rowsState = step.rows?.kind === "bank" ? ([bank, setBank] as const) : ([holders, setHolders] as const);

  return (
    <KeyboardScreen style={{ backgroundColor: colors.skyWash }}>
      <View style={{ backgroundColor: colors.primary, borderBottomLeftRadius: radius.xl, borderBottomRightRadius: radius.xl, overflow: "hidden" }}>
        <WaveHeader
          title={lead.data.reference ?? "New registration"}
          subtitle={`Step ${index + 1} of ${journey.length}: ${step.title}`}
          back
          onBack={() => go("done")}
        />
      </View>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 120 + insets.bottom }}>
        <Page style={{ gap: space.md, padding: space.lg }}>
          {!editable ? (
            <Banner tone="amber" icon="lock-outline" title="This lead can no longer be edited" body="It has been submitted. A reviewer can send it back if something must change." />
          ) : null}
          {lead.parked_error ? (
            <Banner tone="red" icon="alert-circle-outline" title="The server refused the last change" body={lead.parked_error}>
              <View style={{ paddingTop: space.sm }}>
                <Button label="Show what to fix" icon="format-list-checks" tone="secondary" onPress={() => router.push({ pathname: "/lead/[ref]/review", params: { ref: lead.client_ref } })} />
              </View>
            </Banner>
          ) : null}
          {offTaker ? (
            <Banner
              tone="green"
              icon="handshake-outline"
              title="Registering an off-taker"
              body={`Shareholders and directors are optional, and no loan is needed. ${forLoan ? "Submit it with the loan that names it: the reviewer approves the off-taker first." : ""}`}
            >
              {forLoan ? (
                <View style={{ paddingTop: space.sm }}>
                  <Button
                    label="Back to the loan application"
                    icon="arrow-left"
                    tone="secondary"
                    onPress={() => router.push({ pathname: "/lead/[ref]/application", params: { ref: forLoan.lead_ref, app: forLoan.client_ref } })}
                  />
                </View>
              ) : null}
            </Banner>
          ) : null}
          {index === 0 ? <VisitLocation lead={lead} ask={askLocation && editable} editable={editable} /> : null}

          {step.fields.length ? (
            <Section
              title={step.title}
              icon={STEP_ICON[step.key]}
              hint={missingHere.length ? `Still needed here: ${missingHere.join(", ")}.` : "All required fields are filled in."}
            >
              <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: space.lg, rowGap: space.lg }}>
                {step.fields
                  .filter((f) => f.name !== "ExpiryDate" || expiryApplies(details))
                  .map((f) => (
                  <View key={f.name} style={{ flexGrow: 1, flexBasis: f.kind === "textarea" ? "100%" : 280 }}>
                    <FormField
                      spec={f}
                      lookups={lookups}
                      required={f.name in required || f.name === "ExpiryDate"}
                      readOnly={!editable}
                      value={f.name === "branch_id" ? branch : (details[f.name] ?? "")}
                      onChange={(v) => (f.name === "branch_id" ? setBranch(v) : setDetails((d) => ({ ...d, [f.name]: v })))}
                    />
                  </View>
                ))}
              </View>
            </Section>
          ) : null}

          {step.rows ? (
            <Section
              title={step.rows.kind === "bank" ? "Bank accounts" : "Shareholders"}
              icon={STEP_ICON[step.key]}
              hint={step.rows.kind === "shareholders" ? "At least one shareholder. As on the admin form, each needs every starred detail. Clear every field of a row to remove it." : undefined}
            >
              {rowsState[0].map((row, i) => (
                <Card key={i} style={{ gap: space.md }}>
                  <View style={{ flexDirection: "row", alignItems: "center" }}>
                    <Text variant="title" style={{ flex: 1 }}>
                      {step.rows!.kind === "bank" ? `Account ${i + 1}` : `Shareholder ${i + 1}`}
                    </Text>
                    {editable ? (
                      <Button label="Remove" tone="quiet" icon="delete-outline" onPress={() => rowsState[1]((rows) => rows.filter((_, j) => j !== i))} />
                    ) : null}
                  </View>
                  {step.rows!.fields.map((f) => (
                    <FormField
                      key={f.name}
                      spec={f}
                      lookups={lookups}
                      required={step.rows!.kind === "shareholders" && f.name in (lookups.shareholder_required ?? { gender: "Gender" })}
                      readOnly={!editable}
                      value={row[f.name] ?? ""}
                      onChange={(v) => rowsState[1]((rows) => rows.map((r, j) => (j === i ? { ...r, [f.name]: v } : r)))}
                    />
                  ))}
                  {step.docs === "shareholders" ? (
                    row.id ? (
                      <DocumentCapture leadRef={lead.client_ref} docType="id_file" docs={docs} maxKb={maxKb} shareholderId={Number(row.id)} disabled={!editable} />
                    ) : (
                      <Text variant="caption" color={colors.slate}>
                        Save this shareholder (go to the next step) to attach their ID file.
                      </Text>
                    )
                  ) : null}
                </Card>
              ))}
              {editable ? (
                <Button
                  label={step.rows.kind === "bank" ? "Add bank account" : "Add shareholder"}
                  tone="secondary"
                  icon="plus"
                  onPress={() => rowsState[1]((rows) => [...rows, {}])}
                />
              ) : null}
            </Section>
          ) : null}

          {step.docs && step.docs !== "shareholders" ? (
            <Section title="Documents" icon="file-document-multiple-outline" hint="Photos are compressed on the tablet and sent when there is signal.">
              {DOC_GROUPS[step.docs].map((t) => (
                <DocumentCapture key={t} leadRef={lead.client_ref} docType={t} docs={docs} maxKb={maxKb} required={`doc:${t}` in required} disabled={!editable} />
              ))}
            </Section>
          ) : null}
        </Page>
      </ScrollView>
      <BottomBar>
        <View style={{ flexDirection: "row", gap: space.md }}>
          {index > 0 ? <Button label="Back" tone="secondary" icon="arrow-left" onPress={() => go(index - 1)} disabled={saving} style={{ flex: 1 }} /> : null}
          {index < steps.length - 1 ? (
            <Button label="Next" icon="arrow-right" onPress={() => go(index + 1)} busy={saving} style={{ flex: 1 }} />
          ) : (
            // The loan application is the next step of the same journey, not a separate screen to remember.
            offTaker ? (
              <Button label="Next: Review" icon="arrow-right" onPress={() => go("review")} busy={saving} style={{ flex: 1 }} />
            ) : editable || apps.some((a) => a.status !== "deleted") ? (
              <Button label="Next: Loan application" icon="arrow-right" onPress={() => go("application")} busy={saving} style={{ flex: 1 }} />
            ) : (
              <Button label="Close" icon="check" onPress={() => go("done")} style={{ flex: 1 }} />
            )
          )}
        </View>
      </BottomBar>
    </KeyboardScreen>
  );
}

const round = (n: number) => Math.round(n * 1e6) / 1e6;

/** Where the visit took place: asked once on a new lead (after explaining why), retaken on demand. */
function VisitLocation({ lead, ask, editable }: { lead: LocalLead; ask: boolean; editable: boolean }) {
  const [asking, setAsking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<string | null>(null);
  const { latitude, longitude } = lead.data as LeadData;

  async function read() {
    setBusy(true);
    setNote(null);
    try {
      const perm = await Location.requestForegroundPermissionsAsync();
      if (!perm.granted) return setNote("Location is off for Fundit Field. Allow it in Android settings to record the visit.");
      // Without mobile data the first fix can take a while: fall back to the last known one.
      const fix = await Promise.race([
        Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High }),
        new Promise<null>((r) => setTimeout(() => r(null), 60_000)),
      ]);
      const pos = fix ?? (await Location.getLastKnownPositionAsync());
      if (!pos) return setNote("No GPS fix yet. Move into the open and try again.");
      await saveLeadDraft(lead.client_ref, { latitude: round(pos.coords.latitude), longitude: round(pos.coords.longitude) }, "location");
      if (!fix) setNote("Last known position used: retake it in the open for a better one.");
    } catch {
      setNote("Could not read the position. Try again.");
    } finally {
      setBusy(false);
    }
  }

  async function locate() {
    const current = await Location.getForegroundPermissionsAsync();
    // Explain first, while Android has not asked yet: it asks only once.
    if (!current.granted && current.status === Location.PermissionStatus.UNDETERMINED) return setAsking(true);
    await read();
  }

  // A new lead asks for the visit's location as soon as the form opens.
  const [askOnOpen] = useState(ask && latitude === null);
  const readOnOpen = useEffectEvent(() => read());
  useEffect(() => {
    if (!askOnOpen) return;
    let live = true;
    Location.getForegroundPermissionsAsync().then((current) => {
      if (!live) return;
      if (!current.granted && current.status === Location.PermissionStatus.UNDETERMINED) setAsking(true);
      else readOnOpen();
    });
    return () => {
      live = false;
    };
  }, [askOnOpen]);

  return (
    <Card style={{ gap: space.sm }}>
      <View style={{ flexDirection: "row", alignItems: "center", gap: space.sm }}>
        <Icon name={latitude !== null ? "map-marker" : "map-marker-question-outline"} size={30} color={latitude !== null ? colors.primary : colors.amberStrong} />
        <Text variant="title" style={{ flex: 1 }}>
          {latitude !== null ? `Visit location ${latitude.toFixed(5)}, ${longitude?.toFixed(5)}` : "Visit location not captured"}
        </Text>
      </View>
      {note ? <Text color={colors.slate}>{note}</Text> : null}
      {editable ? <Button label={latitude !== null ? "Retake location" : "Capture location"} icon="crosshairs-gps" tone="secondary" onPress={locate} busy={busy} /> : null}
      <LocationPrompt
        visible={asking}
        onAllow={() => {
          setAsking(false);
          read();
        }}
        onLater={() => setAsking(false)}
      />
    </Card>
  );
}
