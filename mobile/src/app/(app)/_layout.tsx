import { Redirect, Stack } from "expo-router";
import { useAuth } from "@/lib/auth";
import { colors } from "@/theme";

/**
 * The officer's work. No token: sign in. Signed in but no PIN yet: set one.
 * Locked (app reopened): enter the PIN. An expired token still lets the
 * officer work; the strip asks for a new sign-in to send.
 */
export default function SignedInLayout() {
  const { signedIn, hasPin, locked } = useAuth();
  if (!signedIn) return <Redirect href="/sign-in" />;
  if (!hasPin) return <Redirect href="/set-pin" />;
  if (locked) return <Redirect href="/unlock" />;
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.mist } }} />;
}
