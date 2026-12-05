/**
 * Runs scripts/api-smoke.ts: the app's own API client (src/lib/api.ts) against a
 * running Field API. Plain Node environment (real fetch, FormData, Blob), not the
 * React Native preset, so requests really leave the process.
 */
module.exports = {
  rootDir: "..",
  testEnvironment: "node",
  testMatch: ["<rootDir>/scripts/api-smoke.ts"],
  transform: { "\\.[jt]sx?$": ["babel-jest", { presets: ["babel-preset-expo"] }] },
  moduleNameMapper: { "^@/(.*)$": "<rootDir>/src/$1", "^expo/virtual/env$": "<rootDir>/scripts/smoke.virtual-env.js" },
  setupFiles: ["<rootDir>/scripts/smoke.env.js"],
  testTimeout: 60000,
};
