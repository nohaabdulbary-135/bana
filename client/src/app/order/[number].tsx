import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, Alert, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import OrderLines from '@/components/OrderSummary';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { cancelOrder, getOrder, type Order } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

export default function OrderScreen() {
  const { t } = useTranslation();
  const { number, placed } = useLocalSearchParams<{ number: string; placed?: string }>();
  const { status } = useAuth();
  const [order, setOrder] = useState<Order | null>(null);
  const [failed, setFailed] = useState(false);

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

  useEffect(() => {
    if (status === 'signedIn') void load();
  }, [status, load]);

  const doCancel = () => void cancelOrder(number).then(setOrder, () => setFailed(true));
  const cancel = () => {
    if (Platform.OS === 'web') {
      if (globalThis.confirm?.(t('orders.cancelConfirm'))) doCancel();
      return;
    }
    Alert.alert(t('orders.cancelConfirm'), undefined, [
      { text: t('orders.keep'), style: 'cancel' },
      { text: t('orders.cancel'), style: 'destructive', onPress: doCancel },
    ]);
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.column}>
          <BackButton fallback="/orders" />
          {placed ? (
            <View style={styles.success}>
              <Text style={styles.title}>{t('checkout.placed')}</Text>
              <Text style={styles.muted}>{t('checkout.placedHint', { number })}</Text>
            </View>
          ) : null}
          {failed ? <Text style={styles.error}>{t('orders.error')}</Text> : !order ? <ActivityIndicator color={colors.navy} /> : (
            <>
              <View style={styles.head}>
                <Text style={styles.title}>{t('orders.number', { number: order.number })}</Text>
                <Text style={styles.badge}>{order.status_label}</Text>
              </View>
              <Text style={styles.muted}>
                {order.fulfillment === 'delivery'
                  ? `${t('orders.delivery')}: ${[order.address?.city, order.address?.district, order.address?.street].filter(Boolean).join('، ')}`
                  : `${t('orders.pickupAt')}: ${[order.branch.name, order.branch.city].filter(Boolean).join('، ')}`}
              </Text>
              <OrderLines order={order} />
              {order.can_cancel ? <Button variant="secondary" label={t('orders.cancel')} onPress={cancel} /> : null}
            </>
          )}
          {placed ? <Button label={t('orders.browse')} onPress={() => router.replace('/store')} /> : null}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 14 },
  title: { fontSize: 20, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 15, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  success: { gap: 4, padding: 16, borderRadius: 12, backgroundColor: 'rgba(75,195,198,0.15)' },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  badge: { fontSize: 13, color: colors.navy, backgroundColor: 'rgba(75,195,198,0.15)', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, overflow: 'hidden' },
});
