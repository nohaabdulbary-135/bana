import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import AddedToCart from '@/components/AddedToCart';
import { BlinkEmpty, GlassesLoader } from '@/components/animations/BanaLottie';
import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Chip from '@/components/Chip';
import FrameSizeCard from '@/components/FrameSizeCard';
import { CartIcon, FrameIcon, KindIcon, ShapeIcon } from '@/components/icons';
import { FadeInUp, Float, PressableScale, Skeleton, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import ProductCard from '@/components/ProductCard';
import QuantityStepper from '@/components/QuantityStepper';
import ShelfBuy, { type ShelfBar } from '@/components/ShelfBuy';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, getCatalogMeta, getLenses, getProduct, knownHome, knownProduct, quoteLens, type Currency, type ProductDetail, type Variant } from '@/lib/api';
import { cart } from '@/lib/cart';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

const useNative = Platform.OS !== 'web';

type State =
  | { status: 'loading' }
  | { status: 'error' }
  | { status: 'notFound' }
  | { status: 'ready'; product: ProductDetail; currency: Currency };

/** The option chosen when the page opens: the first one in stock. */
const firstChoice = (product?: ProductDetail) => (product?.variants.find((v) => v.in_stock !== false) ?? product?.variants[0])?.id ?? null;

export default function ProductScreen() {
  const { t } = useTranslation();
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const desktop = useBreakpoint() === 'desktop';
  // A product opened before shows at once, and is refreshed quietly.
  const [state, setState] = useState<State>(() => {
    const [product, home] = [knownProduct(slug), knownHome()];
    return product && home ? { status: 'ready', product, currency: home.currency } : { status: 'loading' };
  });
  const [variantId, setVariantId] = useState<number | null>(() => firstChoice(knownProduct(slug)));
  const [adding, setAdding] = useState(false);
  const [quantity, setQuantity] = useState(1);
  const [added, setAdded] = useState(false);
  const [shelfBar, setShelfBar] = useState<ShelfBar | null>(null);
  const [addError, setAddError] = useState(false);

  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let current = true;
    Promise.all([getProduct(slug), getCatalogMeta()])
      .then(([product, meta]) => {
        if (!current) return;
        setState({ status: 'ready', product, currency: meta.currency });
        // The customer may already have picked a color.
        setVariantId((id) => (product.variants.some((v) => v.id === id) ? id : firstChoice(product)));
      })
      .catch((e: unknown) => {
        const gone = e instanceof ApiError && e.status === 404;
        if (current) setState((cur) => (gone ? { status: 'notFound' } : cur.status === 'ready' ? cur : { status: 'error' }));
      });
    return () => {
      current = false;
    };
  }, [slug, attempt]);

  const load = () => {
    setState({ status: 'loading' });
    setAttempt((a) => a + 1);
  };

  // Closes the success overlay too: this screen stays mounted behind the cart.
  const goToCart = useCallback(() => {
    setAdded(false);
    router.navigate('/cart');
  }, []);

  if (state.status !== 'ready') {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={[styles.inner, styles.topBar]}>
          <BackButton />
        </View>
        {state.status === 'loading' ? (
          <PageSkeleton desktop={desktop} />
        ) : (
          <FadeInUp style={styles.status}>
            <BlinkEmpty size={160} />
            <Text style={styles.statusText}>{t(state.status === 'notFound' ? 'product.notFound' : 'common.loadError')}</Text>
            {state.status === 'notFound' ? (
              <Button variant="secondary" label={t('product.backToStore')} onPress={() => router.replace('/store')} />
            ) : (
              <Button variant="secondary" label={t('common.retry')} onPress={load} />
            )}
          </FadeInUp>
        )}
      </SafeAreaView>
    );
  }

  const { product, currency } = state;
  const variant = product.variants.find((v) => v.id === variantId) ?? product.variants[0];
  const price = variant?.price ?? product.price;
  const frame = product.kind === 'frame';
  // A color is sold out only when none of its variants (a lens has one per power) is in stock.
  const soldOut = (color: string) => product.variants.filter((v) => v.color_name === color).every((v) => v.in_stock === false);
  const unavailable = variant ? soldOut(variant.color_name) : false;
  // One swatch (or option chip) per color: a contact lens has many powers of each.
  const choices = product.variants.filter((v, i, all) => all.findIndex((x) => x.color_name === v.color_name) === i);
  const oldPrice = variant ? variant.compare_at_price : product.compare_at_price;

  // The pill speaks for the chosen option, not for the product's best offer.
  const percentOff = oldPrice && oldPrice > price ? Math.round(((oldPrice - price) / oldPrice) * 100) : null;

  const chooseLenses = () =>
    router.push({ pathname: '/product/[slug]/lenses', params: { slug: product.slug, qty: String(quantity), ...(variant ? { variant: String(variant.id) } : {}) } });

  // Frame only = the store's no-prescription "none" lens type when it exists (priced by the server), else just the frame.
  const buyFrameOnly = async () => {
    if (!variant) return;
    setAdding(true);
    setAddError(false);
    try {
      const lenses = await getLenses().catch(() => null);
      const plain = lenses?.types.find((x) => x.icon === 'none' && !x.requires_prescription);
      const quote = plain ? await quoteLens({ lens_type_id: plain.id, addon_ids: [] }) : null;
      cart.add({
        product: { slug: product.slug, name: product.name, brand: product.brand.name },
        variant: { id: variant.id, color_name: variant.color_name, color_hex: variant.color_hex, image_url: variant.thumb_url ?? product.thumb_url },
        lens: plain ? { typeId: plain.id, typeName: plain.name, icon: plain.icon, addons: [], rx: null } : null,
        framePrice: variant.price,
        lensPrice: quote ? (quote.lens_price ?? quote.price_from) : 0,
        addonsPrice: 0,
        estimated: false,
        currency,
      }, quantity);
      setAdded(true);
    } catch {
      setAddError(true);
    } finally {
      setAdding(false);
    }
  };

  const priceBlock = (
    <View style={styles.priceRow}>
      <Text style={styles.price}>{formatPrice(price, currency)}</Text>
      {oldPrice ? <Text style={styles.oldPrice}>{formatPrice(oldPrice, currency)}</Text> : null}
    </View>
  );

  const quantityRow = (
    <View style={styles.quantityRow}>
      <Text style={styles.label}>{t('cart.quantity')}</Text>
      <QuantityStepper value={quantity} onChange={setQuantity} />
    </View>
  );

  const actions = (
    <View style={[styles.actions, desktop && styles.actionsDesktop]}>
      <Button label={t('product.chooseLenses')} onPress={chooseLenses} disabled={unavailable} style={styles.actionMain} />
      <Button variant="secondary" label={t('product.frameOnly')} onPress={buyFrameOnly} disabled={adding || !variant || unavailable} style={styles.actionMain} />
    </View>
  );

  const info = (
    <View style={styles.info}>
      <FadeInUp delay={80}>
        {frame ? <Text style={styles.brand}>{product.brand.name}</Text> : null}
        <Text style={styles.name}>{product.name}</Text>
      </FadeInUp>
      <FadeInUp delay={140} style={styles.badges}>
        {percentOff ? <Pill text={t('badges.saleShort', { percent: percentOff })} tone="danger" /> : null}
        {product.badges.includes('new') ? <Pill text={t('badges.new')} tone="navy" /> : null}
        {product.badges.includes('bestseller') ? <Pill text={t('badges.bestseller')} tone="warn" /> : null}
      </FadeInUp>
      <FadeInUp delay={180}>{priceBlock}</FadeInUp>

      {choices.length > 0 && variant ? (
        <FadeInUp delay={220} style={styles.block}>
          <Text style={styles.label}>{t(product.kind === 'accessory' ? 'shelf.option' : 'product.color', { name: variant.color_name })}</Text>
          <View style={styles.swatches}>
            {choices.map((v, i) => (
              <FadeInUp key={v.id} delay={260 + stagger(i, 50)} fromScale={0.5} distance={0}>
                {product.kind === 'accessory' ? (
                  <Chip label={v.color_name} selected={v.color_name === variant.color_name} onPress={() => setVariantId(v.id)} />
                ) : (
                  <Swatch variant={v} faded={soldOut(v.color_name)} selected={v.color_name === variant.color_name} onPress={() => setVariantId(v.id)} />
                )}
              </FadeInUp>
            ))}
          </View>
          {unavailable ? (
            <FadeInUp style={styles.soldOut}>
              <Text style={styles.soldOutText}>{t('stock.soldOutNote')}</Text>
            </FadeInUp>
          ) : null}
        </FadeInUp>
      ) : null}

      {!frame && variant ? (
        <FadeInUp delay={260} style={styles.block}>
          {product.wear_period || product.pack_size ? (
            <View style={styles.badges}>
              {product.wear_period ? <Chip label={t(`shelf.wear.${product.wear_period}`)} selected={false} /> : null}
              {product.pack_size ? <Chip label={t('shelf.pack', { count: product.pack_size })} selected={false} /> : null}
            </View>
          ) : null}
          <ShelfBuy
            key={`${product.id}-${variant.color_name}`}
            product={product}
            variants={product.variants.filter((v) => v.color_name === variant.color_name)}
            currency={currency}
            onAdded={() => setAdded(true)}
            onBar={desktop ? undefined : setShelfBar}
          />
        </FadeInUp>
      ) : null}

      {desktop && frame ? (
        <FadeInUp delay={280} style={styles.panel}>
          {quantityRow}
          {actions}
          {addError ? <Text style={styles.error}>{t('product.addError')}</Text> : null}
          <Text style={styles.note}>{t('product.preparation')}</Text>
        </FadeInUp>
      ) : null}

      {(product.shape || product.material) && (
        <FadeInUp delay={320} style={styles.specs}>
          {product.shape ? (
            <View style={styles.spec}>
              <Text style={styles.label}>{t('product.shape')}</Text>
              <Chip
                label={t(`shapes.${product.shape}`, { defaultValue: product.shape })}
                selected
                icon={(color) => <ShapeIcon shape={product.shape} size={20} color={color} />}
              />
            </View>
          ) : null}
          {product.material ? (
            <View style={styles.spec}>
              <Text style={styles.label}>{t('product.material')}</Text>
              <Chip label={t(`materials.${product.material}`, { defaultValue: product.material })} selected icon={(color) => <FrameIcon size={20} color={color} />} />
            </View>
          ) : null}
        </FadeInUp>
      )}

      {frame && (
        <FadeInUp delay={380}>
          <FrameSizeCard size={product.size} />
        </FadeInUp>
      )}

      {product.description ? (
        <FadeInUp delay={420} style={styles.block}>
          <Text style={styles.sectionTitle}>{t(frame ? 'product.details' : 'product.detailsOther')}</Text>
          <Text style={styles.description}>{product.description}</Text>
        </FadeInUp>
      ) : null}
    </View>
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <ScrollView contentContainerStyle={[styles.content, !desktop && styles.contentPhone]}>
        <View style={styles.inner}>
          <View style={styles.topBar}>
            <BackButton />
            <PressableScale style={styles.iconBtn} onPress={goToCart} accessibilityRole="button" accessibilityLabel={t('tabs.cart')}>
              <CartIcon size={20} />
            </PressableScale>
          </View>

          <View style={desktop ? styles.desktopRow : undefined}>
            <Gallery product={product} variant={variant} desktop={desktop} />
            {info}
          </View>

          {product.related.length > 0 && (
            <FadeInUp delay={460} style={styles.related}>
              <Text style={styles.sectionTitle}>{t('product.related')}</Text>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.rail}>
                {product.related.map((p, i) => (
                  <FadeInUp key={p.id} axis="start" distance={24} delay={500 + stagger(i, 60)} style={{ width: desktop ? 240 : 170 }}>
                    <ProductCard product={p} currency={currency} />
                  </FadeInUp>
                ))}
              </ScrollView>
            </FadeInUp>
          )}
        </View>
      </ScrollView>

      {!desktop && frame && (
        <FadeInUp delay={200} distance={40} style={styles.bottomBar}>
          <View style={styles.bottomPrice}>
            {priceBlock}
            <QuantityStepper value={quantity} onChange={setQuantity} />
          </View>
          {actions}
          {addError ? <Text style={styles.error}>{t('product.addError')}</Text> : null}
        </FadeInUp>
      )}

      {!desktop && !frame && shelfBar && (
        <FadeInUp delay={200} distance={40} style={styles.bottomBar}>
          <View style={styles.shelfTotal}>
            <Text style={styles.label}>{t('shelf.total')}</Text>
            <Text style={styles.price}>{shelfBar.total > 0 ? formatPrice(shelfBar.total, currency) : '—'}</Text>
          </View>
          <Button label={t('shelf.addToCart')} onPress={shelfBar.add} disabled={!shelfBar.ready} />
        </FadeInUp>
      )}

      {added && <AddedToCart label={t('product.added')} onDone={goToCart} />}
    </SafeAreaView>
  );
}

