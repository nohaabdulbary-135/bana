import { Platform } from 'react-native';

/**
 * The last public answers (home, product lists, product pages), so a screen opens with what is already known and
 * refreshes quietly behind it. Never put anything about a customer here.
 */
const known = new Map<string, unknown>();
const MAX = 60;

export const recall = <T>(key: string) => known.get(key) as T | undefined;

export function remember<T>(key: string, value: T): T {
  known.delete(key);
  known.set(key, value);
  if (known.size > MAX) known.delete(known.keys().next().value as string);
  return value;
}

// On the web the home also survives until the next visit. The key carries the build's file name, so an answer saved
// by an older version of the app is never read by a newer one.
const PREFIX = 'bana.saved.';
const MAX_AGE_MS = 24 * 60 * 60 * 1000;
const build = Platform.OS === 'web' ? (document.querySelector<HTMLScriptElement>('script[src*="entry-"]')?.src.split('/').pop() ?? null) : null;

export function saveForNextVisit(key: string, value: unknown) {
  if (!build) return;
  try {
    for (const old of Object.keys(localStorage)) if (old.startsWith(PREFIX) && !old.endsWith(build)) localStorage.removeItem(old);
    localStorage.setItem(`${PREFIX}${key}.${build}`, JSON.stringify({ at: Date.now(), value }));
  } catch {
    // Storage full or blocked: the next visit just loads as usual.
  }
}

export function recallLastVisit<T>(key: string): T | undefined {
  if (!build) return undefined;
  try {
    const saved = JSON.parse(localStorage.getItem(`${PREFIX}${key}.${build}`) ?? 'null') as { at: number; value: T } | null;
    return saved && Date.now() - saved.at < MAX_AGE_MS ? saved.value : undefined;
  } catch {
    return undefined;
  }
}
