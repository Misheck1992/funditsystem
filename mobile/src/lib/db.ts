/**
 * The tablet's own copy of the officer's work: leads, applications, photos
 * waiting to send, the send queue and the cached lists. It holds customers'
 * personal details, so the file is encrypted (SQLCipher) with a random key
 * that lives only in SecureStore. Wiping the tablet removes both.
 */
import * as Crypto from "expo-crypto";
import * as SecureStore from "expo-secure-store";
import * as SQLite from "expo-sqlite";

export type Db = SQLite.SQLiteDatabase;

const FILE = "fundit-field.db";
const KEY = "db.key";

let opened: Promise<Db> | null = null;

/** The one database, unlocked and migrated on first use. */
export function db(): Promise<Db> {
  if (!opened) {
    opened = open();
    // Try again next time rather than keep a failed open for the life of the app.
    opened.catch(() => {
      opened = null;
    });
  }
  return opened;
}

async function key(): Promise<string> {
  let k = await SecureStore.getItemAsync(KEY);
  if (!k) {
    const bytes = await Crypto.getRandomBytesAsync(32);
    k = Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
    await SecureStore.setItemAsync(KEY, k);
  }
  // Only ever our own hex: safe to place in the PRAGMA, which takes no bound parameters.
  if (!/^[0-9a-f]{64}$/.test(k)) throw new Error("The database key is damaged.");
  return k;
}

async function open(): Promise<Db> {
  const k = await key();
  const d = await SQLite.openDatabaseAsync(FILE);
  // The raw-key form: no passphrase stretching, and it must come before any other statement.
  await d.execAsync(`PRAGMA key = "x'${k}'"`);
  return migrate(d);
}

const MIGRATIONS = [
  `
  CREATE TABLE meta (
    key   TEXT PRIMARY KEY NOT NULL,
    value TEXT
  );
  `,
  `
  -- One row per lead the officer works on. data is the lead as the tablet knows it (the server's
  -- copy plus edits not yet sent); base_updated_at is the server version those edits start from.
  CREATE TABLE leads (
    client_ref      TEXT PRIMARY KEY NOT NULL,
    server_id       INTEGER UNIQUE,
    status          TEXT NOT NULL DEFAULT 'draft',
    data            TEXT NOT NULL,
    base_updated_at TEXT,
    server_data     TEXT,                       -- the server's copy, when a 409 conflict waits
    conflict        INTEGER NOT NULL DEFAULT 0,
    parked_error    TEXT,                       -- why the server refused (422): the lead waits for an edit
    comment         TEXT,                       -- the reviewer's send-back reason
    updated_at      TEXT NOT NULL
  );
  CREATE TABLE applications (
    client_ref      TEXT PRIMARY KEY NOT NULL,
    lead_ref        TEXT NOT NULL,
    server_id       INTEGER,
    status          TEXT,
    data            TEXT NOT NULL,
    base_updated_at TEXT
  );
  CREATE INDEX applications_lead ON applications (lead_ref);
  CREATE TABLE documents (
    client_ref        TEXT PRIMARY KEY NOT NULL,
    lead_ref          TEXT NOT NULL,
    application_ref   TEXT,
    shareholder_id    INTEGER,                  -- the shareholder's server id, for their ID file
    doc_type          TEXT NOT NULL,
    uri               TEXT,                     -- the photo on the tablet, until the server has it
    bytes             INTEGER,
    server_id         INTEGER,
    file_name         TEXT
  );
  CREATE INDEX documents_lead ON documents (lead_ref);
  CREATE TABLE queue (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    kind       TEXT NOT NULL,
    lead_ref   TEXT NOT NULL,
    item_ref   TEXT,
    attempts   INTEGER NOT NULL DEFAULT 0,
    next_at    INTEGER NOT NULL DEFAULT 0,
    last_error TEXT
  );
  CREATE TABLE customers (
    id   INTEGER NOT NULL,
    type TEXT NOT NULL,
    data TEXT NOT NULL,
    PRIMARY KEY (type, id)
  );
  CREATE TABLE lookups (
    key  TEXT PRIMARY KEY NOT NULL,
    data TEXT NOT NULL
  );
  `,
];

async function migrate(d: Db): Promise<Db> {
  const row = await d.getFirstAsync<{ user_version: number }>("PRAGMA user_version");
  let version = row?.user_version ?? 0;
  while (version < MIGRATIONS.length) {
    const sql = MIGRATIONS[version];
    const next = version + 1;
    await d.withTransactionAsync(async () => {
      await d.execAsync(sql);
      await d.execAsync(`PRAGMA user_version = ${next}`);
    });
    version = next;
  }
  return d;
}

/** Closes and deletes the database file, then forgets its key. */
export async function wipeDatabase(): Promise<void> {
  const current = opened;
  opened = null;
  if (current) {
    try {
      await (await current).closeAsync();
    } catch {
      /* already closed or never opened: the delete below still runs */
    }
  }
  try {
    await SQLite.deleteDatabaseAsync(FILE);
  } catch {
    /* no file yet */
  }
  await SecureStore.deleteItemAsync(KEY);
}

export async function getMeta(key: string): Promise<string | null> {
  const row = await (await db()).getFirstAsync<{ value: string }>("SELECT value FROM meta WHERE key = ?", key);
  return row?.value ?? null;
}

export async function setMeta(key: string, value: string | null) {
  const d = await db();
  if (value === null) await d.runAsync("DELETE FROM meta WHERE key = ?", key);
  else
    await d.runAsync(
      "INSERT INTO meta (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value",
      key,
      value
    );
}

export const nowIso = () => new Date().toISOString();
