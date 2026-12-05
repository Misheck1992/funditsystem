import { Inter_400Regular, Inter_500Medium, Inter_600SemiBold, Inter_700Bold } from "@expo-google-fonts/inter";
import { PlusJakartaSans_700Bold, PlusJakartaSans_800ExtraBold } from "@expo-google-fonts/plus-jakarta-sans";
import { useFonts } from "expo-font";
import { Stack } from "expo-router";
import * as SplashScreen from "expo-splash-screen";
import { StatusBar } from "expo-status-bar";
import { useCallback, useEffect, useState } from "react";
import { GestureHandlerRootView } from "react-native-gesture-handler";
import { SafeAreaProvider } from "react-native-safe-area-context";
import { AnimatedSplash } from "@/components/AnimatedSplash";
import { ToastHost } from "@/components/Toast";
import { AuthProvider, useAuth } from "@/lib/auth";
import { registerBackgroundSend, useAutoSend } from "@/lib/connectivity";
import { colors } from "@/theme";

SplashScreen.preventAutoHideAsync();

export default function RootLayout() {
  const [fontsLoaded, fontError] = useFonts({
    Inter_400Regular,
    Inter_500Medium,
    Inter_600SemiBold,
    Inter_700Bold,
    PlusJakartaSans_700Bold,
    PlusJakartaSans_800ExtraBold,
  });

  if (!fontsLoaded && !fontError) return null;

  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        <AuthProvider>
          <Root />
        </AuthProvider>
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}

function Root() {
  const { ready } = useAuth();
  const [splash, setSplash] = useState(true);
  useAutoSend();

  useEffect(() => {
    if (ready) registerBackgroundSend();
  }, [ready]);

  // The still native splash hands over to the animated one as soon as it is drawn.
  const shown = useCallback(() => SplashScreen.hideAsync(), []);
  const done = useCallback(() => setSplash(false), []);

  return (
    <>
      <StatusBar style="light" />
      {ready ? <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.mist } }} /> : null}
      <ToastHost />
      {splash ? <AnimatedSplash ready={ready} onShown={shown} onDone={done} /> : null}
    </>
  );
}
