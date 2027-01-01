import * as SecureStore from 'expo-secure-store';
import { AppState } from 'react-native';

import type { CartLine } from './cart';

// On phones the whole cart is kept, because a line may carry a typed prescription it goes in the phone's encrypted
// store (Keychain / Keystore), never in a plain file. One value there should stay under 2 KB, so the text is split.
const KEY = 'bana.cart';
const PART = 600; // characters; Arabic letters take two bytes
const SAVE_AFTER_MS = 300;
// The iPhone Keychain outlives the app, so an old cart is not brought back after a long time.
const MAX_AGE_MS = 30 * 24 * 60 * 60 * 1000;

let written = 0;

export function loadCart(): unknown {
  try {
    written = Number(SecureStore.getItem(KEY)) || 0;
    if (written === 0) return [];
    const text = Array.from({ length: written }, (_, i) => SecureStore.getItem(`${KEY}.${i}`) ?? '').join('');
    const saved = JSON.parse(text) as { at: number; lines: unknown };
    return Date.now() - saved.at < MAX_AGE_MS ? saved.lines : [];
  } catch {
    return [];
  }
}

let waiting: CartLine[] | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;

function write() {
  clearTimeout(timer);
  if (!waiting) return;
  const lines = waiting;
  waiting = null;
  const text = lines.length > 0 ? JSON.stringify({ at: Date.now(), lines }) : '';
  const parts = Math.ceil(text.length / PART);
  try {
    for (let i = 0; i < parts; i++) SecureStore.setItem(`${KEY}.${i}`, text.slice(i * PART, (i + 1) * PART));
    SecureStore.setItem(KEY, String(parts));
    for (let i = parts; i < written; i++) void SecureStore.deleteItemAsync(`${KEY}.${i}`).catch(() => undefined);
    written = parts;
  } catch {
    // The cart still works until the app closes.
  }
}

/** Written a moment later, so quick taps on the quantity make one write; at once when the app leaves the screen. */
export function saveCart(lines: CartLine[]): void {
  waiting = lines;
  clearTimeout(timer);
  timer = setTimeout(write, SAVE_AFTER_MS);
}
AppState.addEventListener('change', (state) => {
  if (state !== 'active') write();
});
