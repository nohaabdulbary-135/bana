import type { Currency } from './api';

const amountFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

/**
 * Smallest-unit integer → "18,500 YER" (Western digits, SRS §9 / DESIGN.md).
 * Wrapped in an LTR isolate so it keeps its order inside Arabic text ("يبدأ من 18,500 YER").
 */
export function formatPrice(amount: number, currency: Currency): string {
  return `⁦${amountFormat.format(amount / 10 ** currency.decimals)} ${currency.code}⁩`;
}
