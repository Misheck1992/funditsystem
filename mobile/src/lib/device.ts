/** Which tablet this is, as the server's "Field tablets" page shows it. */
import Constants from "expo-constants";
import * as Crypto from "expo-crypto";
import * as Device from "expo-device";
import * as SecureStore from "expo-secure-store";

const ID_KEY = "device.id";

/** A random id made once per install and kept; survives sign-out so the server sees the same tablet. */
export async function deviceId(): Promise<string> {
  let id = await SecureStore.getItemAsync(ID_KEY);
  if (!id) {
    id = Crypto.randomUUID();
    await SecureStore.setItemAsync(ID_KEY, id);
  }
  return id;
}

export function deviceName(): string {
  return (Constants.deviceName || [Device?.manufacturer, Device?.modelName].filter(Boolean).join(" ") || "Tablet").slice(0, 100);
}
