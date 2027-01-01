import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, TextInput, View, type NativeScrollEvent, type NativeSyntheticEvent } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, GlassesLoader } from '@/components/animations/BanaLottie';
import { BOT_CLEARANCE } from '@/components/bot/BotAssistant';
import Button from '@/components/Button';
import Chip from '@/components/Chip';
import { CategoryIcon, CloseIcon, SearchIcon, ShapeIcon, SortIcon, KindIcon } from '@/components/icons';
import { FadeInUp, FocusFade, PressableScale, Skeleton, stagger } from '@/components/motion';
import ProductCard from '@/components/ProductCard';
import ShelfTile from '@/components/ShelfTile';
import Text, { FONT_FAMILY } from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { useRefresh } from '@/hooks/useRefresh';
import { FRAME_SHAPES, getCatalogMeta, getProducts, knownHome, type Home, type ProductKind, type Product, type ProductSort } from '@/lib/api';
import { recall, remember } from '@/lib/memory';
import { inputAlign } from '@/lib/rtl';
import { colors } from '@/theme/colors';

const PER_PAGE = 12;
const SORTS: ProductSort[] = ['new', 'price_asc', 'price_desc'];
const COLUMNS = { phone: 2, tablet: 3, desktop: 3 } as const;

type Filters = { category: string | null; type: string | null; brand: string | null; shape: string | null; sale: boolean; sort: ProductSort };
/** `key` = the filters + search the list was loaded for; a list for other filters means "loading". */
type List = { key: string; items: Product[]; page: number; lastPage: number; total: number };

const toKind = (value?: string): ProductKind => (value === 'contact' || value === 'accessory' ? value : 'frame');
const firstParam = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v) || null;

