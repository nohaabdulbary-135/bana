import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { CalendarIcon, ChevronForwardIcon, KindIcon } from '@/components/icons';
import { FadeInUp, FocusFade, PressableScale, Skeleton, stagger } from '@/components/motion';
import { OrderStatusChip } from '@/components/OrderStatus';
import ScreenHeader from '@/components/ScreenHeader';
import StateView from '@/components/StateView';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { useRefresh } from '@/hooks/useRefresh';
import { getOrders, type Order } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { formatDate } from '@/lib/date';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

const MAX_THUMBS = 4;

export default function OrdersScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  const [orders, setOrders] = useState<Order[] | null>(null);
  const [failed, setFailed] = useState(false);

  const load = useCallback(async () => {
    if (status !== 'signedIn') return;
    await getOrders().then(
      (list) => {
        setOrders(list);
        setFailed(false);
      },
      () => setFailed(true),
    );
  }, [status]);
  const refreshControl = useRefresh(load);

  // Reload every time the tab is shown, so a status change made by staff appears without restarting the app.
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  const retry = () => {
    setFailed(false);
    setOrders(null);
    void load();
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <FocusFade>
        <ScrollView refreshControl={refreshControl} contentContainerStyle={[styles.content, breakpoint !== 'phone' && styles.contentWide]}>
          <View style={styles.inner}>
            <ScreenHeader title={t('orders.title')} />
            {status === 'signedOut' ? (
              <StateView title={t('orders.loginNeeded')} action={{ label: t('checkout.login'), onPress: () => router.navigate({ pathname: '/account', params: { next: '/orders' } }) }} />
            ) : failed && orders === null ? (
              <StateView title={t('orders.error')} hint={t('common.loadError')} action={{ label: t('common.retry'), onPress: retry }} />
            ) : orders === null ? (
              <View style={[styles.list, desktop && styles.grid]}>
                {[0, 1, 2].map((i) => (
                  <Skeleton key={i} style={[styles.skeleton, desktop && styles.cell]} />
                ))}
              </View>
            ) : orders.length === 0 ? (
              <StateView title={t('orders.empty')} hint={t('orders.emptyHint')} action={{ label: t('orders.browse'), onPress: () => router.navigate('/store') }} />
            ) : (
              <View style={[styles.list, desktop && styles.grid]}>
                {orders.map((order, i) => (
                  <FadeInUp key={order.number} delay={stagger(i, 60)} style={desktop ? styles.cell : undefined}>
                    <OrderCard order={order} />
                  </FadeInUp>
                ))}
              </View>
            )}
          </View>
        </ScrollView>
      </FocusFade>
    </SafeAreaView>
  );
}

function OrderCard({ order }: { order: Order }) {
  const { t } = useTranslation();
  const count = order.items.reduce((n, item) => n + item.quantity, 0);
  const extra = order.items.length - MAX_THUMBS;
  return (
    <PressableScale style={styles.card} onPress={() => router.push({ pathname: '/order/[number]', params: { number: order.number } })} accessibilityRole="button">
      <View style={styles.head}>
        <Text style={styles.number}>{t('orders.number', { number: `⁦${order.number}⁩` })}</Text>
        <OrderStatusChip status={order.status} label={order.status_label} />
      </View>
      <View style={styles.thumbs}>
        {order.items.slice(0, MAX_THUMBS).map((item, i) => (
          <View key={i} style={styles.thumb} accessibilityLabel={item.product_name}>
            <KindIcon kind={item.kind ?? 'frame'} size={40} />
          </View>
        ))}
        {extra > 0 ? (
          <View style={[styles.thumb, styles.more]}>
            <Text style={styles.moreText}>{t('orders.moreItems', { count: extra })}</Text>
          </View>
        ) : null}
        <View style={styles.flex}>
          <Text style={styles.names} numberOfLines={2}>
            {order.items.map((item) => item.product_name).join('، ')}
          </Text>
        </View>
      </View>
      <View style={styles.foot}>
        <View style={styles.meta}>
          <CalendarIcon size={16} color={colors.muted} />
          <Text style={styles.small}>{formatDate(order.created_at)}</Text>
          <Text style={styles.small}>·</Text>
          <Text style={styles.small}>{t('orders.items', { count })}</Text>
        </View>
        <View style={styles.meta}>
          <Text style={styles.total}>{formatPrice(order.total, order.currency)}</Text>
          <ChevronForwardIcon size={18} color={colors.muted} />
        </View>
      </View>
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  // Bottom room so the floating bana bot never covers the last card on phones.
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 120 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24, paddingBottom: 48 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', gap: 12 },
  list: { gap: 12 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16 },
  cell: { width: '48.9%' },
  skeleton: { height: 168, borderRadius: 16 },
  card: { gap: 12, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  number: { fontSize: 16, fontWeight: '700', color: colors.navy },
  thumbs: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  thumb: { width: 56, height: 44, borderRadius: 10, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  more: { borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  moreText: { fontSize: 13, fontWeight: '700', color: colors.navy },
  names: { fontSize: 13, color: colors.foreground },
  foot: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10 },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  small: { fontSize: 13, color: colors.muted },
  total: { fontSize: 16, fontWeight: '700', color: colors.navy },
});
