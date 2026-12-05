import { Stack } from "expo-router";
import { colors } from "@/theme";

/** The signed-in part of the app. Task 6 adds the sign-in and PIN checks in front of it. */
export default function SignedInLayout() {
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.mist } }} />;
}
