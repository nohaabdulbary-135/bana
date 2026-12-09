import type { EyePower, LensType } from './api';

/**
 * Live client-side lens price estimate: the band that holds the worse eye's |SPH| and |CYL| (null bound = open).
 * Only a preview; the quote endpoint is the price source of truth. Null when no band covers the power.
 */
export function estimateLensPrice(type: LensType, right: EyePower, left: EyePower): number | null {
  const sph = Math.max(Math.abs(right.sph), Math.abs(left.sph));
  const cyl = Math.max(Math.abs(right.cyl), Math.abs(left.cyl));
  const within = (v: number, min: number | null, max: number | null) => (min === null || v >= min) && (max === null || v <= max);
  const band = type.prices.find((p) => within(sph, p.sph_min, p.sph_max) && within(cyl, p.cyl_min, p.cyl_max));
  return band ? band.price : null;
}

if (__DEV__) {
  const t = {
    prices: [
      { sph_min: 0, sph_max: 4, cyl_min: 0, cyl_max: 2, price: 100 },
      { sph_min: 4.25, sph_max: null, cyl_min: null, cyl_max: null, price: 200 },
    ],
  } as LensType;
  console.assert(estimateLensPrice(t, { sph: -3.5, cyl: -1 }, { sph: 2, cyl: 0 }) === 100, 'lens band: worse eye in first band');
  console.assert(estimateLensPrice(t, { sph: 1, cyl: 0 }, { sph: -6, cyl: -3 }) === 200, 'lens band: open bounds');
  console.assert(estimateLensPrice(t, { sph: 1, cyl: -3 }, { sph: 1, cyl: 0 }) === null, 'lens band: no match');
}

/** "+1.25" / "-0.50" / "0.00" — optical notation, always two decimals and a sign. */
export const formatPower = (v: number) => `${v > 0 ? '+' : ''}${v.toFixed(2)}`;
