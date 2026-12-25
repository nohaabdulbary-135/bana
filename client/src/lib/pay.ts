import { openAuthSessionAsync } from 'expo-web-browser';
import { Platform } from 'react-native';

import { startPayment, type PaymentMethod } from './api';

/** Apple Pay works only on Apple devices: in the iPhone app, or in Safari on the web. */
const applePay = () => Platform.OS === 'ios' || (Platform.OS === 'web' && 'ApplePaySession' in globalThis);

export const usableHere = (method: PaymentMethod) => method.key !== 'apple_pay' || applePay();

/**
 * Opens the secure payment page. On the web this page is left and the customer comes back to the order with `paid=1`
 * ('leaving'); in the app a browser sheet opens over it and this resolves when it closes ('closed').
 * Neither says whether the money was paid: ask the server (checkPayment). 'none' means nothing was due.
 */
export async function openPayment(number: string, method: string): Promise<'leaving' | 'closed' | 'none'> {
  const native = Platform.OS !== 'web';
  const { url } = await startPayment(number, method, native);
  if (!url) return 'none';
  if (!native) {
    globalThis.location.assign(url);
    return 'leaving';
  }
  await openAuthSessionAsync(url, 'bana://');
  return 'closed';
}
