/**
 * Where the Fundit Field API is. Set EXPO_PUBLIC_API_URL in mobile/.env for each
 * build; the default reaches WAMP on the development machine from the Android
 * emulator (10.0.2.2 is the host's loopback there).
 */
export const API_URL = (process.env.EXPO_PUBLIC_API_URL || "http://10.0.2.2/fundit/index.php/field_api").replace(
  /\/+$/,
  ""
);
