import * as SecureStore from 'expo-secure-store';
import { useSyncExternalStore } from 'react';
import { Platform } from 'react-native';

import { getMe, logoutRequest, setTokenProvider, setUnauthorizedHandler, type Customer } from './api';
import { cart } from './cart';
import { registerPush, unregisterPush } from './push';

const KEY = 'bana.customer.token';

type State = { status: 'loading' | 'signedOut' | 'signedIn'; token: string | null; customer: Customer | null };

// The token is a credential: Keychain/Keystore on devices; the web has no secure store, so localStorage there.
const storage = {
  get: async () => (Platform.OS === 'web' ? globalThis.localStorage?.getItem(KEY) ?? null : SecureStore.getItemAsync(KEY)),
  set: async (value: string) => (Platform.OS === 'web' ? void globalThis.localStorage?.setItem(KEY, value) : SecureStore.setItemAsync(KEY, value)),
  clear: async () => (Platform.OS === 'web' ? void globalThis.localStorage?.removeItem(KEY) : SecureStore.deleteItemAsync(KEY)),
};

let state: State = { status: 'loading', token: null, customer: null };
const listeners = new Set<() => void>();
const emit = (next: State) => {
  state = next;
  listeners.forEach((l) => l());
};
setTokenProvider(() => state.token);
// Any request rejected with 401 ends the session once; a stale request carrying an older token is ignored.
setUnauthorizedHandler((token) => {
  if (state.token === token) void auth.clear();
});

export const auth = {
  /** Restore the saved session on app start; a rejected token (401) signs out via the handler above, a network error keeps the token. */
  async restore() {
    const token = await storage.get().catch(() => null);
    if (!token) return emit({ status: 'signedOut', token: null, customer: null });
    emit({ status: 'signedIn', token, customer: null });
    const customer = await getMe().catch(() => null);
    // A device that already allowed notifications stays registered; asking happens elsewhere.
    if (customer) void registerPush(false);
    if (customer && state.token === token) emit({ status: 'signedIn', token, customer });
  },
  async signIn(token: string, customer: Customer) {
    await storage.set(token);
    emit({ status: 'signedIn', token, customer });
    void registerPush(false);
  },
  setCustomer: (customer: Customer) => emit({ ...state, customer }),
  async signOut() {
    // In order (the logout revokes the token the push delete needs); a slow network must not keep the customer from signing out.
    const requests = unregisterPush().then(() => logoutRequest().catch(() => undefined));
    await Promise.race([requests, new Promise((done) => setTimeout(done, 3000))]);
    // Only a chosen sign-out empties the cart: an expired session (401) keeps it for the next sign-in.
    cart.clear();
    await auth.clear();
  },
  async clear() {
    // Signed out first, so concurrent 401s see no token and don't clear twice.
    emit({ status: 'signedOut', token: null, customer: null });
    await storage.clear().catch(() => undefined);
  },
};

const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};

export function useAuth(): State {
  return useSyncExternalStore(subscribe, () => state, () => state);
}