export default function StoreScreen() {
  const { t } = useTranslation();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  const params = useLocalSearchParams<{ category?: string; type?: string; brand?: string; sale?: string; kind?: string }>();

  const [meta, setMeta] = useState<Home | null>(() => knownHome() ?? null);
  const [kind, setKind] = useState<ProductKind>(toKind(params.kind));
  const [filters, setFilters] = useState<Filters>({ category: firstParam(params.category), type: firstParam(params.type), brand: firstParam(params.brand), shape: null, sale: params.sale === '1', sort: 'new' });
  const [query, setQuery] = useState('');
  const [q, setQ] = useState('');
  const [loaded, setList] = useState<List | null>(null);
  const [failedKey, setFailedKey] = useState<string | null>(null);
  const [metaFailed, setMetaFailed] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [attempt, setAttempt] = useState(0);

  // Tabs stay mounted, so a deep link from home (category / brand) arrives as new params on this same screen.
  const paramKey = `${params.category ?? ''}|${params.type ?? ''}|${params.brand ?? ''}|${params.sale ?? ''}|${params.kind ?? ''}`;
  const [seenParams, setSeenParams] = useState(paramKey);
  if (paramKey !== seenParams) {
    setSeenParams(paramKey);
    // A link from home names its shelf; a category, brand or offer link without one means frames.
    if (params.kind || params.category || params.brand || params.sale) setKind(toKind(params.kind));
    if (params.kind && !params.category) setFilters((f) => ({ ...f, category: null, type: null, shape: null, brand: null, sale: params.sale === '1' }));
    if (params.category || params.brand || params.sale) setFilters((f) => ({ ...f, category: firstParam(params.category), type: firstParam(params.type), brand: firstParam(params.brand), sale: params.sale === '1' }));
  }

  // Applied params are cleared, so tapping the same link from home again is seen as new.
  useEffect(() => {
    if (paramKey !== '||||') router.setParams({ category: undefined, type: undefined, brand: undefined, sale: undefined, kind: undefined });
  }, [paramKey]);

  // A link to a contact lens or accessory category (the home offer) names no section: take it from the category.
  const linked = meta?.categories.find((c) => c.slug === filters.category)?.kind;
  if ((linked === 'contact' || linked === 'accessory') && kind !== linked) setKind(linked);

  useEffect(() => {
    const timer = setTimeout(() => setQ(query.trim()), 350);
    return () => clearTimeout(timer);
  }, [query]);

  useEffect(() => {
    getCatalogMeta()
      .then(setMeta)
      .catch(() => setMetaFailed(true));
  }, [attempt]);

  const key = JSON.stringify([kind, filters, q]);
  // A list seen before shows at once, and is refreshed behind it.
  const list = loaded?.key === key ? loaded : (recall<List>(`list:${key}`) ?? null);
  const shownKey = useRef(key);
  useEffect(() => {
    shownKey.current = key;
  }, [key]);
  const fetchPage = useCallback(
    (page: number) =>
      getProducts({ kind, category: filters.category ?? undefined, type: filters.type ?? undefined, brand: filters.brand ?? undefined, shape: filters.shape ?? undefined, on_sale: filters.sale ? '1' : undefined, q, sort: filters.sort, page, per_page: PER_PAGE }),
    [kind, filters, q],
  );

  useEffect(() => {
    // Responses can come back out of order when filters change quickly; a superseded request never writes.
    let current = true;
    fetchPage(1)
      .then((res) => {
        const first = remember<List>(`list:${key}`, { key, items: res.data, page: res.meta.current_page, lastPage: res.meta.last_page, total: res.meta.total });
        // Keep the further pages the customer may have opened meanwhile.
        if (current) setList((l) => (l?.key === key && l.page > 1 ? l : first));
      })
      .catch(() => current && setFailedKey(key));
    return () => {
      current = false;
    };
  }, [fetchPage, key, attempt]);

  const status = list && meta ? 'ready' : metaFailed || failedKey === key ? 'error' : 'loading';
  const items = status === 'ready' && list ? list.items : [];
  const hasMore = status === 'ready' && !!list && list.page < list.lastPage;
  const refreshControl = useRefresh(() =>
    Promise.all([
      getCatalogMeta().then(setMeta),
      fetchPage(1).then((res) => {
        const first = remember<List>(`list:${key}`, { key, items: res.data, page: res.meta.current_page, lastPage: res.meta.last_page, total: res.meta.total });
        if (shownKey.current === key) setList(first);
      }),
    ]).catch(() => undefined),
  );
  const loadMore = () => {
    if (!list || !hasMore || loadingMore) return;
    setLoadingMore(true);
    fetchPage(list.page + 1)
      .then((res) =>
        setList((l) => {
          // Ignore the page if the filters changed while it loaded.
          if (shownKey.current !== key) return l;
          const seen = l?.key === key ? l : list;
          return { ...seen, items: [...seen.items, ...res.data.filter((p) => !seen.items.some((x) => x.id === p.id))], page: res.meta.current_page, lastPage: res.meta.last_page };
        }),
      )
      .catch(() => {})
      .finally(() => setLoadingMore(false));
  };
  const onScroll = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    const { layoutMeasurement, contentOffset, contentSize } = e.nativeEvent;
    if (layoutMeasurement.height + contentOffset.y >= contentSize.height - 400) loadMore();
  };

  const set = (patch: Partial<Filters>) => setFilters((f) => ({ ...f, ...patch }));
  const reset = () => {
    setFilters({ category: null, type: null, brand: null, shape: null, sale: false, sort: filters.sort });
    setQuery('');
  };
  const retry = () => {
    setMetaFailed(false);
    setFailedKey(null);
    setAttempt((a) => a + 1);
  };
  const nextSort = () => set({ sort: SORTS[(SORTS.indexOf(filters.sort) + 1) % SORTS.length] });

  // Each shelf has its own filters: switching starts it clean (brand and sort stay).
  const shelfChips = meta?.kinds?.length
    ? (['frame', ...meta.kinds] as ProductKind[]).map((k) => (
        <Chip
          key={k}
          label={t(`shelf.${k}`)}
          selected={kind === k}
          icon={(color) => <KindIcon kind={k} size={18} color={color} />}
          onPress={() => {
            setKind(k);
            set({ category: null, type: null, shape: null, brand: null });
          }}
        />
      ))
    : [];
  const frameShelf = kind === 'frame';
  const saleChip = <Chip key="sale" label={t('store.onSale')} selected={filters.sale} onPress={() => set({ sale: !filters.sale })} />;
  // Two levels: the audience first, then the glasses type. A link may arrive with a type as `category`.
  const isType = (slug: string | null) => !!meta?.categories.some((c) => c.slug === slug && c.kind === 'type');
  const audience = isType(filters.category) ? null : filters.category;
  const glasses = isType(filters.category) ? filters.category : filters.type;
  const chip = (slug: string | null, name: string, icon: string | null, selected: boolean, onPress: () => void) => (
    <Chip key={slug ?? 'all'} label={name} selected={selected} onPress={onPress} icon={(color) => <CategoryIcon icon={icon} size={18} color={color} />} />
  );
  const categoryOnly = meta
    ? [{ slug: null, name: t('home.allCategories'), icon: 'all' }, ...meta.categories.filter((c) => c.kind === 'audience')].map((c) =>
        chip(c.slug, c.name, c.icon, audience === c.slug, () => set({ category: c.slug, type: null })),
      )
    : [];
  const typeCategories = meta?.categories.filter((c) => c.kind === 'type') ?? [];
  const typeChips =
    (audience || glasses) && typeCategories.length > 0
      ? [{ slug: null, name: t('store.allTypes'), icon: 'all' }, ...typeCategories].map((c) =>
          chip(c.slug, c.name, c.icon, glasses === c.slug, () => set({ category: audience, type: c.slug })),
        )
      : [];
  // The discount chip leads the row so an offer from home lands on a visibly selected filter.
  const categoryChips = meta ? [saleChip, ...(kind === 'frame' ? categoryOnly : [])] : [];
  // Contact lenses and accessories are browsed by type, as large tiles; glasses brands don't apply to them.
  const shelfTypes = frameShelf || !meta ? [] : meta.categories.filter((c) => c.kind === kind);
  const tiles = shelfTypes.length ? (
    <View style={[styles.tiles, desktop && styles.tilesDesktop]}>
      {[{ slug: null, name: t('store.allOfShelf'), icon: 'all' }, ...shelfTypes].map((c, i) => (
        <FadeInUp key={`${kind}-${c.slug ?? 'all'}`} delay={stagger(i, 60)} fromScale={0.9} style={[styles.tile, desktop && styles.tileDesktop]}>
          <ShelfTile icon={<CategoryIcon icon={c.icon} size={30} />} label={c.name} selected={filters.category === c.slug} onPress={() => set({ category: c.slug })} />
        </FadeInUp>
      ))}
    </View>
  ) : null;
  const brandChips = meta
    ? [{ slug: null, name: t('store.allBrands') }, ...meta.brands].map((b) => (
        <Chip key={b.slug ?? 'all'} label={b.name} selected={filters.brand === b.slug} onPress={() => set({ brand: b.slug })} />
      ))
    : [];
  const shapeChips = [null, ...FRAME_SHAPES].map((s) => (
    <Chip
      key={s ?? 'all'}
      label={s ? t(`shapes.${s}`) : t('store.allShapes')}
      selected={filters.shape === s}
      onPress={() => set({ shape: s })}
      icon={s ? (color) => <ShapeIcon shape={s} size={20} color={color} /> : undefined}
    />
  ));

  const search = (
    <View style={styles.search}>
      <SearchIcon size={18} color={colors.muted} />
      <TextInput
        value={query}
        onChangeText={setQuery}
        placeholder={t(kind === 'frame' ? 'store.searchPlaceholder' : 'store.searchProducts')}
        placeholderTextColor={colors.muted}
        style={styles.searchInput}
        returnKeyType="search"
        accessibilityLabel={t(kind === 'frame' ? 'store.searchPlaceholder' : 'store.searchProducts')}
      />
      {query ? (
        <PressableScale onPress={() => setQuery('')} accessibilityRole="button" accessibilityLabel={t('store.clearSearch')} hitSlop={8}>
          <CloseIcon size={18} color={colors.muted} />
        </PressableScale>
      ) : null}
    </View>
  );

  const toolbar = (
    <View style={styles.toolbar}>
      <Text style={styles.count} accessibilityLiveRegion="polite">
        {status === 'ready' && list ? t(kind === 'frame' ? 'store.count' : 'store.productCount', { count: list.total }) : ' '}
      </Text>
      <PressableScale style={styles.sortBtn} onPress={nextSort} accessibilityRole="button" accessibilityLabel={`${t('store.sort')}: ${t(`store.sorts.${filters.sort}`)}`}>
        <SortIcon size={18} />
        <FadeInUp key={filters.sort} distance={6} duration={240}>
          <Text style={styles.sortText}>{t(`store.sorts.${filters.sort}`)}</Text>
        </FadeInUp>
      </PressableScale>
    </View>
  );

  const columns = COLUMNS[breakpoint];
  const results = (
    <>
      {status === 'loading' && <GridSkeleton columns={columns} />}
      {status === 'error' && (
        <FadeInUp style={styles.status}>
          <BlinkEmpty size={140} />
          <Text style={styles.statusText}>{t('common.loadError')}</Text>
          <Button variant="secondary" label={t('common.retry')} onPress={retry} />
        </FadeInUp>
      )}
      {status === 'ready' && items.length === 0 && (
        <FadeInUp style={styles.status} fromScale={0.95}>
          <BlinkEmpty size={160} />
          <Text style={styles.statusTitle}>{t(kind === 'frame' ? 'store.empty' : 'store.emptyShelf')}</Text>
          <Text style={styles.statusText}>{t('store.emptyHint')}</Text>
          <Button variant="secondary" label={t('store.resetFilters')} onPress={reset} />
        </FadeInUp>
      )}
      {status === 'ready' && items.length > 0 && meta && (
        <View style={styles.grid}>
          {items.map((p, i) => (
            // New pages stagger on their own (index within the page), so "load more" never waits on the whole list.
            <FadeInUp key={p.id} delay={stagger(i % PER_PAGE, 50)} duration={360} style={[styles.gridItem, { width: `${100 / columns}%` }]}>
              <ProductCard product={p} currency={meta.currency} />
            </FadeInUp>
          ))}
        </View>
      )}
      {loadingMore && (
        <View style={styles.more}>
          <GlassesLoader size={80} accessibilityLabel={t('animations.loading')} />
        </View>
      )}
      {hasMore && !loadingMore && <Button variant="secondary" label={t('store.loadMore')} onPress={loadMore} style={styles.moreBtn} />}
    </>
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <FocusFade>
        <ScrollView
          contentContainerStyle={[styles.content, breakpoint !== 'desktop' && { paddingBottom: BOT_CLEARANCE }, breakpoint !== 'phone' && styles.contentWide]}
          onScroll={onScroll}
          scrollEventThrottle={200}
          keyboardShouldPersistTaps="handled"
          keyboardDismissMode="on-drag"
          refreshControl={refreshControl}>
          <View style={styles.inner}>
            <FadeInUp>
              <Text style={styles.title}>{t('store.title')}</Text>
              <Text style={styles.subtitle}>{t(kind === 'frame' ? 'store.subtitle' : 'store.shelfSubtitle')}</Text>
            </FadeInUp>

            {desktop ? (
              <View style={styles.desktopRow}>
                <FadeInUp axis="start" distance={24} delay={80} style={styles.sidebar}>
                  {search}
                  {shelfChips.length > 0 && <Section title={t('store.section')}>{shelfChips}</Section>}
                  <Section title={t(frameShelf ? 'store.categories' : 'store.offers')}>{categoryChips}</Section>
                  {kind === 'frame' && typeChips.length > 0 && <Section title={t('store.types')}>{typeChips}</Section>}
                  {kind === 'frame' && <Section title={t('store.shapes')}>{shapeChips}</Section>}
                  {frameShelf && <Section title={t('store.brands')}>{brandChips}</Section>}
                </FadeInUp>
                <View style={styles.main}>
                  {tiles}
                  {toolbar}
                  {results}
                </View>
              </View>
            ) : (
              <>
                <FadeInUp delay={60} fromScale={0.97} distance={8}>
                  {search}
                </FadeInUp>
                {shelfChips.length > 0 && <ChipRow delay={60}>{shelfChips}</ChipRow>}
                <ChipRow delay={120}>{categoryChips}</ChipRow>
                {kind === 'frame' && typeChips.length > 0 && <ChipRow delay={0}>{typeChips}</ChipRow>}
                {kind === 'frame' && <ChipRow delay={180}>{shapeChips}</ChipRow>}
                {frameShelf && <ChipRow delay={240}>{brandChips}</ChipRow>}
                {tiles}
                {toolbar}
                {results}
              </>
            )}
          </View>
        </ScrollView>
      </FocusFade>
    </SafeAreaView>
  );
}

