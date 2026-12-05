/** Shared in-memory stand-ins for the native modules the sign-in code uses. */
export const mockSecure: Record<string, string> = {};

export function secureStoreMock() {
  return {
    getItemAsync: jest.fn(async (k: string) => mockSecure[k] ?? null),
    setItemAsync: jest.fn(async (k: string, v: string) => {
      mockSecure[k] = v;
    }),
    deleteItemAsync: jest.fn(async (k: string) => {
      delete mockSecure[k];
    }),
  };
}

export function cryptoMock() {
  let n = 0;
  return {
    CryptoDigestAlgorithm: { SHA256: "SHA-256" },
    // Not a real hash, but distinct per input, which is all these tests need.
    digestStringAsync: jest.fn(async (_alg: string, data: string) => `h(${data})`),
    getRandomBytesAsync: jest.fn(async (len: number) => Uint8Array.from({ length: len }, () => ++n % 256)),
    randomUUID: jest.fn(() => `uuid-${++n}`),
  };
}

export function clearSecure() {
  for (const k of Object.keys(mockSecure)) delete mockSecure[k];
}