/** Big photo of the selected color: cross-fades (with a slight zoom) when the color changes, and floats gently. */
function Gallery({ product, variant, desktop }: { product: ProductDetail; variant: Variant | undefined; desktop: boolean }) {
  const reduced = useReducedMotion();
  const uri = variant?.image_url ?? product.image_url;
  const [faded, setFaded] = useState(uri);
  const fade = useAnimValue(0);
  // Reduced motion swaps the photo at once; otherwise the old one fades out first.
  const shown = reduced ? uri : faded;

  useEffect(() => {
    if (reduced || uri === faded) return;
    const out = Animated.timing(fade, { toValue: 0, duration: 160, easing: Easing.in(Easing.quad), useNativeDriver: useNative });
    out.start(() => setFaded(uri));
    return () => out.stop();
  }, [uri, faded, reduced, fade]);

  const reveal = () =>
    reduced ? fade.setValue(1) : Animated.timing(fade, { toValue: 1, duration: 380, easing: Easing.out(Easing.cubic), useNativeDriver: useNative }).start();

  return (
    <FadeInUp fromScale={0.96} style={[styles.gallery, desktop && styles.galleryDesktop]}>
      <Float distance={5} duration={3600}>
        {shown ? (
          <Animated.Image
            key={shown}
            source={{ uri: shown }}
            onLoad={reveal}
            resizeMode="contain"
            accessibilityLabel={product.name}
            style={[
              styles.galleryImage,
              { opacity: fade, transform: [{ scale: fade.interpolate({ inputRange: [0, 1], outputRange: [0.94, 1] }) }] },
            ]}
          />
        ) : (
          <KindIcon kind={product.kind} size={180} />
        )}
      </Float>
    </FadeInUp>
  );
}

