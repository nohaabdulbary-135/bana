import '@/i18n';

import {
  Rubik_400Regular,
  Rubik_500Medium,
  Rubik_600SemiBold,
  Rubik_700Bold,
  useFonts,
} from '@expo-google-fonts/rubik';
import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { Platform } from 'react-native';

import { auth } from '@/lib/auth';
import { usePushTaps } from '@/lib/push';

// Native RTL comes from the expo-localization plugin (forcesRTL in app.json); web needs the page direction.
if (Platform.OS === 'web') {
  document.documentElement.dir = 'rtl';
  document.documentElement.lang = 'ar';
}

export default function RootLayout() {
  const [fontsLoaded, fontError] = useFonts({
    Rubik_400Regular,
    Rubik_500Medium,
    Rubik_600SemiBold,
    Rubik_700Bold,
  });

  const ready = fontsLoaded || !!fontError;
  usePushTaps(ready);

  useEffect(() => {
    void auth.restore();
  }, []);

  // Web: fade out the HTML splash (public/index.html) once the app can paint with the brand font.
  useEffect(() => {
    if (!ready || Platform.OS !== 'web') return;
    const splash = document.getElementById('bana-splash');
    if (!splash) return;
    splash.classList.add('hide');
    const timer = setTimeout(() => splash.remove(), 400);
    return () => clearTimeout(timer);
  }, [ready]);

  // Wait for the brand font so text never flashes in the system font; if it fails, fall back rather than block.
  if (!ready) {
    return null;
  }

  return (
    <>
      <Stack screenOptions={{ headerShown: false }}>
        <Stack.Screen name="(tabs)" />
        <Stack.Screen name="addresses" />
        <Stack.Screen name="checkout" />
        <Stack.Screen name="prescriptions" />
        <Stack.Screen name="notifications" />
        <Stack.Screen name="chat" />
        <Stack.Screen name="order/[number]" />
        <Stack.Screen name="page/[key]" />
        <Stack.Screen name="delete-account" />
      </Stack>
      <StatusBar style="dark" />
    </>
  );
}
