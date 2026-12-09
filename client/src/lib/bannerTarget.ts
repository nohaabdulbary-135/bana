import { router } from 'expo-router';

import type { BannerTarget } from './api';

/** Opens what the home offer points to; the store receives the filter as route params. */
export function openBannerTarget(target: BannerTarget) {
  switch (target.type) {
    case 'sale':
      return router.navigate({ pathname: '/store', params: { sale: '1' } });
    case 'category':
      return router.navigate({ pathname: '/store', params: { category: target.value ?? '' } });
    case 'brand':
      return router.navigate({ pathname: '/store', params: { brand: target.value ?? '' } });
    case 'product':
      return target.value ? router.push({ pathname: '/product/[slug]', params: { slug: target.value } }) : router.navigate('/store');
    default:
      return router.navigate('/store');
  }
}
