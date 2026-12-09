import type { Currency } from './api';

const amountFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

/** Smallest-unit integer → "18,500 YER" (Western digits, SRS §9 / DESIGN.md). */
export function formatPrice(amount: number, currency: Currency): string {
  return `${amountFormat.format(amount / 10 ** currency.decimals)} ${currency.code}`;
}
