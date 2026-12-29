import { Rubik_400Regular, Rubik_500Medium, Rubik_600SemiBold, Rubik_700Bold, useFonts } from '@expo-google-fonts/rubik';

/** True once the brand font is loaded, or failed: the app then falls back to the system font rather than block. */
export function useBrandFont(): boolean {
  const [loaded, error] = useFonts({ Rubik_400Regular, Rubik_500Medium, Rubik_600SemiBold, Rubik_700Bold });
  return loaded || !!error;
}
