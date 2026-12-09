import { router } from 'expo-router';
import { useEffect, useSyncExternalStore } from 'react';

import { addFavorite, getFavorites, removeFavorite } from './api';
import { useAuth } from './auth';

/** Product ids the signed-in customer marked as favorite; kept in memory and mirrored to the server. */
let ids: ReadonlySet<number> = new Set();
let loadedFor: number | null = null;
const listeners = new Set<() => void>();
const emit = (next: ReadonlySet<number>) => {
  ids = next;
  listeners.forEach((l) => l());
};

export const favorites = {
  /** Load once per customer (the favorites tab and hearts call this when the customer is known). */
  async sync(customerId: number | null) {
    if (customerId === loadedFor) return;
    loadedFor = customerId;
    if (customerId === null) return emit(new Set());
    try {
      emit(new Set((await getFavorites()).map((p) => p.id)));
    } catch {
      loadedFor = null;
    }
  },
  /** Optimistic toggle; a failed request puts the heart back. Signed-out customers are sent to sign in first. */
  async toggle(productId: number, signedIn: boolean) {
    if (!signedIn) return router.push('/account');
    const was = ids.has(productId);
    const next = new Set(ids);
    if (was) next.delete(productId);
    else next.add(productId);
    emit(next);
    try {
      await (was ? removeFavorite(productId) : addFavorite(productId));
    } catch {
      const undo = new Set(ids);
      if (was) undo.add(productId);
      else undo.delete(productId);
      emit(undo);
    }
  },
};

const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};

export function useFavorites() {
  const { status, customer } = useAuth();
  const set = useSyncExternalStore(subscribe, () => ids, () => ids);
  const customerId = customer?.id ?? null;
  // Loaded for the signed-in customer; signing out clears them.
  useEffect(() => {
    if (status === 'signedIn' && customerId !== null) void favorites.sync(customerId);
    else if (status === 'signedOut') void favorites.sync(null);
  }, [status, customerId]);
  return { ids: set, signedIn: status === 'signedIn' };
}
