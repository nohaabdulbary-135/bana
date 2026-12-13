import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, View } from 'react-native';

import { BlinkEmpty } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import ChatHelp from '@/components/ChatHelp';
import Chip from '@/components/Chip';
import { MinusIcon, PlusIcon } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger } from '@/components/motion';
import SelectCard from '@/components/SelectCard';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { getPrescriptions, type Currency, type Prescription, type ProductDetail, type Variant } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { cart, MAX_QUANTITY } from '@/lib/cart';
import { formatDate } from '@/lib/date';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

const FIELDS = ['sph', 'cyl', 'axis', 'add'] as const;
type Field = (typeof FIELDS)[number];
type Picks = Partial<Record<Field, number | null>>;
type Eye = 'right' | 'left';
type Choice = { picks: Picks; boxes: number };

const isCorrective = (v: Variant) => Boolean(v.sph || v.cyl || v.add);
const fieldText = (field: Field, value: number) => (field === 'axis' ? `${value}°` : `${value > 0 ? '+' : ''}${value.toFixed(2)}`);
const powerText = (v: Variant) => FIELDS.flatMap((f) => (v[f] === null ? [] : [`${f.toUpperCase()} ${fieldText(f, v[f])}`])).join(' ');

/** Walk the power fields in order: each pick narrows the next; a field with one possible value picks itself. */
function resolve(variants: Variant[], picks: Picks) {
  let left = variants;
  const rows: { field: Field; options: number[]; value: number | undefined }[] = [];
  for (const field of FIELDS) {
    const options = [...new Set(left.map((v) => v[field]).filter((x): x is number => x !== null))].sort((a, b) => a - b);
    if (options.length === 0) continue;
    const value = options.length === 1 ? options[0] : options.find((o) => o === picks[field]);
    rows.push({ field, options, value });
    if (value === undefined) return { rows, variant: undefined };
    left = left.filter((v) => v[field] === value);
  }
  return { rows, variant: left[0] };
}

/** What a phone's fixed bottom bar needs to buy what is chosen above it. */
export type ShelfBar = { total: number; ready: boolean; add: () => void };

/**
 * Buying a contact lens (power and boxes per eye, plus a prescription when it corrects sight) or an accessory
 * (just a quantity). `variants` are those of the color or option chosen above.
 */
