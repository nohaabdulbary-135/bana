import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, HeartPop } from '@/components/animations/BanaLottie';
import { BOT_CLEARANCE } from '@/components/bot/BotAssistant';
import Button from '@/components/Button';
import { HeartIcon } from '@/components/icons';
import { FadeInUp, FocusFade, Skeleton, stagger } from '@/components/motion';
import ProductCard from '@/components/ProductCard';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { useRefresh } from '@/hooks/useRefresh';
import { getCatalogMeta, getFavorites, type Currency, type Product } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useFavorites } from '@/lib/favorites';
import { colors } from '@/theme/colors';

const COLUMNS = { phone: 2, tablet: 3, desktop: 4 } as const;

type State = { status: 'loading' } | { status: 'error' } | { status: 'ready'; items: Product[]; currency: Currency };

/** Everything the customer marked with a heart. Reloads each time the tab is shown; un-hearting removes the card. */
export default function FavoritesScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const { ids } = useFavorites();
  const breakpoint = useBreakpoint();
  const columns = COLUMNS[breakpoint];
  const [state, setState] = useState<State>({ status: 'loading' });

  const load = useCallback(async () => {
    if (status !== 'signedIn') return;
    await Promise.all([getFavorites(), getCatalogMeta()]).then(
      ([items, meta]) => setState({ status: 'ready', items, currency: meta.currency }),
      () => setState({ status: 'error' }),
    );
  }, [status]);

  useFocusEffect(useCallback(() => void load(), [load]));
  const refreshControl = useRefresh(load);

  const retry = () => {
    setState({ status: 'loading' });
    void load();
  };

  // A heart removed here disappears at once, without waiting for the next load.
  const shown = state.status === 'ready' ? state.items.filter((p) => ids.has(p.id)) : [];
  const cell = { width: `${100 / columns}%` as const };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <FocusFade>
        <ScrollView refreshControl={refreshControl} contentContainerStyle={[styles.content, breakpoint !== 'desktop' && { paddingBottom: BOT_CLEARANCE }]}>
          <View style={styles.column}>
            <FadeInUp style={styles.header}>
              <View style={styles.headerIcon}>
                <HeartIcon size={22} />
              </View>
              <Text style={styles.title}>{t('favorites.title')}</Text>
              {state.status === 'ready' && shown.length > 0 ? <Text style={styles.count}>{shown.length}</Text> : null}
            </FadeInUp>

            {status === 'signedOut' ? (
              <FadeInUp style={styles.center}>
                <HeartPop active size={96} />
                <Text style={styles.stateTitle}>{t('favorites.loginTitle')}</Text>
                <Text style={styles.stateText}>{t('favorites.loginNeeded')}</Text>
                <Button label={t('checkout.login')} onPress={() => router.navigate({ pathname: '/account', params: { next: '/favorites' } })} style={styles.cappedBtn} />
              </FadeInUp>
            ) : state.status === 'error' ? (
              <FadeInUp style={styles.center}>
                <BlinkEmpty size={140} />
                <Text style={styles.stateText}>{t('common.loadError')}</Text>
                <Button variant="secondary" label={t('common.retry')} onPress={retry} style={styles.cappedBtn} />
              </FadeInUp>
            ) : state.status === 'loading' ? (
              <View style={styles.grid} accessible accessibilityLabel={t('animations.loading')}>
                {Array.from({ length: columns * 2 }, (_, i) => (
                  <FadeInUp key={i} delay={stagger(i, 50)} style={[styles.gridItem, cell]}>
                    <Skeleton style={styles.skImage} />
                    <Skeleton style={styles.skLine} />
                    <Skeleton style={[styles.skLine, styles.skShort]} />
                  </FadeInUp>
                ))}
              </View>
            ) : shown.length === 0 ? (
              <FadeInUp style={styles.center}>
                <BlinkEmpty size={160} />
                <Text style={styles.stateTitle}>{t('favorites.emptyTitle')}</Text>
                <Text style={styles.stateText}>{t('favorites.empty')}</Text>
                <Button label={t('favorites.browse')} onPress={() => router.navigate('/store')} style={styles.cappedBtn} />
              </FadeInUp>
            ) : (
              <View style={styles.grid}>
                {shown.map((p, i) => (
                  // Same entrance as the home and store grids; the heart itself animates inside ProductCard.
                  <FadeInUp key={p.id} delay={stagger(i, 50)} duration={360} style={[styles.gridItem, cell]}>
                    <ProductCard product={p} currency={state.currency} />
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

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 32, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 14 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  headerIcon: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  count: { fontSize: 13, fontWeight: '600', color: colors.navy, backgroundColor: 'rgba(75,195,198,0.18)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 2, overflow: 'hidden' },
  center: { alignItems: 'center', gap: 10, paddingVertical: 40, paddingHorizontal: 16 },
  stateTitle: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  stateText: { fontSize: 14, lineHeight: 24, color: colors.muted, textAlign: 'center', maxWidth: 380 },
  cappedBtn: { alignSelf: 'center', minWidth: 200, maxWidth: 360, marginTop: 6 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -6 },
  gridItem: { paddingHorizontal: 6, marginBottom: 12 },
  skImage: { aspectRatio: 1.45, borderRadius: 16, marginBottom: 8 },
  skLine: { height: 12, borderRadius: 6, marginBottom: 6, width: '70%' },
  skShort: { width: '40%' },
});
