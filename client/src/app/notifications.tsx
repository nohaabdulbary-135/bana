import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import { PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { getNotifications, markNotificationsRead, type AppNotification } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

export default function NotificationsScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const [items, setItems] = useState<AppNotification[] | null>(null);
  const [failed, setFailed] = useState(false);

  const load = useCallback(
    () =>
      getNotifications().then(
        (r) => {
          setItems(r.data);
          setFailed(false);
        },
        () => setFailed(true),
      ),
    [],
  );

  useFocusEffect(
    useCallback(() => {
      if (status === 'signedIn') void load();
    }, [status, load]),
  );

  const open = (n: AppNotification) => {
    void markNotificationsRead(n.id).then(load, () => undefined);
    if (n.data.type === 'order' && n.data.number) router.push({ pathname: '/order/[number]', params: { number: n.data.number } });
    if (n.data.type === 'prescription') router.push('/prescriptions');
    if (n.data.type === 'chat') router.push('/chat');
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.column}>
          <BackButton fallback="/account" />
          <Text style={styles.title}>{t('notifications.title')}</Text>
          {status === 'signedOut' ? (
            <Text style={styles.muted}>{t('notifications.loginNeeded')}</Text>
          ) : failed ? (
            <Text style={styles.error}>{t('notifications.error')}</Text>
          ) : items === null ? (
            <ActivityIndicator color={colors.navy} />
          ) : items.length === 0 ? (
            <Text style={styles.muted}>{t('notifications.empty')}</Text>
          ) : (
            <>
              {items.some((n) => !n.read) ? <Button variant="secondary" label={t('notifications.markAll')} onPress={() => void markNotificationsRead().then(load, () => undefined)} /> : null}
              {items.map((n) => (
                <PressableScale key={n.id} style={[styles.card, !n.read && styles.unread]} onPress={() => open(n)} accessibilityRole="button">
                  <Text style={styles.cardTitle}>{n.title}</Text>
                  <Text style={styles.muted}>{n.body}</Text>
                </PressableScale>
              ))}
            </>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 12 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  card: { gap: 4, padding: 14, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  unread: { backgroundColor: 'rgba(75,195,198,0.12)', borderColor: colors.teal },
  cardTitle: { fontSize: 15, fontWeight: '600', color: colors.navy, textAlign: 'auto' },
});
