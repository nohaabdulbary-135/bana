import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState, type ComponentType } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BellRing, BlinkEmpty } from '@/components/animations/BanaLottie';
import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import { BellIcon, ChatIcon, CheckIcon, PrescriptionIcon, TruckIcon, type IconProps } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger } from '@/components/motion';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { getNotifications, markNotificationsRead, type AppNotification } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

const MAX_WIDTH = 760;
const typeIcons: Record<string, ComponentType<IconProps>> = { order: TruckIcon, prescription: PrescriptionIcon, chat: ChatIcon };

type State = { status: 'loading' } | { status: 'error' } | { status: 'ready'; items: AppNotification[] };

/** "now", "5 minutes ago", ... up to a week; older ones show the date. */
function useRelativeTime() {
  const { t } = useTranslation();
  return (iso: string) => {
    const minutes = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000));
    if (minutes < 1) return t('notifications.time.now');
    if (minutes < 60) return t('notifications.time.minutes', { count: minutes });
    if (minutes < 60 * 24) return t('notifications.time.hours', { count: Math.floor(minutes / 60) });
    if (minutes < 60 * 24 * 7) return t('notifications.time.days', { count: Math.floor(minutes / 1440) });
    return new Date(iso).toLocaleDateString('ar-u-nu-latn', { day: 'numeric', month: 'long' });
  };
}

