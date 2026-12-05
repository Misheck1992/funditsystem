/** expo-sqlite's async API over Node's built-in SQLite, so store and sync tests run real SQL. */
export function nodeSqlite() {
  const { DatabaseSync } = require("node:sqlite");
  const d = new DatabaseSync(":memory:");
  const args = (p: unknown[]) => (p.length === 1 && Array.isArray(p[0]) ? p[0] : p).map((v) => (v === undefined ? null : v));
  return {
    execAsync: async (sql: string) => {
      d.exec(sql);
    },
    runAsync: async (sql: string, ...p: unknown[]) => {
      const r = d.prepare(sql).run(...args(p));
      return { lastInsertRowId: Number(r.lastInsertRowid), changes: Number(r.changes) };
    },
    getAllAsync: async (sql: string, ...p: unknown[]) => d.prepare(sql).all(...args(p)).map((r: object) => ({ ...r })),
    getFirstAsync: async (sql: string, ...p: unknown[]) => {
      const r = d.prepare(sql).get(...args(p));
      return r ? { ...r } : null;
    },
    withTransactionAsync: async (fn: () => Promise<void>) => {
      d.exec("BEGIN");
      try {
        await fn();
        d.exec("COMMIT");
      } catch (e) {
        d.exec("ROLLBACK");
        throw e;
      }
    },
    closeAsync: async () => d.close(),
  };
}
