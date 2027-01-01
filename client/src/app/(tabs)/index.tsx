import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Image, ScrollView, StyleSheet, View } from 'react-native';
import Text from '@/components/Text';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, GlassesLoader, ScanPrescription, TruckDrive } from '@/components/animations/BanaLottie';
import { BOT_CLEARANCE } from '@/components/bot/BotAssistant';
import BrandIntro, { introDelay } from '@/components/BrandIntro';
import HeroBanner from '@/components/HeroBanner';
import { router } from 'expo-router';

import Chip from '@/components/Chip';
import { BellIcon, CartIcon, CategoryIcon, HeartIcon, SearchIcon, KindIcon } from '@/components/icons';
import { FadeInUp, FocusFade, PressableScale, Skeleton, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import ProductCard from '@/components/ProductCard';
import ShelfTile from '@/components/ShelfTile';
import ViewAllLink from '@/components/ViewAllLink';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { useRefresh } from '@/hooks/useRefresh';
import { getHome, knownHome, type Home, type HomeBanner } from '@/lib/api';
import { colors } from '@/theme/colors';

// `delay` = what's left of the brand intro when the data arrived, so data sections enter right after it.
type State = { status: 'loading' } | { status: 'error' } | { status: 'ready'; home: Home; delay: number };

const COLUMNS = { phone: 2, tablet: 3, desktop: 4 } as const;

const quickActions = [
  { key: 'uploadPrescription', Anim: ScanPrescription, open: () => router.push({ pathname: '/prescriptions', params: { new: '1' } }) },
  { key: 'trackOrder', Anim: TruckDrive, open: () => router.navigate('/orders') },
] as const;

const NO_BANNERS: HomeBanner[] = [];

export default function HomeScreen() {
  const { t } = useTranslation();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  const [category, setCategory] = useState<string | null>(null);
  const [glasses, setGlasses] = useState<string | null>(null);
  // Entrances wait for the brand intro; data-driven sections only wait for whatever is left of it.
  const [base] = useState(introDelay);
  // Open with the last known home, then refresh it quietly.
  const [state, setState] = useState<State>(() => {
    const home = knownHome();
    return home ? { status: 'ready', home, delay: base } : { status: 'loading' };
  });
  const introEndsAt = useRef(0);
  useEffect(() => {
    introEndsAt.current = Date.now() + base;
  }, [base]);

  const fetchHome = useCallback(() => {
    return getHome()
      .then((home) => setState((cur) => ({ status: 'ready', home, delay: cur.status === 'ready' ? cur.delay : Math.max(0, introEndsAt.current - Date.now()) })))
      .catch(() => setState((cur) => (cur.status === 'ready' ? cur : { status: 'error' })));
  }, []);

  useEffect(() => void fetchHome(), [fetchHome]);
  const refreshControl = useRefresh(fetchHome);

  const retry = () => {
    setState({ status: 'loading' });
    void fetchHome();
  };

  const dataBase = state.status === 'ready' ? state.delay : 0;

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <FocusFade>
        <ScrollView refreshControl={refreshControl} contentContainerStyle={[styles.content, !desktop && { paddingBottom: BOT_CLEARANCE }, breakpoint !== 'phone' && styles.contentWide]}>
          <View style={styles.inner}>
            {/* On desktop the top navigation bar already shows the logo, bell and cart. */}
            {!desktop && (
              <View style={styles.header}>
                <FadeInUp axis="start" delay={base} style={styles.brandRow}>
                  <Image
                    source={require('../../../assets/brand/logo-mark.png')}
                    style={styles.logo}
                    resizeMode="contain"
                    accessibilityLabel={t('home.logoLabel')}
                  />
                  <Text style={styles.wordmark}>{t('home.wordmark')}</Text>
                </FadeInUp>
                <View style={styles.headerIcons}>
                  <FadeInUp delay={base + 80} fromScale={0.6} distance={0}>
                    <PressableScale style={styles.iconBtn} onPress={() => router.push('/notifications')} accessibilityRole="button" accessibilityLabel={t('home.notifications')}>
                      <BellIcon size={20} />
                    </PressableScale>
                  </FadeInUp>
                  <FadeInUp delay={base + 110} fromScale={0.6} distance={0}>
                    <PressableScale style={styles.iconBtn} onPress={() => router.navigate('/favorites')} accessibilityRole="button" accessibilityLabel={t('tabs.favorites')}>
                      <HeartIcon size={20} />
                    </PressableScale>
                  </FadeInUp>
                  <FadeInUp delay={base + 140} fromScale={0.6} distance={0}>
                    <PressableScale style={styles.iconBtn} onPress={() => router.navigate('/cart')} accessibilityRole="button" accessibilityLabel={t('tabs.cart')}>
                      <CartIcon size={20} />
                    </PressableScale>
                  </FadeInUp>
                </View>
              </View>
            )}

            <FadeInUp delay={base + 100}>
              <Text style={styles.greeting}>{t('home.greeting')}</Text>
            </FadeInUp>
            <FadeInUp delay={base + 160}>
              <RotatingTitle />
            </FadeInUp>

            <FadeInUp delay={base + 220} fromScale={0.97} distance={8}>
              <PressableScale style={styles.search} onPress={() => router.navigate('/store')} accessibilityRole="search">
                <SearchIcon size={18} color={colors.muted} />
                <Text style={styles.searchText}>{t('home.searchPlaceholder')}</Text>
              </PressableScale>
            </FadeInUp>

            <View style={[styles.heroArea, desktop && styles.heroRow]}>
              {state.status === 'loading' ? (
                // Same footprint as the banner, so the page doesn't jump when the offer arrives.
                <FadeInUp delay={base + 280} style={[desktop ? styles.heroDesktop : styles.heroPhone, styles.heroSkeletonWrap]}>
                  <Skeleton style={[styles.heroSkeleton, desktop && styles.heroSkeletonWide]} />
                </FadeInUp>
              ) : (
                <HeroBanner banners={state.status === 'ready' ? (state.home.banners ?? NO_BANNERS) : NO_BANNERS} wide={desktop} delay={base + 280} style={desktop ? styles.heroDesktop : styles.heroPhone} />
              )}

              <View style={[styles.quick, desktop && styles.quickDesktop]}>
                {quickActions.map(({ key, Anim, open }, i) => (
                  <FadeInUp key={key} delay={base + 360 + stagger(i, 80)} fromScale={0.85} style={[styles.quickCell, desktop && styles.quickCellDesktop]}>
                    <PressableScale style={[styles.quickItem, desktop && styles.quickItemDesktop]} onPress={open} accessibilityRole="button">
                      <Anim size={28} />
                      <Text style={styles.quickText} numberOfLines={2}>{t(`home.${key}`)}</Text>
                    </PressableScale>
                  </FadeInUp>
                ))}
              </View>
            </View>

            {/* The store's sections; contact lenses and accessories appear once they have products. */}
            {state.status === 'ready' ? (
              <View style={styles.shelves}>
                {(['frame', ...(state.home.kinds ?? [])] as const).map((k, i) => (
                  <FadeInUp key={k} delay={state.delay + stagger(i, 80)} fromScale={0.9} style={styles.shelfCell}>
                    <ShelfTile icon={<KindIcon kind={k} size={34} />} label={t(`shelf.${k}`)} onPress={() => router.navigate({ pathname: '/store', params: { kind: k } })} />
                  </FadeInUp>
                ))}
              </View>
            ) : null}

            {state.status === 'loading' && <LoadingSkeleton desktop={desktop} columns={COLUMNS[breakpoint]} />}

            {state.status === 'error' && (
              <FadeInUp style={styles.status}>
                <BlinkEmpty size={140} />
                <Text style={styles.statusText}>{t('common.loadError')}</Text>
                <PressableScale style={styles.retry} onPress={retry} accessibilityRole="button">
                  <Text style={styles.retryText}>{t('common.retry')}</Text>
                </PressableScale>
              </FadeInUp>
            )}

            {state.status === 'ready' && (
              <>
                <FadeInUp delay={dataBase} style={styles.section}>
                  <Text style={styles.sectionTitle}>{t('home.brands')}</Text>
                  <ViewAllLink label={t('common.viewAll')} />
                </FadeInUp>
                <View style={styles.brands}>
                  {state.home.brands.map((b, i) => (
                    <FadeInUp key={b.id} delay={dataBase + 60 + stagger(i)} style={styles.brand}>
                      <PressableScale
                        style={[styles.brandBox, desktop && styles.brandBoxDesktop]}
                        onPress={() => router.navigate({ pathname: '/store', params: { brand: b.slug } })}
                        accessibilityRole="button"
                        accessibilityLabel={b.name}>
                        {b.logo_url ? (
                          <Image source={{ uri: b.logo_url }} style={styles.brandLogo} resizeMode="contain" accessibilityLabel={b.name} />
                        ) : (
                          <Text style={[styles.brandName, desktop && styles.brandNameDesktop]}>{b.name}</Text>
                        )}
                      </PressableScale>
                      {b.tagline ? <Text style={styles.brandTagline}>{b.tagline}</Text> : null}
                    </FadeInUp>
                  ))}
                </View>

                {/* The audience first; the glasses type appears once it is picked. */}
                {[
                  { kind: 'audience', selected: category, select: (slug: string | null) => { setCategory(slug); setGlasses(null); }, all: t('home.allCategories') },
                  { kind: 'type', selected: glasses, select: setGlasses, all: t('store.allTypes') },
                ].map(({ kind, selected, select, all }, row) => {
                  const list = state.home.categories.filter((c) => c.kind === kind);
                  if (kind === 'type' && (category === null || list.length === 0)) return null;
                  return (
                    <ScrollView key={kind} horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
                      {[{ slug: null, name: all, icon: 'all' }, ...list].map((c, i) => (
                        <FadeInUp key={c.slug ?? 'all'} axis="start" distance={20} delay={(row === 0 ? dataBase + 200 : 0) + stagger(i, 50)}>
                          <Chip label={c.name} icon={(color) => <CategoryIcon icon={c.icon} size={18} color={color} />} selected={c.slug === selected} onPress={() => select(c.slug)} />
                        </FadeInUp>
                      ))}
                    </ScrollView>
                  );
                })}

                <FadeInUp delay={dataBase + 260} style={styles.section}>
                  <Text style={styles.sectionTitle}>{t('home.newArrivals')}</Text>
                  <ViewAllLink
                    label={t('common.viewAll')}
                    startDelay={900}
                    onPress={() => router.navigate(category ? { pathname: '/store', params: { category, ...(glasses ? { type: glasses } : {}) } } : '/store')}
                  />
                </FadeInUp>
                {/* Remounting on category change replays the grid's staggered entrance instead of jumping. */}
                <ProductGrid
                  key={`${category}-${glasses}`}
                  home={state.home}
                  category={category}
                  glasses={glasses}
                  columns={COLUMNS[breakpoint]}
                  delay={category === null ? dataBase + 300 : 0}
                />
              </>
            )}
          </View>
        </ScrollView>
      </FocusFade>
      <BrandIntro />
    </SafeAreaView>
  );
}

