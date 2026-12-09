import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import Button from '@/components/Button';
import { PressableScale } from '@/components/motion';
import OrderLines from '@/components/OrderSummary';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { getOrders, type Order } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

export default function OrdersScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const [orders, setOrders] = useState<Order[] | null>(null);
  const [failed, setFailed] = useState(false);

  // Reload every time the tab is shown, so a status change made by staff appears without restarting the app.
  useFocusEffect(
    useCallback(() => {
      if (status !== 'signedIn') return;
      void getOrders().then(
        (list) => {
          setOrders(list);
          setFailed(false);
        },
        () => setFailed(true),
      );
    }, [status]),
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.column}>
          <Text style={styles.title}>{t('orders.title')}</Text>
          {status === 'signedOut' ? (
            <>
              <Text style={styles.muted}>{t('orders.loginNeeded')}</Text>
              <Button label={t('checkout.login')} onPress={() => router.navigate('/account')} />
            </>
          ) : failed ? (
            <Text style={styles.error}>{t('orders.error')}</Text>
          ) : orders === null ? (
            <ActivityIndicator color={colors.navy} />
          ) : orders.length === 0 ? (
            <>
              <Text style={styles.muted}>{t('orders.empty')}</Text>
              <Button label={t('orders.browse')} onPress={() => router.navigate('/store')} />
            </>
          ) : (
            orders.map((order) => (
              <PressableScale key={order.number} style={styles.card} onPress={() => router.push({ pathname: '/order/[number]', params: { number: order.number } })} accessibilityRole="button">
                <View style={styles.head}>
                  <Text style={styles.cardTitle}>{t('orders.number', { number: order.number })}</Text>
                  <Text style={styles.badge}>{order.status_label}</Text>
                </View>
                <OrderLines order={order} />
              </PressableScale>
            ))
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 14 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 15, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  card: { gap: 10, padding: 16, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  cardTitle: { fontSize: 16, fontWeight: '600', color: colors.navy },
  badge: { fontSize: 13, color: colors.navy, backgroundColor: 'rgba(75,195,198,0.15)', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, overflow: 'hidden' },
});