export default function NotificationsScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const relative = useRelativeTime();
  const [state, setState] = useState<State>({ status: 'loading' });

  const load = useCallback(() => {
    getNotifications().then(
      (r) => setState({ status: 'ready', items: r.data }),
      () => setState({ status: 'error' }),
    );
  }, []);

  useFocusEffect(
    useCallback(() => {
      if (status === 'signedIn') load();
    }, [status, load]),
  );

  const items = state.status === 'ready' ? state.items : [];
  const unread = items.some((n) => !n.read);

  // Read state flips at once; the server call runs behind it.
  const markRead = (id?: string) => {
    setState((s) => (s.status === 'ready' ? { ...s, items: s.items.map((n) => (!id || n.id === id ? { ...n, read: true } : n)) } : s));
    void markNotificationsRead(id).catch(() => undefined);
  };

  const open = (n: AppNotification) => {
    if (!n.read) markRead(n.id);
    if (n.data.type === 'order' && n.data.number) router.push({ pathname: '/order/[number]', params: { number: n.data.number } });
    if (n.data.type === 'prescription') router.push('/prescriptions');
    if (n.data.type === 'chat') {
      // `topic` and `staff` come with chat replies (backend); without them the general technician thread opens.
      const data = n.data as { topic?: string; staff?: number };
      router.push({ pathname: '/chat', params: { with: data.topic === 'doctor' ? 'doctor' : 'technician', staff: String(data.staff ?? 0) } });
    }
  };

  const retry = () => {
    setState({ status: 'loading' });
    load();
  };

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentDesktop]}>
        <View style={styles.column}>
          <FadeInUp style={styles.header}>
            <BackButton fallback="/account" />
            <Text style={[styles.title, styles.flex]}>{t('notifications.title')}</Text>
            {unread ? (
              <PressableScale style={styles.markAll} onPress={() => markRead()} accessibilityRole="button">
                <CheckIcon size={18} />
                <Text style={styles.markAllText}>{t('notifications.markAll')}</Text>
              </PressableScale>
            ) : null}
          </FadeInUp>

          {status === 'signedOut' ? (
            <FadeInUp style={styles.center}>
              <BellRing size={120} />
              <Text style={styles.stateTitle}>{t('notifications.loginTitle')}</Text>
              <Text style={styles.stateText}>{t('notifications.loginNeeded')}</Text>
              <Button label={t('checkout.login')} onPress={() => router.replace('/account')} style={styles.cappedBtn} />
            </FadeInUp>
          ) : state.status === 'loading' ? (
            <View style={styles.list} accessible accessibilityLabel={t('animations.loading')}>
              {[0, 1, 2, 3, 4].map((i) => (
                <FadeInUp key={i} delay={stagger(i, 60)} style={styles.card}>
                  <Skeleton style={styles.skIcon} />
                  <View style={[styles.flex, styles.skLines]}>
                    <Skeleton style={styles.skTitle} />
                    <Skeleton style={styles.skBody} />
                  </View>
                </FadeInUp>
              ))}
            </View>
          ) : state.status === 'error' ? (
            <FadeInUp style={styles.center}>
              <BlinkEmpty size={140} />
              <Text style={styles.stateText}>{t('notifications.error')}</Text>
              <Button variant="secondary" label={t('common.retry')} onPress={retry} style={styles.cappedBtn} />
            </FadeInUp>
          ) : items.length === 0 ? (
            <FadeInUp style={styles.center}>
              <BellRing size={120} />
              <Text style={styles.stateTitle}>{t('notifications.emptyTitle')}</Text>
              <Text style={styles.stateText}>{t('notifications.emptyHint')}</Text>
              <Button label={t('notifications.browse')} onPress={() => router.navigate('/store')} style={styles.cappedBtn} />
            </FadeInUp>
          ) : (
            <View style={styles.list}>
              {items.map((n, i) => {
                const Icon = typeIcons[n.data.type ?? ''] ?? BellIcon;
                const time = <Text style={[styles.time, desktop && styles.timeDesktop]}>{relative(n.created_at)}</Text>;
                return (
                  <FadeInUp key={n.id} delay={stagger(i, 50)}>
                    <PressableScale
                      style={[styles.card, !n.read && styles.cardUnread]}
                      onPress={() => open(n)}
                      accessibilityRole="button"
                      accessibilityLabel={`${n.read ? '' : `${t('notifications.unread')}، `}${n.title}، ${n.body}`}>
                      <View style={[styles.iconWrap, !n.read && styles.iconWrapUnread]}>
                        <Icon size={22} />
                      </View>
                      <View style={styles.flex}>
                        <Text style={[styles.cardTitle, !n.read && styles.cardTitleUnread]}>{n.title}</Text>
                        <Text style={styles.cardBody} numberOfLines={desktop ? 1 : 2}>
                          {n.body}
                        </Text>
                        {!desktop && time}
                      </View>
                      {desktop && time}
                      <View style={[styles.dot, n.read && styles.dotRead]} />
                    </PressableScale>
                  </FadeInUp>
                );
              })}
            </View>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { padding: 16, paddingBottom: 32, alignItems: 'center' },
  contentDesktop: { paddingTop: 24 },
  column: { width: '100%', maxWidth: MAX_WIDTH, gap: 12 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 4 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  markAll: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 12, borderRadius: 12, backgroundColor: colors.surface },
  markAllText: { fontSize: 13, fontWeight: '500', color: colors.navy },
  center: { alignItems: 'center', gap: 10, paddingVertical: 40, paddingHorizontal: 16 },
  stateTitle: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  stateText: { fontSize: 14, lineHeight: 24, color: colors.muted, textAlign: 'center', maxWidth: 380 },
  cappedBtn: { alignSelf: 'center', minWidth: 200, maxWidth: 360, marginTop: 6 },
  list: { gap: 10 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  cardUnread: { backgroundColor: 'rgba(75,195,198,0.07)', borderColor: 'rgba(75,195,198,0.5)' },
  iconWrap: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  iconWrapUnread: { backgroundColor: colors.background },
  cardTitle: { fontSize: 15, fontWeight: '500', color: colors.navy },
  cardTitleUnread: { fontWeight: '700' },
  cardBody: { fontSize: 14, lineHeight: 22, color: colors.muted, marginTop: 2 },
  time: { fontSize: 12, color: colors.muted, marginTop: 4 },
  timeDesktop: { marginTop: 0, minWidth: 96, textAlign: 'left' },
  dot: { width: 10, height: 10, borderRadius: 5, backgroundColor: colors.teal },
  dotRead: { backgroundColor: 'transparent' },
  skIcon: { width: 44, height: 44, borderRadius: 22 },
  skLines: { gap: 8 },
  skTitle: { height: 14, width: '55%', borderRadius: 7 },
  skBody: { height: 12, width: '85%', borderRadius: 6 },
});
