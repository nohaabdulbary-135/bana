import { router } from 'expo-router';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Image, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import { CheckIcon, KindIcon, LensTypeIcon, MinusIcon, PlusIcon, TrashIcon } from '@/components/icons';
import { FadeInUp, FocusFade, PressableScale, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { cart, lineUnitTotal, useCart, type CartLine, MAX_QUANTITY } from '@/lib/cart';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

const useNative = Platform.OS !== 'web';

export default function CartScreen() {
  const { t } = useTranslation();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  const lines = useCart();
  const count = lines.reduce((n, l) => n + l.quantity, 0);
  const subtotal = lines.reduce((s, l) => s + lineUnitTotal(l) * l.quantity, 0);
  const anyEstimated = lines.some((l) => l.estimated);
  const currency = lines[0]?.currency;

  if (lines.length === 0) {
    return (
      <SafeAreaView style={styles.safe} edges={['top']}>
        <FocusFade style={styles.empty}>
          <FadeInUp fromScale={0.9}>
            <BlinkEmpty size={180} />
          </FadeInUp>
          <FadeInUp delay={120}>
            <Text style={styles.emptyTitle}>{t('cart.empty')}</Text>
          </FadeInUp>
          <FadeInUp delay={200}>
            <Text style={styles.muted}>{t('cart.emptyHint')}</Text>
          </FadeInUp>
          <FadeInUp delay={280}>
            <Button label={t('cart.browse')} onPress={() => router.navigate('/store')} />
          </FadeInUp>
        </FocusFade>
      </SafeAreaView>
    );
  }

  const summary = currency && (
    <View style={styles.summary}>
      <View style={styles.row}>
        <Text style={styles.summaryLabel}>{t('cart.subtotal')}</Text>
        <FadeInUp key={subtotal} distance={6} duration={220}>
          <Text style={styles.subtotal}>{formatPrice(subtotal, currency)}</Text>
        </FadeInUp>
      </View>
      {anyEstimated ? <Text style={styles.muted}>{t('cart.fromNote')}</Text> : null}
      <Button label={t('cart.checkout')} onPress={() => router.push('/checkout')} />
    </View>
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <FocusFade>
        <ScrollView contentContainerStyle={[styles.content, breakpoint !== 'phone' && styles.contentWide]}>
          <View style={styles.inner}>
            <FadeInUp style={styles.header}>
              <Text style={styles.title}>{t('cart.title')}</Text>
              <Text style={styles.muted}>{t('cart.count', { count })}</Text>
            </FadeInUp>
            <View style={desktop ? styles.desktopRow : styles.phoneCol}>
              <View style={styles.list}>
                {lines.map((line, i) => (
                  <FadeInUp key={line.id} delay={stagger(i, 70)}>
                    <CartRow line={line} />
                  </FadeInUp>
                ))}
              </View>
              <FadeInUp delay={160} style={desktop ? styles.aside : undefined}>
                {summary}
              </FadeInUp>
            </View>
          </View>
        </ScrollView>
      </FocusFade>
    </SafeAreaView>
  );
}

/** One cart line; slides out before it is removed. Every control is its own button (nothing nested). */
function CartRow({ line }: { line: CartLine }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const out = useAnimValue(0);
  const [leaving, setLeaving] = useState(false);
  const unit = lineUnitTotal(line);
  const price = formatPrice(unit * line.quantity, line.currency);

  const remove = () => {
    setLeaving(true);
    if (reduced) return cart.remove(line.id);
    Animated.timing(out, { toValue: 1, duration: 260, easing: Easing.in(Easing.cubic), useNativeDriver: useNative }).start(() => cart.remove(line.id));
  };

  const open = () => router.push({ pathname: '/product/[slug]', params: { slug: line.product.slug } });
  const rx = line.lens?.rx;
  return (
    <Animated.View
      style={[
        styles.card,
        {
          opacity: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
          // Leaves towards the reading end (left in Arabic).
          transform: [{ translateX: out.interpolate({ inputRange: [0, 1], outputRange: [0, -60] }) }, { scale: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0.96] }) }],
        },
      ]}>
      <PressableScale style={styles.thumb} onPress={open} accessibilityRole="button" accessibilityLabel={line.product.name}>
        {line.variant.image_url ? <Image source={{ uri: line.variant.image_url }} style={styles.thumbImage} resizeMode="contain" accessibilityLabel={line.product.name} /> : <KindIcon kind={line.kind ?? 'frame'} size={64} />}
      </PressableScale>
      <View style={styles.info}>
        <PressableScale onPress={open} accessibilityRole="button">
        <Text style={styles.brand}>{line.product.brand}</Text>
        <Text style={styles.name} numberOfLines={1}>
          {line.product.name}
        </Text>
        <View style={styles.inline}>
          <View style={[styles.dot, { backgroundColor: line.variant.color_hex }]} />
          <Text style={styles.small}>{line.variant.color_name}</Text>
        </View>
        {(line.kind ?? 'frame') === 'frame' && (
        <View style={styles.inline}>
          <LensTypeIcon icon={line.lens?.icon ?? 'none'} size={16} />
          <Text style={styles.small}>{line.lens ? line.lens.typeName : t('cart.frameOnly')}</Text>
        </View>
        )}
        {rx ? (
          <View style={styles.inline}>
            <CheckIcon size={16} />
            <Text style={styles.small}>{rx.mode === 'manual' ? t('lenses.rxEntered') : t('lenses.rxLaterShort')}</Text>
          </View>
        ) : null}
        {line.lens && line.lens.addons.length > 0 ? <Text style={styles.small}>{line.lens.addons.map((a) => a.name).join('، ')}</Text> : null}
        </PressableScale>

        <View style={styles.footer}>
          <View style={styles.qty}>
            <PressableScale
              style={styles.qtyBtn}
              onPress={() => cart.setQuantity(line.id, line.quantity + 1)}
              disabled={leaving || line.quantity >= MAX_QUANTITY}
              accessibilityRole="button"
              accessibilityLabel={t('lenses.increase', { field: t('cart.quantity') })}>
              <PlusIcon size={16} />
            </PressableScale>
            <FadeInUp key={line.quantity} distance={4} duration={160}>
              <Text style={styles.qtyValue} accessibilityLabel={`${t('cart.quantity')} ${line.quantity}`}>
                {line.quantity}
              </Text>
            </FadeInUp>
            <PressableScale
              style={styles.qtyBtn}
              onPress={() => cart.setQuantity(line.id, line.quantity - 1)}
              disabled={leaving || line.quantity <= 1}
              accessibilityRole="button"
              accessibilityLabel={t('lenses.decrease', { field: t('cart.quantity') })}>
              <MinusIcon size={16} />
            </PressableScale>
          </View>
          <Text style={styles.price}>{line.estimated ? t('lenses.from', { price }) : price}</Text>
        </View>
      </View>
      <PressableScale style={styles.remove} onPress={remove} disabled={leaving} accessibilityRole="button" accessibilityLabel={t('cart.remove')}>
        <TrashIcon size={18} />
      </PressableScale>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 32 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center' },
  header: { flexDirection: 'row', alignItems: 'baseline', gap: 10, marginBottom: 12 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  muted: { fontSize: 13, color: colors.muted, textAlign: 'center' },
  small: { fontSize: 12, color: colors.muted },
  desktopRow: { flexDirection: 'row', gap: 32, alignItems: 'flex-start' },
  phoneCol: { gap: 16 },
  list: { flex: 1, gap: 12 },
  aside: { width: 360 },
  card: { flexDirection: 'row', gap: 12, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 12 },
  thumb: { width: 96, height: 80, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  thumbImage: { width: 84, height: 56 },
  info: { flex: 1, gap: 3 },
  brand: { fontSize: 11, fontWeight: '600', color: colors.muted, writingDirection: 'rtl' },
  name: { fontSize: 15, fontWeight: '700', color: colors.foreground },
  inline: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  dot: { width: 12, height: 12, borderRadius: 6, borderWidth: 1, borderColor: colors.border },
  footer: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 6 },
  qty: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 10, backgroundColor: colors.surface },
  qtyBtn: { width: 34, height: 34, alignItems: 'center', justifyContent: 'center' },
  qtyValue: { fontSize: 14, fontWeight: '600', color: colors.navy, minWidth: 18, textAlign: 'center' },
  price: { fontSize: 15, fontWeight: '700', color: colors.navy },
  remove: { width: 36, height: 36, borderRadius: 10, alignItems: 'center', justifyContent: 'center', alignSelf: 'flex-start' },
  summary: { borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 16, gap: 12 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  summaryLabel: { fontSize: 15, fontWeight: '700', color: colors.navy },
  subtotal: { fontSize: 20, fontWeight: '700', color: colors.navy },
  empty: { alignItems: 'center', justifyContent: 'center', gap: 10, paddingHorizontal: 24 },
  emptyTitle: { fontSize: 20, fontWeight: '700', color: colors.navy, textAlign: 'center' },
});
