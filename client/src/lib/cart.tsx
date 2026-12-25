import { useSyncExternalStore } from 'react';
import { Platform } from 'react-native';

import type { Currency, EyePower, LensIcon, ProductKind } from './api';

export type Prescription = {
  right: EyePower & { axis: number | null; add: number | null };
  left: EyePower & { axis: number | null; add: number | null };
  pd: number;
};

export type CartLine = {
  id: string;
  product: { slug: string; name: string; brand: string };
  variant: { id: number; color_name: string; color_hex: string; image_url: string | null };
  /** Unset = a frame. */
  kind?: ProductKind;
  eye?: 'right' | 'left';
  prescriptionId?: number;
  /** null = frame only (no lens type configured in the store), or not a frame. */
  lens: {
    typeId: number;
    typeName: string;
    icon: LensIcon | null;
    addons: { id: number; name: string }[];
    /** 'manual' keeps the prescription here, in memory only, once the customer agreed to it being stored with the order; 'later' = the optician follows up. */
    rx: { mode: 'manual'; prescription: Prescription; consent: true } | { mode: 'later' } | { mode: 'saved'; prescriptionId: number; label: string } | null;
  } | null;
  framePrice: number;
  lensPrice: number;
  addonsPrice: number;
  /** True when the lens price is a "from" price (prescription sent later). */
  estimated: boolean;
  quantity: number;
  currency: Currency;
};

export const lineUnitTotal = (l: CartLine) => l.framePrice + l.lensPrice + l.addonsPrice;

// A module store instead of a context provider: product and lens screens live outside the tabs navigator.
// On the web the cart survives a refresh. Anything carrying medical data (typed powers, a prescription, a
// corrective lens) is never written to the browser: those lines last only as long as the page.
// shortcut: native keeps the cart in memory only; add a storage module if customers lose carts on phones.
const KEY = 'bana.cart';
const web = Platform.OS === 'web';
const isMedical = (l: CartLine) => l.lens?.rx?.mode === 'manual' || l.prescriptionId !== undefined || l.eye !== undefined;

function restore(): CartLine[] {
  if (!web) return [];
  try {
    const saved: unknown = JSON.parse(globalThis.localStorage?.getItem(KEY) ?? '[]');
    return Array.isArray(saved) ? (saved as CartLine[]).filter((l) => l?.id && l.product && l.variant && l.currency) : [];
  } catch {
    return [];
  }
}

let lines: CartLine[] = restore();
const listeners = new Set<() => void>();
const emit = (next: CartLine[]) => {
  lines = next;
  if (web) {
    try {
      globalThis.localStorage?.setItem(KEY, JSON.stringify(next.filter((l) => !isMedical(l))));
    } catch {
      // Storage full or blocked: the cart still works for this visit.
    }
  }
  listeners.forEach((l) => l());
};
const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};

// The server's cap per line; what can really be ordered is whatever the stock covers.
export const MAX_QUANTITY = 999;
const clamp = (quantity: number) => Math.min(Math.max(quantity, 1), MAX_QUANTITY);
/** Two lines are one when everything chosen about them matches. */
const sameChoice = (l: CartLine) => JSON.stringify([l.variant.id, l.eye ?? null, l.prescriptionId ?? null, l.lens, l.framePrice, l.lensPrice, l.addonsPrice, l.estimated]);

export const cart = {
  add: (line: Omit<CartLine, 'id' | 'quantity'>, quantity = 1) => {
    const id = `${Date.now()}-${lines.length}`;
    const added: CartLine = { ...line, id, quantity };
    const existing = lines.find((l) => sameChoice(l) === sameChoice(added));
    emit(existing ? lines.map((l) => (l === existing ? { ...l, quantity: clamp(l.quantity + quantity) } : l)) : [...lines, added]);
  },
  clear: () => emit([]),
  /** Today's server prices, in the order of `ids`. True when any line changed. */
  reprice: (ids: string[], prices: { frame_price: number; lens_price: number; addons_price: number }[]) => {
    let changed = false;
    const next = lines.map((l) => {
      const p = prices[ids.indexOf(l.id)];
      if (!p || (p.frame_price === l.framePrice && p.lens_price === l.lensPrice && p.addons_price === l.addonsPrice)) return l;
      changed = true;
      return { ...l, framePrice: p.frame_price, lensPrice: p.lens_price, addonsPrice: p.addons_price };
    });
    if (changed) emit(next);
    return changed;
  },
  remove: (id: string) => emit(lines.filter((l) => l.id !== id)),
  setQuantity: (id: string, quantity: number) => emit(lines.map((l) => (l.id === id ? { ...l, quantity: clamp(quantity) } : l))),
};

export function useCart(): CartLine[] {
  return useSyncExternalStore(subscribe, () => lines, () => lines);
}
