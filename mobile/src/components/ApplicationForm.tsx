/**
 * A loan application on a lead, as on the admin's application step: product
 * and terms, notes, the bank statement summary, and supporting documents.
 * Terms are checked against the product's limits before saving.
 */
import { router } from "expo-router";
import { useState } from "react";
import { ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { applicationFieldsFor, checkAgainstProduct, offTakerOptions, statementYears, type LoanProduct } from "@/lib/applications";
import { useStore } from "@/lib/events";
import { DOC_GROUPS } from "@/lib/forms";
import { useListsRefresh } from "@/lib/useListsRefresh";
import { createLead, deleteApplication, documentsOf, getLead, getLookups, leadName, saveApplication, type LocalApplication, type LocalLead } from "@/lib/store";
import { colors, space } from "@/theme";
import { DocumentCapture } from "./DocumentCapture";
import { DateField, ReadOnlyValue } from "./fields";
import { journeyFor } from "@/lib/journey";
import { openJourneyStep } from "@/lib/journeyNav";
import { BottomBar, Card, Page, ScreenHeader, KeyboardScreen } from "./Screen";
import { toast } from "./Toast";
import { Banner, Button, Field, Section, Select, Text } from "./ui";

type Statement = { month: string; year: string; credit: string; debit: string };
const str = (v: unknown) => (v === null || v === undefined ? "" : String(v));

export function ApplicationForm({ lead, app }: { lead: LocalLead; app: LocalApplication | null }) {
  const insets = useSafeAreaInsets();
  const savedLookups = useStore(getLookups);
  const lookups = savedLookups ?? {};
  useListsRefresh(
    savedLookups !== undefined,
    [!lookups.currencies?.length && "currencies", !lookups.loan_products?.length && "loan_products", !lookups.enums?.month?.length && "month"].filter((k): k is string => !!k)
  );
  const fields = applicationFieldsFor(lead.data.customer_type === "business" ? "business" : "individual");
  const docs = useStore(() => documentsOf(lead.client_ref), [lead.client_ref]) ?? [];
  const [appRef, setAppRef] = useState<string | null>(app?.client_ref ?? null);
  const [values, setValues] = useState<Record<string, string>>(() => {
    const v: Record<string, string> = { loan_product_id: str(app?.data.loan_product_id) };
    for (const f of applicationFieldsFor("business")) v[f.name] = str(app?.data[f.name]);
    return v;
  });
  const [statements, setStatements] = useState<Statement[]>(() =>
    (app?.data.statements ?? []).map((s: any) => ({ month: str(s.month), year: str(s.year), credit: str(s.credit), debit: str(s.debit) }))
  );
  // An off-taker registered with this loan (its own business lead), until it is approved.
  const [otLead, setOtLead] = useState<string>(str(app?.data.off_taker_lead_ref));
  const otLeadRow = useStore(() => (otLead ? getLead(otLead) : Promise.resolve(null)), [otLead]);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);

  const products = (lookups.loan_products ?? []) as LoanProduct[];
  const product = products.find((p) => String(p.id) === values.loan_product_id) ?? null;
  const required = lookups.required?.application ?? {};
  const editable = (lead.status === "draft" || lead.status === "sent_back") && (!app?.status || app.status === "draft" || app.status === "sent_back");
  const maxKb = lookups.upload_max_kb ?? 5120;
  const set = (k: string) => (v: string) => setValues((s) => ({ ...s, [k]: v }));
  const journey = journeyFor(lead.data.customer_type, lead.data.applicant_kind);
  const here = journey.find((s) => s.kind === "application")!;
  const before = journey[here.number - 2] ?? null; // the last customer step; none on a repeat loan
  const after = journey[here.number]; // review
  /** What a field shows when viewed: the product, currency and off-taker by name. */
  const shown = (name: string, kind: string): string => {
    const v = values[name] ?? "";
    if (!v) return "";
    if (kind === "product") return products.find((p) => String(p.id) === v)?.name ?? v;
    if (kind === "currency") return (lookups.currencies ?? []).find((c) => c.id === v)?.code ?? v;
    if (kind === "off_taker") return offTakerOptions(lookups.off_takers).find((o) => o.slug === v)?.name ?? `Customer #${v}`;
    return v;
  };
  const shownOffTaker = () => (values.off_taker ? shown("off_taker", "off_taker") : otLeadRow ? `${leadName(otLeadRow)} (being registered)` : "");

  /** Saves what is on screen; returns the application's ref, or null when it cannot be saved yet. */
  async function store(extra: Record<string, string> = {}): Promise<string | null> {
    const problems = checkAgainstProduct(product, values);
    setErrors(problems);
    if (problems.length) {
      toast("Fix the amount, term or interest shown in red first.", "failure");
      return null;
    }
    const rows = statements.filter((s) => Object.values(s).some((v) => v.trim() !== ""));
    const data = { ...(app?.data ?? {}), ...values, off_taker_lead_ref: values.off_taker ? "" : otLead, ...extra, loan_product_id: values.loan_product_id ? Number(values.loan_product_id) : null, statements: rows };
    const ref = await saveApplication(lead.client_ref, appRef, data);
    setAppRef(ref);
    return ref;
  }

  /** Saves, then moves along the journey: back to the customer's last step, or on to review. */
  async function save(then: "before" | "after") {
    setSaving(true);
    try {
      const ref = editable ? await store() : appRef;
      if (editable && !ref) return;
      const target = then === "before" ? before : after;
      if (target) openJourneyStep(lead.client_ref, target, ref);
      else router.replace({ pathname: "/lead/[ref]", params: { ref: lead.client_ref } });
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not save.", "failure");
    } finally {
      setSaving(false);
    }
  }

  /** Starts the off-taker's registration (a business lead, category Off-taker) and names it on this loan. */
  async function registerOffTaker() {
    const problems = checkAgainstProduct(product, values);
    setErrors(problems);
    if (problems.length) return toast("Fix the amount, term or interest shown in red first.", "failure");
    setSaving(true);
    try {
      const otRef = await createLead("business", { category: "off_taker" }, lead.data.branch_id);
      const ref = await store({ off_taker: "", off_taker_lead_ref: otRef });
      if (!ref) return;
      setOtLead(otRef);
      set("off_taker")("");
      toast("Off-taker registration started. Fill it in, then come back to this loan.");
      router.push({ pathname: "/lead/[ref]/edit", params: { ref: otRef } });
    } catch (err) {
      toast(err instanceof Error ? err.message : "Could not start the registration.", "failure");
    } finally {
      setSaving(false);
    }
  }

  async function remove() {
    if (!appRef) return router.back();
    await deleteApplication(appRef);
    toast("Application removed");
    router.back();
  }

  return (
    <KeyboardScreen>
      <ScreenHeader
        title="Loan application"
        subtitle={[`Step ${here.number} of ${journey.length}`, app?.data.reference].filter(Boolean).join(" · ")}
        onBack={() => router.replace({ pathname: "/lead/[ref]", params: { ref: lead.client_ref } })}
      />
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 120 + insets.bottom }}>
        <Page style={{ padding: space.lg, gap: space.md }}>
          {!editable ? <Banner tone="amber" icon="lock-outline" title="This application can no longer be edited" /> : null}
          {errors.length ? <Banner tone="red" icon="alert-circle-outline" title="Check the loan terms" body={errors.join("\n")} /> : null}

          <Section title="Loan" icon="cash-multiple" hint={lead.data.customer_type === "business" ? "Business loan, as the admin's corporate loan form." : "Individual loan, as the admin's loan form."}>
            <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: space.lg, rowGap: space.lg }}>
              {fields.map((f) => (
                <View key={f.name} style={{ flexGrow: 1, flexBasis: f.kind === "textarea" ? "100%" : 280 }}>
                  {!editable ? (
                    <ReadOnlyValue label={f.label} value={f.kind === "off_taker" ? shownOffTaker() : shown(f.name, f.kind)} />
                  ) : f.kind === "product" ? (
                    <View style={{ gap: space.xs }}>
                      <Select
                        label={f.label}
                        required={"loan_product_id" in required}
                        value={values.loan_product_id || null}
                        options={products.map((p) => ({ slug: String(p.id), name: p.name }))}
                        onChange={(v) => set("loan_product_id")(v ?? "")}
                        emptyHint="The products have not been downloaded yet. Connect once to get them."
                        icon="package-variant-closed"
                      />
                      {product ? (
                        <Text variant="caption" color={colors.slate}>
                          {[
                            product.minimum_principal !== null || product.maximum_principal !== null
                              ? `Amount ${product.minimum_principal ?? "any"} to ${product.maximum_principal ?? "any"}`
                              : null,
                            product.interest_min !== null || product.interest_max !== null ? `interest ${product.interest_min ?? "any"}% to ${product.interest_max ?? "any"}%` : null,
                          ]
                            .filter(Boolean)
                            .join(", ") || "No limits on this product."}
                        </Text>
                      ) : null}
                    </View>
                  ) : f.kind === "currency" ? (
                    <Select
                      label={f.label}
                      required={f.name in required}
                      value={values.currency || null}
                      options={(lookups.currencies ?? []).map((c) => ({ slug: c.id, name: c.code }))}
                      onChange={(v) => set("currency")(v ?? "")}
                      icon="currency-usd"
                    />
                  ) : f.kind === "off_taker" ? (
                    <View style={{ gap: space.sm }}>
                      <Select
                        label={f.label}
                        required={f.name in required}
                        value={values.off_taker || null}
                        options={offTakerOptions(lookups.off_takers)}
                        onChange={(v) => {
                          set("off_taker")(v ?? "");
                          if (v) setOtLead("");
                        }}
                        emptyHint="No approved off-takers yet. Register a new one below."
                        icon="domain"
                      />
                      {otLead && !values.off_taker ? (
                        <Banner tone="amber" icon="handshake-outline" title={`Off-taker being registered: ${otLeadRow ? leadName(otLeadRow) : "new off-taker"}`}
                          body="Fill in and submit its registration too. The reviewer approves the off-taker first; this loan then takes it.">
                          <View style={{ flexDirection: "row", gap: space.sm, paddingTop: space.sm }}>
                            <Button label="Open registration" icon="pencil" tone="secondary" onPress={() => router.push({ pathname: "/lead/[ref]/edit", params: { ref: otLead } })} style={{ flex: 1 }} />
                            <Button label="Remove" icon="close" tone="quiet" onPress={() => setOtLead("")} style={{ flex: 1 }} />
                          </View>
                        </Banner>
                      ) : (
                        <Button label="Register a new off-taker" icon="plus" tone="quiet" onPress={registerOffTaker} disabled={saving} />
                      )}
                    </View>
                  ) : f.kind === "yesno" ? (
                    <Select
                      label={f.label}
                      required={f.name in required}
                      value={values[f.name] || null}
                      options={[
                        { slug: "Yes", name: "Yes" },
                        { slug: "No", name: "No" },
                      ]}
                      onChange={(v) => set(f.name)(v ?? "")}
                      icon="history"
                    />
                  ) : f.kind === "date" ? (
                    <DateField label={f.label} required={f.name in required} value={values[f.name]} onChange={set(f.name)} />
                  ) : (
                    <Field
                      label={f.label}
                      required={f.name in required}
                      value={values[f.name]}
                      onChangeText={set(f.name)}
                      multiline={f.kind === "textarea"}
                      keyboardType={f.kind === "number" ? "decimal-pad" : "default"}
                      placeholder={f.kind === "textarea" ? undefined : `Enter ${f.label.replace(/\s*\(.*\)$/, "").toLowerCase()}`}
                      icon={f.kind === "number" ? "numeric" : undefined}
                    />
                  )}
                </View>
              ))}
            </View>
          </Section>

          <Section title="Bank statement summary" hint="One row per month.">
            {!editable ? (
              statements.length ? (
                statements.map((s, i) => (
                  <Text key={i}>
                    {[s.month, s.year].filter(Boolean).join(" ") || "Month not given"} · credit {s.credit || "0"} · debit {s.debit || "0"}
                  </Text>
                ))
              ) : (
                <Text color={colors.slate}>No months given.</Text>
              )
            ) : null}
            {(editable ? statements : []).map((s, i) => (
              <Card key={i} style={{ gap: space.sm }}>
                <View style={{ flexDirection: "row", gap: space.sm }}>
                  <View style={{ flex: 1 }}>
                    <Select
                      label="Month"
                      value={s.month || null}
                      options={(lookups.enums?.month ?? []).map((m) => ({ slug: m, name: m }))}
                      onChange={(v) => setStatements((rows) => rows.map((r, j) => (j === i ? { ...r, month: v ?? "" } : r)))}
                      icon="calendar-month-outline"
                    />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Select
                      label="Year"
                      value={s.year || null}
                      options={statementYears().map((y) => ({ slug: y, name: y }))}
                      onChange={(v) => setStatements((rows) => rows.map((r, j) => (j === i ? { ...r, year: v ?? "" } : r)))}
                      icon="calendar-outline"
                    />
                  </View>
                </View>
                <View style={{ flexDirection: "row", gap: space.sm }}>
                  <View style={{ flex: 1 }}>
                    <Field label="Credit" keyboardType="decimal-pad" value={s.credit} onChangeText={(v) => setStatements((rows) => rows.map((r, j) => (j === i ? { ...r, credit: v } : r)))} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Field label="Debit" keyboardType="decimal-pad" value={s.debit} onChangeText={(v) => setStatements((rows) => rows.map((r, j) => (j === i ? { ...r, debit: v } : r)))} />
                  </View>
                </View>
                {editable ? <Button label="Remove month" tone="quiet" icon="delete-outline" onPress={() => setStatements((rows) => rows.filter((_, j) => j !== i))} /> : null}
              </Card>
            ))}
            {editable ? (
              <Button label="Add month" tone="secondary" icon="plus" onPress={() => setStatements((rows) => [...rows, { month: "", year: "", credit: "", debit: "" }])} />
            ) : null}
          </Section>

          <Section title="Supporting documents" hint={appRef ? undefined : "Attaching a document saves this application as a draft."}>
            {DOC_GROUPS.application.map((t) => (
              <DocumentCapture
                key={t}
                leadRef={lead.client_ref}
                docType={t}
                docs={docs}
                maxKb={maxKb}
                applicationRef={appRef}
                ensureApplication={appRef ? undefined : store}
                disabled={!editable}
              />
            ))}
          </Section>

          {editable && appRef && (!app?.status || app.status === "draft") ? (
            <Button label="Remove this application" tone="danger" icon="delete-outline" onPress={remove} />
          ) : null}
        </Page>
      </ScrollView>
      <BottomBar>
        <View style={{ flexDirection: "row", gap: space.md }}>
          {before ? <Button label="Back" tone="secondary" icon="arrow-left" onPress={() => save("before")} disabled={saving} style={{ flex: 1 }} /> : null}
          {editable ? (
            <Button label="Next: Review" icon="arrow-right" onPress={() => save("after")} busy={saving} style={{ flex: 1 }} />
          ) : (
            <Button label="Close" icon="check" onPress={() => router.replace({ pathname: "/lead/[ref]", params: { ref: lead.client_ref } })} style={{ flex: 1 }} />
          )}
        </View>
      </BottomBar>
    </KeyboardScreen>
  );
}
