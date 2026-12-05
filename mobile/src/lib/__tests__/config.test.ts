describe("API_URL", () => {
  const original = process.env.EXPO_PUBLIC_API_URL;
  afterEach(() => {
    process.env.EXPO_PUBLIC_API_URL = original;
    jest.resetModules();
  });

  it("drops a trailing slash from the configured address", () => {
    process.env.EXPO_PUBLIC_API_URL = "https://fundit.example/index.php/field_api/";
    expect(require("../config").API_URL).toBe("https://fundit.example/index.php/field_api");
  });

  it("defaults to the Field API on the development machine, seen from the emulator", () => {
    delete process.env.EXPO_PUBLIC_API_URL;
    expect(require("../config").API_URL).toBe("http://10.0.2.2/fundit/index.php/field_api");
  });
});
