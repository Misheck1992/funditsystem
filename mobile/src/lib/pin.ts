/**
 * The officer's PIN for this tablet: 4 to 6 digits, kept only here as a salted
 * hash. Five wrong tries clear it, and a full online sign-in is then needed.
 */
import * as Crypto from "expo-crypto";
import * as SecureStore from "expo-secure-store";

const HASH = "pin.hash";
const SALT = "pin.salt";
const TRIES = "pin.tries";
export const MAX_TRIES = 5;

const hash = (salt: string, pin: string) => Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256, `${salt}:${pin}`);

export async function setPin(pin: string): Promise<void> {
  if (!/^\d{4,6}$/.test(pin)) throw new Error("The PIN must be 4 to 6 digits.");
  const bytes = await Crypto.getRandomBytesAsync(16);
  const salt = Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
  await SecureStore.setItemAsync(SALT, salt);
  await SecureStore.setItemAsync(HASH, await hash(salt, pin));
  await SecureStore.deleteItemAsync(TRIES);
}

export async function hasPin(): Promise<boolean> {
  return !!(await SecureStore.getItemAsync(HASH));
}

export async function clearPin(): Promise<void> {
  await SecureStore.deleteItemAsync(HASH);
  await SecureStore.deleteItemAsync(SALT);
  await SecureStore.deleteItemAsync(TRIES);
}

export async function verifyPin(pin: string): Promise<"ok" | "wrong" | "locked"> {
  const [stored, salt] = await Promise.all([SecureStore.getItemAsync(HASH), SecureStore.getItemAsync(SALT)]);
  if (!stored || !salt) return "locked";
  if ((await hash(salt, pin)) === stored) {
    await SecureStore.deleteItemAsync(TRIES);
    return "ok";
  }
  const tries = Number(await SecureStore.getItemAsync(TRIES)) + 1;
  if (tries >= MAX_TRIES) {
    await clearPin();
    return "locked";
  }
  await SecureStore.setItemAsync(TRIES, String(tries));
  return "wrong";
}

/** Wrong tries left before the PIN is cleared. */
export async function triesLeft(): Promise<number> {
  return MAX_TRIES - Number(await SecureStore.getItemAsync(TRIES));
}
