jest.mock("expo-secure-store", () => require("./mocks").secureStoreMock());
jest.mock("expo-crypto", () => require("./mocks").cryptoMock());
jest.mock("../db", () => ({ wipeDatabase: jest.fn(async () => {}), setMeta: jest.fn(async () => {}), getMeta: jest.fn(async () => null) }));
jest.mock("../events", () => ({ changed: jest.fn() }));
jest.mock("../sync", () => ({ waitingCount: jest.fn(async () => 0) }));
const mockDirDelete = jest.fn();
const mockCacheItemDelete = jest.fn();
jest.mock("expo-file-system", () => ({
  Paths: { document: "file:///doc/", cache: "file:///cache/" },
  Directory: jest.fn().mockImplementation((base: string) =>
    base === "file:///cache/"
      ? { exists: true, delete: jest.fn(), list: () => [{ delete: mockCacheItemDelete }, { delete: mockCacheItemDelete }] }
      : { exists: true, delete: mockDirDelete }
  ),
}));

import { wipeDatabase } from "../db";
import { waitingCount } from "../sync";
import { LOCK_AFTER_MS, lockOnReturn, signInTablet, signOutTablet, wipeAll } from "../auth";
import { setPin, hasPin } from "../pin";
import { clearSecure, mockSecure } from "./mocks";

const replies: { status: number; body: unknown }[] = [];
beforeEach(() => {
  clearSecure();
  jest.clearAllMocks();
  replies.length = 0;
  global.fetch = jest.fn(async () => {
    const r = replies.shift() ?? { status: 200, body: { ok: true } };
    return { ok: r.status < 400, status: r.status, json: async () => r.body };
  }) as any;
});

const officer = (id: number, name = "Ann Agent") => ({ token: `tok${id}`, expires_at: "2027-01-01 00:00:00", officer: { id, name, branch_id: 1 } });

it("sign-in stores the token and the officer, with this tablet's id and name", async () => {
  replies.push({ status: 200, body: officer(7) });
  await signInTablet("agent7", "pw");
  expect(mockSecure["auth.token"]).toBe("tok7");
  expect(JSON.parse(mockSecure["officer"]).id).toBe(7);
  const body = JSON.parse((global.fetch as jest.Mock).mock.calls[0][1].body);
  expect(body).toMatchObject({ username: "agent7", password: "pw" });
  expect(body.device_id).toBe(mockSecure["device.id"]);
  expect(typeof body.device_name).toBe("string");
});

it("another officer cannot sign in on a tablet that holds someone's unsent work", async () => {
  (waitingCount as jest.Mock).mockResolvedValueOnce(3);
  mockSecure["officer"] = JSON.stringify({ id: 7, name: "Ann Agent", branch_id: 1 });
  replies.push({ status: 200, body: officer(8, "Bob") }, { status: 200, body: { ok: true } });
  await expect(signInTablet("agent8", "pw")).rejects.toThrow(/Ann Agent/);
  expect(JSON.parse(mockSecure["officer"]).id).toBe(7);
  expect(mockSecure["auth.token"]).toBeUndefined();
  // The new token is given back to the server straight away.
  expect((global.fetch as jest.Mock).mock.calls[1][0]).toMatch(/\/sign_out$/);
});

it("another officer can take a tablet whose previous officer has nothing waiting: it is wiped first", async () => {
  // e.g. five wrong PINs cleared the token, so a remote sign-out could never reach the tablet.
  mockSecure["officer"] = JSON.stringify({ id: 7, name: "Ann Agent", branch_id: 1 });
  await setPin("1234");
  replies.push({ status: 200, body: officer(8, "Bob") });
  const o = await signInTablet("agent8", "pw");
  expect(o.id).toBe(8);
  expect(wipeDatabase).toHaveBeenCalled();
  expect(await hasPin()).toBe(false);
  expect(mockSecure["auth.token"]).toBe("tok8");
  expect(JSON.parse(mockSecure["officer"]).id).toBe(8);
});

it("sign-out is blocked while the queue holds work, and nothing is wiped", async () => {
  (waitingCount as jest.Mock).mockResolvedValueOnce(2);
  mockSecure["auth.token"] = "tok7";
  expect(await signOutTablet()).toBe("queue-not-empty");
  expect(wipeDatabase).not.toHaveBeenCalled();
  expect(mockSecure["auth.token"]).toBe("tok7");
});

it("sign-out with an empty queue tells the server and wipes", async () => {
  mockSecure["auth.token"] = "tok7";
  expect(await signOutTablet()).toBe("ok");
  expect((global.fetch as jest.Mock).mock.calls[0][0]).toMatch(/\/sign_out$/);
  expect(wipeDatabase).toHaveBeenCalled();
});

it("wipe clears the database, the documents folder, the token, the PIN and the officer", async () => {
  mockSecure["auth.token"] = "tok7";
  mockSecure["officer"] = "{}";
  await setPin("1234");
  await wipeAll();
  expect(wipeDatabase).toHaveBeenCalled();
  expect(mockDirDelete).toHaveBeenCalled();
  // Camera originals and picked files the app's cache still holds.
  expect(mockCacheItemDelete).toHaveBeenCalledTimes(2);
  expect(mockSecure["auth.token"]).toBeUndefined();
  expect(mockSecure["officer"]).toBeUndefined();
  expect(await hasPin()).toBe(false);
});

it("the PIN is asked again when the app comes back after a while in the background", () => {
  const t = 1_000_000;
  expect(lockOnReturn(null, t)).toBe(false);
  expect(lockOnReturn(t, t + 30_000)).toBe(false);
  expect(lockOnReturn(t, t + LOCK_AFTER_MS)).toBe(true);
});
