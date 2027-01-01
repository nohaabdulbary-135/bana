import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert, Platform, ScrollView, StyleSheet, View, type ViewStyle } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { CartSuccess } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import { CalendarIcon, ShopFrontIcon, TruckIcon } from '@/components/icons';
import { FadeInUp, Skeleton } from '@/components/motion';
import { OrderStatusChip, OrderTimeline } from '@/components/OrderStatus';
import OrderLines from '@/components/OrderSummary';
import PayCard from '@/components/PayCard';
import ScreenHeader from '@/components/ScreenHeader';
import StateView from '@/components/StateView';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { useRefresh } from '@/hooks/useRefresh';
import { cancelOrder, getOrder, type Order } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { formatDate } from '@/lib/date';
import { registerPush } from '@/lib/push';
import { colors } from '@/theme/colors';

// The web summary column stays in view while the items scroll (react-native-web passes `sticky` through).
const sticky = (Platform.OS === 'web' ? { position: 'sticky', top: 16 } : {}) as ViewStyle;

export default function OrderScreen() {
  const { t } = useTranslation();
  const { number, placed, pay, paid } = useLocalSearchParams<{ number: string; placed?: string; pay?: string; paid?: string }>();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const [order, setOrder] = useState<Order | null>(null);
  const [failed, setFailed] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  // A failed cancel keeps the order on screen; only this line explains what happened.
  const [cancelError, setCancelError] = useState(false);

  const load = useCallback(
    () =>
      getOrder(number).then(
        (o) => {
          setOrder(o);
          setFailed(false);
        },
        () => setFailed(true),
      ),
    [number],
  );
  const refreshControl = useRefresh(load);

  // Right after ordering is when the question about notifications makes sense.
  useEffect(() => {
    if (placed) void registerPush(true);
  }, [placed]);

  useEffect(() => {
    if (status === 'signedIn') void load();
    if (status === 'signedOut') router.replace({ pathname: '/account', params: { next: `/order/${number}` } });
  }, [status, load, number]);

  const doCancel = () => {
    setCancelling(true);
    setCancelError(false);
    void cancelOrder(number)
      .then(setOrder, () => setCancelError(true))
      .finally(() => setCancelling(false));
  };
  const cancel = () => {
    const refund = order && order.paid_amount > 0 ? t('orders.cancelRefund') : undefined;
    if (Platform.OS === 'web') {
      if (globalThis.confirm?.([t('orders.cancelConfirm'), refund].filter(Boolean).join('\n'))) doCancel();
      return;
    }
    Alert.alert(t('orders.cancelConfirm'), refund, [
      { text: t('orders.keep'), style: 'cancel' },
      { text: t('orders.cancel'), style: 'destructive', onPress: doCancel },
    ]);
  };

  const retry = () => {
    setFailed(false);
    void load();
  };

  const success = placed ? (
    <FadeInUp fromScale={0.96} style={styles.success}>
      <CartSuccess size={desktop ? 120 : 96} />
      <View style={styles.flex}>
        <Text style={styles.successTitle}>{t('checkout.placed')}</Text>
        <Text style={styles.muted}>{t('checkout.placedHint', { number: `⁦${number}⁩` })}</Text>
      </View>
    </FadeInUp>
  ) : null;

  let body;
  if (failed && !order) {
    body = <StateView title={t('orders.error')} hint={t('common.loadError')} action={{ label: t('common.retry'), onPress: retry }} />;
  } else if (!order) {
    body = (
      <View style={[styles.gap, desktop && styles.desktopRow]}>
        <View style={[styles.gap, styles.flex]}>
          <Skeleton style={styles.skeletonTall} />
          <Skeleton style={styles.skeletonTall} />
        </View>
        {desktop ? <Skeleton style={[styles.skeletonTall, styles.aside]} /> : null}
      </View>
    );
  } else {
    const where =
      order.fulfillment === 'delivery'
        ? [order.address?.label, order.address?.city, order.address?.district, order.address?.street].filter(Boolean).join('، ')
        : [order.branch.name, order.branch.city, order.branch.address].filter(Boolean).join('، ');

    const statusCard = (
      <FadeInUp delay={60} style={styles.card}>
        <View style={styles.cardHead}>
          <Text style={styles.cardTitle}>{t('orders.statusTitle')}</Text>
          <OrderStatusChip status={order.status} label={order.status_label} />
        </View>
        {order.status === 'cancelled' ? <Text style={styles.muted}>{t('orders.cancelled')}</Text> : <OrderTimeline status={order.status} />}
      </FadeInUp>
    );

    const itemsCard = (
      <FadeInUp delay={120} style={styles.card}>
        <Text style={styles.cardTitle}>{t('orders.itemsTitle')}</Text>
        <OrderLines order={order} part={desktop ? 'items' : 'all'} />
      </FadeInUp>
    );

    const details = (
      <View style={styles.details}>
        <View style={styles.detail}>
          <View style={styles.tile}>{order.fulfillment === 'delivery' ? <TruckIcon size={22} /> : <ShopFrontIcon size={22} />}</View>
          <View style={styles.flex}>
            <Text style={styles.small}>{t(order.fulfillment === 'delivery' ? 'orders.delivery' : 'orders.pickupAt')}</Text>
            <Text style={styles.detailText}>{where}</Text>
          </View>
        </View>
        <View style={styles.detail}>
          <View style={styles.tile}>
            <CalendarIcon size={22} />
          </View>
          <View style={styles.flex}>
            <Text style={styles.small}>{t('orders.placedOn')}</Text>
            <Text style={styles.detailText}>{formatDate(order.created_at)}</Text>
          </View>
        </View>
      </View>
    );

    const payCard = order.status === 'cancelled' ? null : <PayCard order={order} onOrder={setOrder} autoPay={pay} returned={Boolean(paid)} />;

    const actions = (
      <>
        {order.can_cancel ? (
          <Button variant="secondary" label={t('orders.cancel')} onPress={cancel} disabled={cancelling} style={styles.actionBtn} />
        ) : null}
        {cancelError ? (
          <FadeInUp distance={4} duration={200}>
            <Text style={styles.error}>{t('orders.cancelFailed')}</Text>
          </FadeInUp>
        ) : null}
        {placed ? <Button label={t('orders.browse')} onPress={() => router.replace('/store')} style={styles.actionBtn} /> : null}
      </>
    );

    body = desktop ? (
      <View style={styles.desktopRow}>
        <View style={[styles.gap, styles.flex]}>
          {statusCard}
          {itemsCard}
        </View>
        <FadeInUp axis="start" distance={24} delay={160} style={[styles.aside, sticky]}>
          <View style={styles.card}>
            <Text style={styles.cardTitle}>{t('orders.summary')}</Text>
            {details}
            <OrderLines order={order} part="totals" />
          </View>
          {payCard}
          {actions}
        </FadeInUp>
      </View>
    ) : (
      <View style={styles.gap}>
        {payCard}
        {statusCard}
        <FadeInUp delay={90} style={styles.card}>
          {details}
        </FadeInUp>
        {itemsCard}
        <FadeInUp delay={180} style={styles.gap}>
          {actions}
        </FadeInUp>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView refreshControl={refreshControl} contentContainerStyle={[styles.content, desktop && styles.contentWide]}>
        <View style={styles.inner}>
          <ScreenHeader title={t('orders.number', { number: `⁦${number}⁩` })} back="/orders" />
          {success}
          {body}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 40 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', gap: 14 },
  gap: { gap: 14 },
  muted: { fontSize: 14, color: colors.muted, lineHeight: 22 },
  small: { fontSize: 12, color: colors.muted },
  error: { fontSize: 14, color: colors.danger, textAlign: 'center' },
  success: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderRadius: 16, backgroundColor: 'rgba(75,195,198,0.12)' },
  successTitle: { fontSize: 18, fontWeight: '700', color: colors.navy },
  card: { gap: 14, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  cardHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  cardTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  details: { gap: 12 },
  detail: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  detailText: { fontSize: 14, color: colors.foreground },
  tile: { width: 44, height: 44, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  actionBtn: { alignSelf: 'stretch' },
  desktopRow: { flexDirection: 'row', gap: 28, alignItems: 'flex-start' },
  aside: { width: 380, gap: 12 },
  skeletonTall: { height: 180, borderRadius: 16 },
});