function Swatch({ variant, faded, selected, onPress }: { variant: Variant; faded: boolean; selected: boolean; onPress: () => void }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const on = useAnimValue(selected ? 1 : 0);
  useEffect(() => {
    if (reduced) on.setValue(selected ? 1 : 0);
    else Animated.spring(on, { toValue: selected ? 1 : 0, speed: 18, bounciness: 10, useNativeDriver: useNative }).start();
  }, [selected, reduced, on]);

  return (
    <PressableScale
      onPress={onPress}
      accessibilityRole="radio"
      accessibilityState={{ selected }}
      accessibilityLabel={t('product.colorA11y', { name: variant.color_name }) + (faded ? `، ${t('stock.soldOut')}` : '')}
      style={styles.swatch}>
      <Animated.View style={[styles.swatchRing, { opacity: on, transform: [{ scale: on.interpolate({ inputRange: [0, 1], outputRange: [0.7, 1] }) }] }]} />
      <View style={[styles.swatchDot, { backgroundColor: variant.color_hex }, faded && styles.swatchFaded]} />
    </PressableScale>
  );
}

function Pill({ text, tone }: { text: string; tone: 'danger' | 'navy' | 'warn' }) {
  return (
    <View style={[styles.pill, { backgroundColor: colors[tone] }]}>
      <Text style={styles.pillText}>{text}</Text>
    </View>
  );
}