/** Headline that cycles through friendly prompts with a fade-up swap. */
function RotatingTitle() {
  const { t } = useTranslation();
  const titles = t('home.titles', { returnObjects: true }) as string[];
  const reduced = useReducedMotion();
  const [index, setIndex] = useState(0);
  const fade = useAnimValue(1);

  useEffect(() => {
    const id = setInterval(() => {
      Animated.timing(fade, { toValue: 0, duration: reduced ? 0 : 250, useNativeDriver: true }).start(() => {
        setIndex((i) => (i + 1) % titles.length);
        Animated.timing(fade, { toValue: 1, duration: reduced ? 0 : 350, easing: Easing.out(Easing.quad), useNativeDriver: true }).start();
      });
    }, 4000);
    return () => clearInterval(id);
  }, [fade, reduced, titles.length]);

  return (
    <Animated.View
      accessibilityLiveRegion="polite"
      style={{ opacity: fade, transform: [{ translateY: fade.interpolate({ inputRange: [0, 1], outputRange: [8, 0] }) }] }}>
      {/* Titles are kept short (one line) so swapping them never shifts the page. */}
      <Text style={styles.title}>{titles[index]}</Text>
    </Animated.View>
  );
}

/** Loading placeholder shaped like the real content: brands row and product cards. */
function LoadingSkeleton({ desktop, columns }: { desktop: boolean; columns: number }) {
  const { t } = useTranslation();
  return (
    <FadeInUp>
      <View style={styles.status}>
        <GlassesLoader size={120} accessibilityLabel={t('animations.loading')} />
      </View>
      <View style={styles.brands}>
        {[0, 1, 2, 3].map((i) => (
          <Skeleton key={i} style={[styles.brand, styles.skeletonBrand, desktop && styles.brandBoxDesktop]} />
        ))}
      </View>
      <View style={styles.grid}>
        {Array.from({ length: columns * 2 }, (_, i) => (
          <View key={i} style={[styles.gridItem, { width: `${100 / columns}%` }]}>
            <Skeleton style={styles.skeletonImage} />
            <Skeleton style={styles.skeletonLine} />
            <Skeleton style={[styles.skeletonLine, styles.skeletonShort]} />
          </View>
        ))}
      </View>
    </FadeInUp>
  );
}