export default function ShelfBuy({ product, variants, currency, onAdded, onBar }: {
  product: ProductDetail;
  variants: Variant[];
  currency: Currency;
  onAdded: () => void;
  /** When given, the total and the add button are shown by the caller (a fixed bar) instead of here. */
  onBar?: (bar: ShelfBar) => void;
}) {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const perEye = product.kind === 'contact' && variants.some(isCorrective);
  const eyes: (Eye | null)[] = perEye ? ['right', 'left'] : [null];
  const [choices, setChoices] = useState<Record<string, Choice>>({});
  const [saved, setSaved] = useState<Prescription[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [rxId, setRxId] = useState<number | null>(null);

  const signedIn = status === 'signedIn';
  const loadSaved = useCallback(() => {
    if (!perEye || !signedIn) return;
    setFailed(false);
    getPrescriptions()
      .then((all) => setSaved(all.filter((p) => p.status !== 'rejected')))
      .catch(() => setFailed(true));
  }, [perEye, signedIn]);
  // On focus, so a prescription added on its own screen shows up on return.
  useFocusEffect(loadSaved);

  const choiceOf = (eye: Eye | null) => choices[eye ?? 'one'] ?? { picks: {}, boxes: 1 };
  const update = (eye: Eye | null, patch: Partial<Choice>) => setChoices((c) => ({ ...c, [eye ?? 'one']: { ...choiceOf(eye), ...patch } }));

  const lines = eyes.map((eye) => ({ eye, ...choiceOf(eye), ...resolve(variants, choiceOf(eye).picks) }));
  const wanted = lines.filter((l) => l.boxes > 0);
  const needsRx = wanted.some((l) => l.variant && isCorrective(l.variant));
  const rx = saved?.find((p) => p.id === rxId);
  const total = wanted.reduce((sum, l) => sum + (l.variant?.price ?? 0) * l.boxes, 0);
  const ready = wanted.length > 0 && wanted.every((l) => l.variant?.in_stock) && (!needsRx || Boolean(rx));

  const add = () => {
    for (const { eye, variant, boxes } of wanted) {
      if (!variant) continue;
      const label = [variant.color_name, eye ? t(`shelf.eye.${eye}`) : null, powerText(variant)].filter(Boolean).join(' · ');
      cart.add(
        {
          product: { slug: product.slug, name: product.name, brand: product.brand.name },
          variant: { id: variant.id, color_name: label, color_hex: variant.color_hex, image_url: variant.image_url ?? product.image_url },
          kind: product.kind,
          ...(eye ? { eye } : {}),
          ...(isCorrective(variant) && rx ? { prescriptionId: rx.id } : {}),
          lens: null,
          framePrice: variant.price,
          lensPrice: 0,
          addonsPrice: 0,
          estimated: false,
          currency,
        },
        boxes,
      );
    }
    onAdded();
  };

  // The bar keeps one stable handler that always runs the latest `add`.
  const addRef = useRef(add);
  useEffect(() => {
    addRef.current = add;
  });
  useEffect(() => {
    onBar?.({ total, ready, add: () => addRef.current() });
  }, [onBar, total, ready]);

  return (
    <View style={styles.wrap}>
      {perEye ? <Text style={styles.hint}>{t('shelf.perEyeHint')}</Text> : null}
      <View style={[styles.eyes, desktop && styles.eyesDesktop]}>
      {lines.map(({ eye, boxes, rows, variant }, i) => (
        <FadeInUp key={eye ?? 'one'} delay={i * 80} style={[eye ? styles.card : styles.plain, desktop && styles.eyeDesktop]}>
          {eye ? <Text style={styles.title}>{t(eye === 'right' ? 'lenses.rightEye' : 'lenses.leftEye')}</Text> : null}
          {boxes > 0 &&
            rows.map(({ field, options, value }) => (
              <View key={field} style={styles.field}>
                <Text style={styles.label}>{t(`lenses.${field}`)}</Text>
                <Rail wrap={desktop}>
                  {options.map((o) => (
                    <Chip key={o} label={fieldText(field, o)} selected={o === value} onPress={() => update(eye, { picks: { ...choiceOf(eye).picks, [field]: o } })} />
                  ))}
                </Rail>
              </View>
            ))}
          <View style={styles.qtyRow}>
            <Text style={styles.label}>{t(product.kind === 'contact' ? 'shelf.boxes' : 'cart.quantity')}</Text>
            <View style={styles.qty}>
              <PressableScale style={styles.qtyBtn} disabled={boxes >= MAX_QUANTITY} onPress={() => update(eye, { boxes: boxes + 1 })} accessibilityRole="button" accessibilityLabel={t('lenses.increase', { field: t('cart.quantity') })}>
                <PlusIcon size={18} />
              </PressableScale>
              <Text style={styles.qtyValue}>{boxes}</Text>
              <PressableScale style={styles.qtyBtn} disabled={boxes <= (eye ? 0 : 1)} onPress={() => update(eye, { boxes: boxes - 1 })} accessibilityRole="button" accessibilityLabel={t('lenses.decrease', { field: t('cart.quantity') })}>
                <MinusIcon size={18} />
              </PressableScale>
            </View>
          </View>
          {boxes > 0 && variant && !variant.in_stock && variants.some((v) => v.in_stock) ? <Text style={styles.warn}>{t('stock.soldOutNote')}</Text> : null}
        </FadeInUp>
      ))}
      </View>

      {needsRx && (
        <FadeInUp style={styles.field}>
          <Text style={styles.title}>{t('shelf.rxTitle')}</Text>
          <Text style={styles.hint}>{t(signedIn ? 'shelf.rxHint' : 'shelf.rxLogin')}</Text>
          {!signedIn ? (
            <Button variant="secondary" label={t('shelf.login')} onPress={() => router.push({ pathname: '/account', params: { next: `/product/${product.slug}`, back: '1' } })} style={desktop && styles.capped} />
          ) : (
            <>
              {failed ? (
                <View style={styles.state}>
                  <Text style={styles.warn}>{t('common.loadError')}</Text>
                  <Button variant="secondary" label={t('common.retry')} onPress={loadSaved} style={desktop && styles.capped} />
                </View>
              ) : saved === null ? (
                <>
                  <Skeleton style={styles.rxSkeleton} />
                  <Skeleton style={styles.rxSkeleton} />
                </>
              ) : saved.length === 0 ? (
                <FadeInUp style={styles.state}>
                  <BlinkEmpty size={96} />
                  <Text style={styles.title}>{t('shelf.rxEmpty')}</Text>
                </FadeInUp>
              ) : (
                saved.map((p, i) => (
                  <FadeInUp key={p.id} delay={stagger(i, 60)}>
                    <SelectCard compact selected={p.id === rxId} onPress={() => setRxId(p.id)}>
                      <Text style={styles.title}>{p.label ?? t('shelf.rxUnnamed', { date: formatDate(p.created_at) })}</Text>
                      <Text style={styles.hint}>{p.status_label}</Text>
                    </SelectCard>
                  </FadeInUp>
                ))
              )}
              <Button variant="secondary" label={t('shelf.addRx')} onPress={() => router.push({ pathname: '/prescriptions', params: { new: '1' } })} style={desktop && styles.capped} />
            </>
          )}
        </FadeInUp>
      )}

      {!onBar && total > 0 ? (
        <View style={styles.qtyRow}>
          <Text style={styles.label}>{t('shelf.total')}</Text>
          <Text style={styles.total}>{formatPrice(total, currency)}</Text>
        </View>
      ) : null}
      {onBar ? null : <Button label={t('shelf.addToCart')} onPress={add} disabled={!ready} style={desktop && styles.capped} />}

      {product.kind === 'contact' && (
        <>
          <Text style={styles.hint}>{t('shelf.disclaimer')}</Text>
          <ChatHelp />
        </>
      )}
    </View>
  );
}

/** Power choices: a swipeable row on phones, a wrapped block on desktop where there is room to see them all. */
function Rail({ wrap, children }: { wrap: boolean; children: ReactNode }) {
  return wrap ? (
    <View style={[styles.rail, styles.railWrap]}>{children}</View>
  ) : (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.rail}>
      {children}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 12 },
  eyes: { gap: 12 },
  eyesDesktop: { flexDirection: 'row', alignItems: 'flex-start' },
  eyeDesktop: { flex: 1 },
  railWrap: { flexDirection: 'row', flexWrap: 'wrap' },
  capped: { width: '100%', maxWidth: 360, alignSelf: 'flex-start' },
  state: { alignItems: 'center', gap: 8, paddingVertical: 8 },
  rxSkeleton: { height: 60, borderRadius: 14 },
  card: { gap: 10, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 14 },
  plain: { gap: 8 },
  title: { fontSize: 14, fontWeight: '700', color: colors.navy },
  field: { gap: 8 },
  label: { fontSize: 13, color: colors.muted },
  rail: { gap: 8, paddingVertical: 2 },
  hint: { fontSize: 13, color: colors.muted, lineHeight: 22 },
  warn: { fontSize: 13, color: colors.danger },
  qtyRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12 },
  qty: { flexDirection: 'row', alignItems: 'center', borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  qtyBtn: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  qtyValue: { minWidth: 28, textAlign: 'center', fontSize: 15, fontWeight: '600', color: colors.navy },
  total: { fontSize: 18, fontWeight: '700', color: colors.navy, writingDirection: 'ltr' },
});
