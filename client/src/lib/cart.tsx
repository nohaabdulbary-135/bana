import { useSyncExternalStore } from 'react';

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
    /** 'manual' keeps the prescription here, in memory only; 'later' = the optician follows up. */
    rx: { mode: 'manual'; prescription: Prescription } | { mode: 'later' } | { mode: 'saved'; prescriptionId: number; label: string } | null;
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

// shortcut: in-memory cart, persist (without the prescription) once storage/auth land.
// A module store instead of a context provider: product and lens screens live outside the tabs navigator.
let lines: CartLine[] = [];
const listeners = new Set<() => void>();
const emit = (next: CartLine[]) => {
  lines = next;
  listeners.forEach((l) => l());
};
const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};

export const cart = {
  add: (line: Omit<CartLine, 'id' | 'quantity'>, quantity = 1) => emit([...lines, { ...line, id: `${Date.now()}-${lines.length}`, quantity }]),
  clear: () => emit([]),
  remove: (id: string) => emit(lines.filter((l) => l.id !== id)),
  setQuantity: (id: string, quantity: number) => emit(lines.map((l) => (l.id === id ? { ...l, quantity: Math.min(Math.max(quantity, 1), 10) } : l))),
};

export function useCart(): CartLine[] {
  return useSyncExternalStore(subscribe, () => lines, () => lines);
}