function ProductGrid({ home, category, glasses, columns, delay }: { home: Home; category: string | null; glasses: string | null; columns: number; delay: number }) {
  const { t } = useTranslation();
  const products = home.new_arrivals.filter((p) => [category, glasses].every((slug) => !slug || p.category_slugs.includes(slug)));

  if (products.length === 0) {
    return (
      <FadeInUp style={styles.status}>
        <BlinkEmpty size={140} />
        <Text style={styles.statusText}>{t('home.empty')}</Text>
      </FadeInUp>
    );
  }
  return (
    <View style={styles.grid}>
      {products.map((p, i) => (
        <FadeInUp key={p.id} delay={delay + stagger(i, 50)} duration={360} style={[styles.gridItem, { width: `${100 / columns}%` }]}>
          <ProductCard product={p} currency={home.currency} />
        </FadeInUp>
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
    marginBottom: 8,
  },
  searchText: { fontSize: 14, color: colors.muted },
  heroArea: { marginBottom: 24 },
  heroRow: { flexDirection: 'row', alignItems: 'flex-end', gap: 16, marginBottom: 32 },
  heroPhone: { marginBottom: 16 },
  heroDesktop: { flex: 2 },
  // HeroBanner's top margin (the product's overhang) and its card height, phone / desktop.
  heroSkeletonWrap: { marginTop: 45 },
  heroSkeleton: { height: 196, borderRadius: 20 },
  heroSkeletonWide: { marginTop: 26, height: 210 },
  quick: { flexDirection: 'row', gap: 10 },
  quickDesktop: { flex: 1, flexDirection: 'column' },
  quickCell: { flex: 1 },
  quickCellDesktop: { flex: 0 },
  quickItem: { flex: 1, minHeight: 88, justifyContent: 'center', backgroundColor: colors.surface, borderRadius: 14, paddingVertical: 12, paddingHorizontal: 8, alignItems: 'center', gap: 6 },
  quickItemDesktop: { flex: 0, minHeight: 0, flexDirection: 'row', justifyContent: 'flex-start', paddingHorizontal: 20, gap: 12 },
  shelves: { flexDirection: 'row', justifyContent: 'center', gap: 10, marginTop: 16, marginBottom: 8, width: '100%', maxWidth: 640, alignSelf: 'center' },
  shelfCell: { flex: 1 },
  quickText: { fontSize: 12, fontWeight: '500', color: colors.navy, textAlign: 'center' },
  status: { alignItems: 'center', paddingVertical: 24, gap: 12 },
  statusText: { fontSize: 14, color: colors.muted, textAlign: 'center' },
  retry: { borderWidth: 1, borderColor: colors.navy, borderRadius: 12, paddingVertical: 10, paddingHorizontal: 20 },
  retryText: { fontSize: 14, fontWeight: '500', color: colors.navy },
  section: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: 12 },
  sectionTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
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
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -6 },
  gridItem: { paddingHorizontal: 6, marginBottom: 12 },
  skeletonBrand: { height: 64, borderRadius: 16 },
  skeletonImage: { aspectRatio: 1.45, borderRadius: 16, marginBottom: 8 },
  skeletonLine: { height: 12, borderRadius: 6, marginBottom: 6, width: '70%' },
  skeletonShort: { width: '40%' },
});
