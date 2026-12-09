import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import Text from '@/components/Text';
import type { Order } from '@/lib/api';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

/** Totals and lines of an order, shared by the list card and the detail screen. */
export default function OrderLines({ order }: { order: Order }) {
  const { t } = useTranslation();
  return (
    <View style={styles.wrap}>
      {order.items.map((item, i) => (
        <View key={i} style={styles.line}>
          <Text style={styles.name}>
            {item.product_name} - {item.color_name} × {item.quantity}
          </Text>
          <Text style={styles.muted}>
            {item.lens_name ? [item.lens_name, ...item.addons.map((a) => a.name)].join(' + ') : t('orders.frameOnly')}
          </Text>
          {item.rx_mode === 'later' ? <Text style={styles.muted}>{t('orders.rxLater')}</Text> : null}
          {item.rx_mode === 'manual' ? <Text style={styles.muted}>{t('orders.rxManual')}</Text> : null}
        </View>
      ))}
      <View style={styles.total}>
        <Text style={styles.name}>{t('orders.total')}</Text>
        <Text style={styles.name}>{formatPrice(order.subtotal, order.currency)}</Text>
      </View>
      {order.is_estimated ? <Text style={styles.muted}>{t('orders.estimated')}</Text> : null}
      {order.deposit_amount > 0 ? (
        <Text style={styles.muted}>
          {t('orders.deposit')}: {formatPrice(order.deposit_amount, order.currency)}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 8 },
  line: { gap: 2 },
  name: { fontSize: 15, fontWeight: '500', color: colors.foreground, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
  total: { flexDirection: 'row', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8 },
});
