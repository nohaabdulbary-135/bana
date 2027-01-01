import type { CartLine } from './cart';

// On the web the cart survives a refresh. Anything carrying medical data (typed powers, a prescription, a
// corrective lens) is never written to the browser: those lines last only as long as the page.
const KEY = 'bana.cart';
const isMedical = (l: CartLine) => l.lens?.rx?.mode === 'manual' || l.prescriptionId !== undefined || l.eye !== undefined;

export function loadCart(): unknown {
  try {
    return JSON.parse(globalThis.localStorage?.getItem(KEY) ?? '[]');
  } catch {
    return [];
  }
}

export function saveCart(lines: CartLine[]): void {
  try {
    globalThis.localStorage?.setItem(KEY, JSON.stringify(lines.filter((l) => !isMedical(l))));
  } catch {
    // Storage full or blocked: the cart still works for this visit.
  }
}
