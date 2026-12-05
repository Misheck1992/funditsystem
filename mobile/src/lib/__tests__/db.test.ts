/**
 * The phone's database is encrypted (SQLCipher): the key is made once, kept in
 * SecureStore, and given before anything else touches the file. Wiping removes
 * both the file and the key.
 */
const mockStore: Record<string, string> = {};
jest.mock("expo-secure-store", () => ({
  getItemAsync: jest.fn(async (k: string) => mockStore[k] ?? null),
  setItemAsync: jest.fn(async (k: string, v: string) => {
    mockStore[k] = v;
  }),
  deleteItemAsync: jest.fn(async (k: string) => {
    delete mockStore[k];
  }),
}));
jest.mock("expo-crypto", () => ({
  getRandomBytesAsync: jest.fn(async (n: number) => Uint8Array.from({ length: n }, (_, i) => i)),
}));
const mockStatements: string[] = [];
const mockDb = {
  execAsync: jest.fn(async (sql: string) => {
    mockStatements.push(sql);
  }),
  getFirstAsync: jest.fn(async () => ({ user_version: 0 })),
  withTransactionAsync: jest.fn(async (fn: () => Promise<void>) => fn()),
  closeAsync: jest.fn(async () => {}),
};
jest.mock("expo-sqlite", () => ({
  openDatabaseAsync: jest.fn(async () => mockDb),
  deleteDatabaseAsync: jest.fn(async () => {}),
}));

import * as SQLite from "expo-sqlite";
import { db, wipeDatabase } from "../db";

beforeEach(() => {
  mockStatements.length = 0;
  for (const k of Object.keys(mockStore)) delete mockStore[k];
  jest.clearAllMocks();
});

it("makes a 32-byte key once and gives it before any other statement", async () => {
  await db();
  expect(mockStore["db.key"]).toMatch(/^[0-9a-f]{64}$/);
  expect(mockStatements[0]).toBe(`PRAGMA key = "x'${mockStore["db.key"]}'"`);
  expect(mockStatements.some((s) => /CREATE TABLE meta/.test(s))).toBe(true);
});

it("reuses the stored key", async () => {
  await wipeDatabase();
  mockStore["db.key"] = "ab".repeat(32);
  await db();
  expect(mockStatements[0]).toBe(`PRAGMA key = "x'${"ab".repeat(32)}'"`);
});

it("wipe closes, deletes the file and forgets the key", async () => {
  await db();
  await wipeDatabase();
  expect(mockDb.closeAsync).toHaveBeenCalled();
  expect(SQLite.deleteDatabaseAsync).toHaveBeenCalledWith("fundit-field.db");
  expect(mockStore["db.key"]).toBeUndefined();
});
