jest.mock("expo-secure-store", () => require("./mocks").secureStoreMock());
jest.mock("expo-crypto", () => require("./mocks").cryptoMock());

import { clearPin, hasPin, setPin, verifyPin } from "../pin";
import { clearSecure, mockSecure } from "./mocks";

beforeEach(clearSecure);

it("accepts exactly 4 digits", async () => {
  await expect(setPin("123")).rejects.toThrow();
  await expect(setPin("12345")).rejects.toThrow();
  await expect(setPin("123456")).rejects.toThrow();
  await expect(setPin("12a4")).rejects.toThrow();
  await setPin("1234");
  expect(await hasPin()).toBe(true);
  expect(await verifyPin("1234")).toBe("ok");
});

it("stores a salted hash, never the PIN", async () => {
  await setPin("2468");
  expect(Object.values(mockSecure).some((v) => v === "2468")).toBe(false);
});

it("locks and clears the PIN after five wrong tries", async () => {
  await setPin("1234");
  for (let i = 0; i < 4; i++) expect(await verifyPin("0000")).toBe("wrong");
  expect(await verifyPin("0000")).toBe("locked");
  expect(await hasPin()).toBe(false);
  expect(await verifyPin("1234")).toBe("locked");
});

it("a right PIN resets the count", async () => {
  await setPin("1234");
  for (let i = 0; i < 4; i++) await verifyPin("0000");
  expect(await verifyPin("1234")).toBe("ok");
  for (let i = 0; i < 4; i++) expect(await verifyPin("0000")).toBe("wrong");
});

it("clearPin forgets it", async () => {
  await setPin("1234");
  await clearPin();
  expect(await hasPin()).toBe(false);
});
