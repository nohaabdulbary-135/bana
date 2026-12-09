import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Image, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, GlassesLoader, HeroGlasses } from '@/components/animations/BanaLottie';
import { BellIcon, CartIcon, ChatIcon, PrescriptionIcon, SearchIcon, TruckIcon } from '@/components/icons';
import ProductCard from '@/components/ProductCard';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { getHome, type Home } from '@/lib/api';
import { colors } from '@/theme/colors';

type State = { status: 'loading' } | { status: 'error' } | { status: 'ready'; home: Home };

const COLUMNS = { phone: 2, tablet: 3, desktop: 4 } as const;

export default function HomeScreen() {
  const { t } = useTranslation();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  const [state, setState] = useState<State>({ status: 'loading' });
  const [category, setCategory] = useState<string | null>(null);

  const fetchHome = useCallback(() => {
    getHome()
      .then((home) => setState({ status: 'ready', home }))
      .catch(() => setState({ status: 'error' }));
  }, []);

  useEffect(fetchHome, [fetchHome]);

  const retry = () => {
    setState({ status: 'loading' });
    fetchHome();
  };

  const quickActions = [
    { key: 'uploadPrescription', Icon: PrescriptionIcon },
    { key: 'talkToTechnician', Icon: ChatIcon },
    { key: 'trackOrder', Icon: TruckIcon },
  ] as const;

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScrollView contentContainerStyle={[styles.content, breakpoint !== 'phone' && styles.contentWide]}>
        <View style={styles.inner}>
        {/* On desktop the top navigation bar already shows the logo, bell and cart. */}
        {!desktop && (
        <View style={styles.header}>
          <View style={styles.brandRow}>
            <Image source={require('../../../assets/brand/logo-mark.png')} style={styles.logo} resizeMode="contain" accessibilityLabel={t('home.logoLabel')} />
            <Text style={styles.wordmark}>{t('home.wordmark')}</Text>
          </View>
          <View style={styles.headerIcons}>
            <Pressable style={styles.iconBtn} accessibilityRole="button" accessibilityLabel={t('home.notifications')}>
              <BellIcon size={20} />
            </Pressable>
            <Pressable style={styles.iconBtn} accessibilityRole="button" accessibilityLabel={t('tabs.cart')}>
              <CartIcon size={20} />
            </Pressable>
          </View>
        </View>
        )}

        <Text style={styles.greeting}>{t('home.greeting')}</Text>
        <Text style={styles.title}>{t('home.title')}</Text>

        <View style={styles.search}>
          <SearchIcon size={18} color={colors.muted} />
          <Text style={styles.searchText}>{t('home.searchPlaceholder')}</Text>
        </View>

        <View style={desktop && styles.heroRow}>
          <View style={[styles.hero, desktop && styles.heroDesktop]}>
            <View style={styles.heroText}>
              <Text style={styles.heroEyebrow}>{t('home.heroEyebrow')}</Text>
              <Text style={[styles.heroTitle, desktop && styles.heroTitleDesktop]}>{t('home.heroTitle')}</Text>
              <View style={styles.heroCta}>
                <Text style={styles.heroCtaText}>{t('home.heroCta')}</Text>
              </View>
            </View>
            <View style={styles.heroArt}>
              <HeroGlasses size={desktop ? 220 : 130} />
            </View>
          </View>

          <View style={[styles.quick, desktop && styles.quickDesktop]}>
            {quickActions.map(({ key, Icon }) => (
              <Pressable key={key} style={[styles.quickItem, desktop && styles.quickItemDesktop]} accessibilityRole="button">
                <Icon size={26} />
                <Text style={styles.quickText}>{t(`home.${key}`)}</Text>
              </Pressable>
            ))}
          </View>
        </View>

        {state.status === 'loading' && (
          <View style={styles.status}>
            <GlassesLoader size={140} accessibilityLabel={t('animations.loading')} />
          </View>
        )}

        {state.status === 'error' && (
          <View style={styles.status}>
            <BlinkEmpty size={140} />
            <Text style={styles.statusText}>{t('common.loadError')}</Text>
            <Pressable style={styles.retry} onPress={retry} accessibilityRole="button">
              <Text style={styles.retryText}>{t('common.retry')}</Text>
            </Pressable>
          </View>
        )}

        {state.status === 'ready' && (
          <>
            <View style={styles.section}>
              <Text style={styles.sectionTitle}>{t('home.brands')}</Text>
              <Text style={styles.viewAll}>{t('common.viewAll')}</Text>
            </View>
            <View style={styles.brands}>
              {state.home.brands.map((b) => (
                <View key={b.id} style={styles.brand}>
                  <View style={[styles.brandBox, desktop && styles.brandBoxDesktop]}>
                    {b.logo_url ? (
                      <Image source={{ uri: b.logo_url }} style={styles.brandLogo} resizeMode="contain" accessibilityLabel={b.name} />
                    ) : (
                      <Text style={[styles.brandName, desktop && styles.brandNameDesktop]}>{b.name}</Text>
                    )}
                  </View>
                  {b.tagline ? <Text style={styles.brandTagline}>{b.tagline}</Text> : null}
                </View>
              ))}
            </View>

            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
              {[{ slug: null, name: t('home.allCategories') }, ...state.home.categories].map((c) => {
                const selected = c.slug === category;
                return (
                  <Pressable
                    key={c.slug ?? 'all'}
                    style={[styles.chip, selected && styles.chipOn]}
                    onPress={() => setCategory(c.slug)}
                    accessibilityRole="button"
                    accessibilityState={{ selected }}>
                    <Text style={[styles.chipText, selected && styles.chipTextOn]}>{c.name}</Text>
                  </Pressable>
                );
              })}
            </ScrollView>

            <View style={styles.section}>
              <Text style={styles.sectionTitle}>{t('home.newArrivals')}</Text>
              <Text style={styles.viewAll}>{t('common.viewAll')}</Text>
            </View>
            <ProductGrid home={state.home} category={category} columns={COLUMNS[breakpoint]} />
          </>
        )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

function ProductGrid({ home, category, columns }: { home: Home; category: string | null; columns: number }) {
  const { t } = useTranslation();
  const products = category ? home.new_arrivals.filter((p) => p.category_slugs.includes(category)) : home.new_arrivals;

  if (products.length === 0) {
    return (
      <View style={styles.status}>
        <BlinkEmpty size={140} />
        <Text style={styles.statusText}>{t('home.empty')}</Text>
      </View>
    );
  }
  return (
    <View style={styles.grid}>
      {products.map((p) => (
        <View key={p.id} style={[styles.gridItem, { width: `${100 / columns}%` }]}>
          <ProductCard product={p} currency={home.currency} />
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingBottom: 24 },
  contentWide: { paddingHorizontal: 24, paddingTop: 16 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center' },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 12 },
  brandRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  logo: { width: 44, height: 30 },
  wordmark: { fontSize: 20, fontWeight: '800', color: colors.navy, letterSpacing: 1.6 },
  headerIcons: { flexDirection: 'row', gap: 8 },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  greeting: { fontSize: 14, color: colors.muted },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, marginBottom: 16 },
  search: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    height: 48,
    paddingHorizontal: 14,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    marginBottom: 20,
  },
  searchText: { fontSize: 14, color: colors.muted },
  heroRow: { flexDirection: 'row', gap: 16, marginBottom: 32 },
  hero: { backgroundColor: colors.navy, borderRadius: 16, padding: 20, marginBottom: 24, flexDirection: 'row', alignItems: 'center', gap: 12 },
  heroDesktop: { flex: 2, marginBottom: 0, padding: 32 },
  heroText: { flex: 1 },
  heroArt: { alignItems: 'center', justifyContent: 'center' },
  heroEyebrow: { fontSize: 12, fontWeight: '500', color: colors.teal },
  heroTitle: { fontSize: 18, fontWeight: '700', color: colors.background, marginTop: 4, marginBottom: 12, lineHeight: 28 },
  heroTitleDesktop: { fontSize: 28, lineHeight: 42 },
  heroCta: { alignSelf: 'flex-start', backgroundColor: colors.teal, borderRadius: 12, paddingVertical: 8, paddingHorizontal: 16 },
  heroCtaText: { fontSize: 14, fontWeight: '700', color: colors.navy },
  quick: { flexDirection: 'row', gap: 10, marginBottom: 24 },
  quickDesktop: { flex: 1, flexDirection: 'column', marginBottom: 0 },
  quickItem: { flex: 1, backgroundColor: colors.surface, borderRadius: 14, paddingVertical: 12, paddingHorizontal: 8, alignItems: 'center', gap: 6 },
  quickItemDesktop: { flexDirection: 'row', justifyContent: 'flex-start', paddingHorizontal: 20, gap: 12 },
  quickText: { fontSize: 12, fontWeight: '500', color: colors.navy, textAlign: 'center' },
  status: { alignItems: 'center', paddingVertical: 32, gap: 12 },
  statusText: { fontSize: 14, color: colors.muted, textAlign: 'center' },
  retry: { borderWidth: 1, borderColor: colors.navy, borderRadius: 12, paddingVertical: 10, paddingHorizontal: 20 },
  retryText: { fontSize: 14, fontWeight: '500', color: colors.navy },
  section: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: 12 },
  sectionTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  viewAll: { fontSize: 12, color: colors.muted },
  brands: { flexDirection: 'row', gap: 12, marginBottom: 20 },
  brand: { flex: 1, alignItems: 'center', gap: 6 },
  brandBox: {
    alignSelf: 'stretch',
    height: 64,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  brandBoxDesktop: { height: 104 },
  brandLogo: { width: '80%', height: '60%' },
  brandName: { fontSize: 14, fontWeight: '800', color: colors.navy, letterSpacing: 0.5 },
  brandNameDesktop: { fontSize: 22 },
  brandTagline: { fontSize: 11, color: colors.muted },
  chips: { gap: 8, marginBottom: 20 },
  chip: { borderWidth: 1, borderColor: colors.border, borderRadius: 999, paddingVertical: 6, paddingHorizontal: 14 },
  chipOn: { backgroundColor: 'rgba(75,195,198,0.15)', borderColor: colors.teal },
  chipText: { fontSize: 13, color: colors.foreground },
  chipTextOn: { color: colors.navy, fontWeight: '500' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -6 },
  gridItem: { paddingHorizontal: 6, marginBottom: 12 },
});
