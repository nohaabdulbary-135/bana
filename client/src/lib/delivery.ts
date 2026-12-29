import type { DeliveryRules } from './api';

/** What a delivery costs, by the server's own rule; `amount` is the cart after any coupon. */
export const deliveryFee = (rules: DeliveryRules, amount: number) => (rules.free_from !== null && amount >= rules.free_from ? 0 : rules.fee);