function PageSkeleton({ desktop }: { desktop: boolean }) {
  const { t } = useTranslation();
  return (
    <View style={[styles.inner, styles.content, desktop && styles.desktopRow]}>
      <Skeleton style={[styles.gallery, desktop && styles.galleryDesktop]} />
      <View style={[styles.info, styles.skeletonInfo]}>
        <GlassesLoader size={100} accessibilityLabel={t('animations.loading')} />
        <Skeleton style={styles.skeletonLine} />
        <Skeleton style={[styles.skeletonLine, { width: '60%' }]} />
        <Skeleton style={[styles.skeletonLine, { width: '40%' }]} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingBottom: 32 },
  contentPhone: { paddingBottom: 180 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center' },
  topBar: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 12, paddingHorizontal: 0 },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  desktopRow: { flexDirection: 'row', gap: 40, alignItems: 'flex-start' },
  gallery: { aspectRatio: 1.3, borderRadius: 20, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center', marginBottom: 16 },
  galleryDesktop: { flex: 1.2, aspectRatio: 1.1 },
  galleryImage: { width: 300, height: 200, maxWidth: '100%' },
  info: { flex: 1, gap: 16 },
  // Latin brand name, kept at the reading start above the Arabic name.
  brand: { fontSize: 13, fontWeight: '600', color: colors.muted, writingDirection: 'rtl' },
  name: { fontSize: 22, fontWeight: '700', color: colors.navy },
  badges: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
  pillText: { fontSize: 12, fontWeight: '700', color: colors.background },
  priceRow: { flexDirection: 'row', alignItems: 'baseline', gap: 10 },
  price: { fontSize: 22, fontWeight: '700', color: colors.navy, writingDirection: 'ltr' },
  oldPrice: { fontSize: 14, color: colors.muted, textDecorationLine: 'line-through', writingDirection: 'ltr' },
  block: { gap: 8 },
  label: { fontSize: 13, color: colors.muted },
  swatches: { flexDirection: 'row', gap: 10, flexWrap: 'wrap' },
  swatch: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  swatchRing: { position: 'absolute', width: 40, height: 40, borderRadius: 20, borderWidth: 2, borderColor: colors.teal },
  swatchDot: { width: 28, height: 28, borderRadius: 14, borderWidth: 1, borderColor: colors.border },
  swatchFaded: { opacity: 0.35 },
  soldOut: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 8 },
  soldOutText: { fontSize: 13, fontWeight: '600', color: colors.navy },
  specs: { flexDirection: 'row', gap: 24, flexWrap: 'wrap' },
  spec: { gap: 6, alignItems: 'flex-start' },
  sectionTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  description: { fontSize: 15, lineHeight: 26, color: colors.foreground },
  panel: { gap: 10, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 16 },
  note: { fontSize: 12, color: colors.muted },
  error: { fontSize: 13, color: colors.danger },
  actions: { flexDirection: 'row', gap: 10 },
  actionsDesktop: { flexDirection: 'column' },
  actionMain: { flex: 1 },
  related: { marginTop: 32, gap: 12 },
  rail: { gap: 12, paddingVertical: 4, paddingHorizontal: 2 },
  bottomBar: {
    position: 'absolute',
    bottom: 0,
    left: 0,
    right: 0,
    backgroundColor: colors.background,
    paddingHorizontal: 16,
    paddingTop: 12,
    paddingBottom: 16,
    gap: 10,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    shadowColor: colors.navy,
    shadowOpacity: 0.08,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: -4 },
    elevation: 8,
  },
  shelfTotal: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  bottomPrice: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  quantityRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  status: { alignItems: 'center', paddingVertical: 48, gap: 12, paddingHorizontal: 24 },
  statusText: { fontSize: 15, color: colors.muted, textAlign: 'center' },
  skeletonInfo: { paddingTop: 8 },
  skeletonLine: { height: 16 },
});
