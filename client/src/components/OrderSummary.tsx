import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { KindIcon, LensTypeIcon } from '@/components/icons';
import { FadeInUp, stagger } from '@/components/motion';
import Text from '@/components/Text';
import type { Order } from '@/lib/api';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

/**
 * Lines and totals of an order. `part` lets the desktop order screen put the lines in the main column
 * and the totals in the side summary.
 */
export default function OrderLines({ order, part = 'all' }: { order: Order; part?: 'all' | 'items' | 'totals' }) {
  const { t } = useTranslation();
  return (
    <View style={styles.wrap}>
      {part !== 'totals'
        ? order.items.map((item, i) => (
            <FadeInUp key={i} delay={stagger(i, 60)} style={[styles.line, i > 0 && styles.lineDivider]}>
              <View style={styles.thumb}>
                <KindIcon kind={item.kind ?? 'frame'} size={44} />
                {item.quantity > 1 ? <Text style={styles.qty}>×{item.quantity}</Text> : null}
              </View>
              <View style={styles.info}>
                {item.brand_name ? <Text style={styles.brand}>{item.brand_name}</Text> : null}
                <Text style={styles.name}>{item.product_name}</Text>
                <Text style={styles.muted}>{item.color_name}</Text>
                {(item.kind ?? 'frame') === 'frame' && (
                  <View style={styles.inline}>
                    <LensTypeIcon icon={item.lens_name ? 'single' : 'none'} size={16} />
                    <Text style={styles.muted}>{item.lens_name ? [item.lens_name, ...item.addons.map((a) => a.name)].join(' + ') : t('orders.frameOnly')}</Text>
                  </View>
                )}
                {item.rx_mode === 'later' ? <Text style={styles.muted}>{t('orders.rxLater')}</Text> : null}
                {item.rx_mode === 'manual' ? <Text style={styles.muted}>{t('orders.rxManual')}</Text> : null}
              </View>
              <Text style={styles.price}>{formatPrice((item.frame_price + item.lens_price + item.addons_price) * item.quantity, order.currency)}</Text>
            </FadeInUp>
          ))
        : null}
      {part !== 'items' ? (
        <View style={[styles.totals, part === 'all' && styles.totalsDivider]}>
          {order.discount_amount > 0 || order.fulfillment === 'delivery' ? (
            <>
              <View style={styles.totalRow}>
                <Text style={styles.muted}>{t('orders.subtotal')}</Text>
                <Text style={styles.name}>{formatPrice(order.subtotal, order.currency)}</Text>
              </View>
              {order.discount_amount > 0 ? (
                <View style={styles.totalRow}>
                  <Text style={styles.muted}>{t('orders.discount', { code: order.coupon_code })}</Text>
                  <Text style={styles.name}>{formatPrice(-order.discount_amount, order.currency)}</Text>
                </View>
              ) : null}
              {order.fulfillment === 'delivery' ? (
                <View style={styles.totalRow}>
                  <Text style={styles.muted}>{t('orders.deliveryFee')}</Text>
                  <Text style={styles.name}>{order.delivery_fee > 0 ? formatPrice(order.delivery_fee, order.currency) : t('orders.free')}</Text>
                </View>
              ) : null}
            </>
          ) : null}
          <View style={styles.totalRow}>
            <Text style={styles.totalLabel}>{t('orders.total')}</Text>
            <Text style={styles.total}>{formatPrice(order.total, order.currency)}</Text>
          </View>
          {order.deposit_amount > order.paid_amount ? (
            <View style={styles.totalRow}>
              <Text style={styles.muted}>{t('orders.deposit')}</Text>
              <Text style={styles.name}>{formatPrice(order.deposit_amount, order.currency)}</Text>
            </View>
          ) : null}
          {order.paid_amount > 0 ? (
            <>
              <View style={styles.totalRow}>
                <Text style={styles.muted}>{t('orders.paid')}</Text>
                <Text style={styles.name}>{formatPrice(order.paid_amount, order.currency)}</Text>
              </View>
              {order.status !== 'cancelled' ? (
                <View style={styles.totalRow}>
                  <Text style={styles.muted}>{t('orders.remaining')}</Text>
                  <Text style={styles.name}>{order.remaining_amount > 0 ? formatPrice(order.remaining_amount, order.currency) : t('orders.fullyPaid')}</Text>
                </View>
              ) : null}
            </>
          ) : null}
          {order.is_estimated ? <Text style={styles.muted}>{t('orders.estimated')}</Text> : null}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 10 },
  line: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  lineDivider: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10 },
  thumb: { width: 72, height: 56, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  qty: { position: 'absolute', bottom: 2, fontSize: 11, fontWeight: '700', color: colors.navy },
  info: { flex: 1, gap: 2 },
  inline: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  // Latin brand names would otherwise align to the left inside the RTL line.
  brand: { fontSize: 11, fontWeight: '600', color: colors.muted, writingDirection: 'rtl' },
  name: { fontSize: 15, fontWeight: '600', color: colors.foreground },
  muted: { fontSize: 13, color: colors.muted, flexShrink: 1 },
  price: { fontSize: 14, fontWeight: '700', color: colors.navy },
  totals: { gap: 6 },
  totalsDivider: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10 },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  totalLabel: { fontSize: 15, fontWeight: '700', color: colors.navy },
  total: { fontSize: 18, fontWeight: '700', color: colors.navy },
});