function ChipRow({ children, delay }: { children: ReactNode[]; delay: number }) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chipRow}>
      {children.map((chip, i) => (
        <FadeInUp key={i} axis="start" distance={20} delay={delay + stagger(i, 40)}>
          {chip}
        </FadeInUp>
      ))}
    </ScrollView>
  );
}

function Section({ title, children }: { title: string; children: ReactNode[] }) {
  return (
    <View style={styles.section}>
      <Text style={styles.sectionTitle}>{title}</Text>
      <View style={styles.wrap}>{children}</View>
    </View>
  );
}

function GridSkeleton({ columns }: { columns: number }) {
  return (
    <FadeInUp>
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

const styles = StyleSheet.create({
  // One row on phones (up to four), fixed-width tiles on desktop.
  tiles: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 4, marginBottom: 8 },
  tilesDesktop: { marginTop: 0 },
  tile: { flexGrow: 1, flexBasis: 72, flexDirection: 'row' },
  tileDesktop: { flexGrow: 0, flexBasis: 150 },
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingBottom: 32, paddingTop: 12 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center' },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  subtitle: { fontSize: 14, color: colors.muted, marginBottom: 12 },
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
    marginBottom: 12,
  },
  searchInput: { flex: 1, fontSize: 14, color: colors.foreground, fontFamily: FONT_FAMILY.regular, height: '100%', ...inputAlign },
  chipRow: { gap: 8, paddingBottom: 10 },
  toolbar: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginVertical: 8 },
  count: { fontSize: 13, color: colors.muted },
  sortBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 6, paddingHorizontal: 10, borderRadius: 10, backgroundColor: colors.surface },
  sortText: { fontSize: 13, fontWeight: '500', color: colors.navy },
  desktopRow: { flexDirection: 'row', gap: 32, alignItems: 'flex-start' },
  sidebar: { width: 280, gap: 8 },
  main: { flex: 1 },
  section: { marginBottom: 16, gap: 10 },
  sectionTitle: { fontSize: 14, fontWeight: '700', color: colors.navy },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -6 },
  gridItem: { paddingHorizontal: 6, marginBottom: 12 },
  skeletonImage: { aspectRatio: 1.45, borderRadius: 16, marginBottom: 8 },
  skeletonLine: { height: 12, marginBottom: 6 },
  skeletonShort: { width: '50%' },
  status: { alignItems: 'center', paddingVertical: 32, gap: 12 },
  statusTitle: { fontSize: 16, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  statusText: { fontSize: 14, color: colors.muted, textAlign: 'center' },
  more: { alignItems: 'center', paddingVertical: 16 },
  moreBtn: { alignSelf: 'center', marginTop: 8 },
});
