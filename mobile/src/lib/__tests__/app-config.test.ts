const config = require("../../../app.config.js");
const base = require("../../../app.json").expo;

const cleartext = (cfg: any) =>
  cfg.plugins.find((p: any) => Array.isArray(p) && p[0] === "expo-build-properties")[1].android.usesCleartextTraffic;

describe("app config", () => {
  const original = process.env.FUNDIT_DEV_HTTP;
  afterEach(() => {
    process.env.FUNDIT_DEV_HTTP = original;
  });

  it("refuses plain HTTP unless a development build asks for it", () => {
    delete process.env.FUNDIT_DEV_HTTP;
    expect(cleartext(config({ config: base }))).toBe(false);
    process.env.FUNDIT_DEV_HTTP = "1";
    expect(cleartext(config({ config: base }))).toBe(true);
  });

  it("builds the database with SQLCipher", () => {
    expect(base.plugins).toContainEqual(["expo-sqlite", { useSQLCipher: true }]);
  });

  it("is Fundit Field", () => {
    expect([base.name, base.slug, base.android.package]).toEqual(["Fundit Field", "fundit-field", "com.fundit.field"]);
  });
});
