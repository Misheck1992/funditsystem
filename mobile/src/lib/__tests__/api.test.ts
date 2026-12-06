jest.mock("expo-secure-store", () => require("./mocks").secureStoreMock());
jest.mock("../db", () => ({ setMeta: jest.fn(async () => {}) }));
jest.mock("../events", () => ({ changed: jest.fn() }));

import { setMeta } from "../db";
import { api, ApiError, OfflineError, setOnRevoked } from "../api";
import { clearSecure, mockSecure } from "./mocks";

const reply = (status: number, body: unknown) =>
  (global.fetch = jest.fn(async () => ({ ok: status < 400, status, json: async () => body })) as any);

beforeEach(() => {
  clearSecure();
  jest.clearAllMocks();
});

it("maps the error body to an ApiError", async () => {
  reply(422, { error: { code: "rule", message: "X", details: { missing: { a: "A" } } } });
  const err = await api.post("lead_submit/1").catch((e) => e);
  expect(err).toBeInstanceOf(ApiError);
  expect([err.status, err.code, err.message, err.details]).toEqual([422, "rule", "X", { missing: { a: "A" } }]);
});

it("turns a network failure into OfflineError", async () => {
  global.fetch = jest.fn(async () => {
    throw new TypeError("Network request failed");
  }) as any;
  await expect(api.get("bootstrap")).rejects.toBeInstanceOf(OfflineError);
});

describe("a request that never answers (a dead connection) gives up instead of holding the queue", () => {
  // fetch that only ends when aborted, as a connection to a stopped server behind a tunnel behaves
  const hang = () =>
    (global.fetch = jest.fn(
      (_url: string, init: { signal: AbortSignal }) =>
        new Promise((_resolve, reject) => init.signal.addEventListener("abort", () => reject(new Error("Aborted"))))
    ) as any);
  afterEach(() => jest.useRealTimers());

  it("a JSON request ends as no signal after 30 seconds", async () => {
    jest.useFakeTimers();
    hang();
    const p = api.post("lead_details/1", { a: 1 }).catch((e) => e);
    await jest.advanceTimersByTimeAsync(29_000);
    expect(jest.getTimerCount()).toBeGreaterThan(0);
    await jest.advanceTimersByTimeAsync(1_500);
    expect(await p).toBeInstanceOf(OfflineError);
  });

  it("an upload gets longer, 2 minutes, for a slow line", async () => {
    jest.useFakeTimers();
    hang();
    let done = false;
    const p = api.upload("lead_document/1", new FormData()).catch((e) => ((done = true), e));
    await jest.advanceTimersByTimeAsync(60_000);
    expect(done).toBe(false);
    await jest.advanceTimersByTimeAsync(61_000);
    expect(await p).toBeInstanceOf(OfflineError);
  });
});

it("sends the token as a Bearer header, and JSON bodies as JSON", async () => {
  mockSecure["auth.token"] = "t0k";
  reply(200, { ok: true });
  await api.post("lead_create", { a: 1 });
  const [url, init] = (global.fetch as jest.Mock).mock.calls[0];
  expect(url).toMatch(/\/lead_create$/);
  expect(init.headers.Authorization).toBe("Bearer t0k");
  expect(init.headers["Content-Type"]).toBe("application/json");
  expect(init.body).toBe('{"a":1}');
});

it("passes FormData through untouched", async () => {
  reply(200, {});
  const form = new FormData();
  await api.upload("document_upload/1", form);
  const init = (global.fetch as jest.Mock).mock.calls[0][1];
  expect(init.body).toBe(form);
  expect(init.headers["Content-Type"]).toBeUndefined();
});

it("calls onRevoked once on 401 revoked", async () => {
  const revoked = jest.fn(async () => {});
  setOnRevoked(revoked);
  mockSecure["auth.token"] = "t0k";
  reply(401, { error: { code: "revoked", message: "Signed out" } });
  await expect(api.get("refresh")).rejects.toBeInstanceOf(ApiError);
  expect(revoked).toHaveBeenCalledTimes(1);
  expect(setMeta).not.toHaveBeenCalledWith("auth.expired", "1");
});

it("marks the sign-in expired on 401 expired", async () => {
  const revoked = jest.fn(async () => {});
  setOnRevoked(revoked);
  mockSecure["auth.token"] = "t0k";
  reply(401, { error: { code: "expired", message: "Expired" } });
  await expect(api.get("refresh")).rejects.toBeInstanceOf(ApiError);
  expect(setMeta).toHaveBeenCalledWith("auth.expired", "1");
  expect(revoked).not.toHaveBeenCalled();
});

describe("signInMessage", () => {
  const { signInMessage } = require("../api");
  it("says plainly what went wrong", () => {
    expect(signInMessage(new ApiError(401, "invalid_credentials", "x"))).toMatch(/wrong username or password/i);
    expect(signInMessage(new ApiError(403, "not_allowed", "x"))).toMatch(/give your role access to CRM leads/i);
    expect(signInMessage(new OfflineError())).toMatch(/no signal/i);
    expect(signInMessage(new Error("This tablet holds Ann's work."))).toBe("This tablet holds Ann's work.");
  });
});
