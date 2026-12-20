import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { useEffect } from 'react';
import { Platform } from 'react-native';

import { deletePushToken, savePushToken, type AppNotification } from './api';
import { openNotification } from './openNotification';

Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

let token: string | null = null;

/** Needs a built app and an EAS project id; without them (Expo Go, no account yet) push is simply off. */
export async function registerPush(ask: boolean): Promise<'ok' | 'denied' | 'unavailable'> {
  const projectId: string | undefined = Constants.expoConfig?.extra?.eas?.projectId ?? Constants.easConfig?.projectId;
  if (!projectId) return 'unavailable';
  try {
    // Android 13 shows the permission question only once a channel exists.
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('default', { name: 'bana', importance: AndroidImportance.HIGH });
    let { granted } = await Notifications.getPermissionsAsync();
    if (!granted && ask) ({ granted } = await Notifications.requestPermissionsAsync());
    if (!granted) return 'denied';
    token = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
    await savePushToken(token, Platform.OS);
    return 'ok';
  } catch {
    return 'unavailable';
  }
}

/** Called while still signed in, so this phone stops receiving the account's notifications. */
export async function unregisterPush(): Promise<void> {
  if (token) await deletePushToken(token).catch(() => undefined);
}

/** `ready`: the screens are mounted. A cold-start tap arrives before them, and navigating then would be lost. */
export function usePushTaps(ready: boolean): void {
  const response = Notifications.useLastNotificationResponse();
  useEffect(() => {
    if (!response || !ready) return;
    openNotification(response.notification.request.content.data as AppNotification['data']);
    // Handled once: without this it would open again on the next start.
    Notifications.clearLastNotificationResponse();
  }, [response, ready]);
}
