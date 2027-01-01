import { router, useFocusEffect } from 'expo-router';
import { useCallback, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Image, Platform, ScrollView, StyleSheet, View, type ViewStyle } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { GlassesLoader } from '@/components/animations/BanaLottie';
import BranchPicker from '@/components/BranchPicker';
import Button from '@/components/Button';
import CouponBox from '@/components/CouponBox';
import Field from '@/components/Field';
import { KindIcon, MapPinIcon, PaymentIcon, PlusIcon, ShopFrontIcon, TruckIcon } from '@/components/icons';
import { FadeInUp, PressableScale, stagger } from '@/components/motion';
import Notice from '@/components/Notice';
import ScreenHeader from '@/components/ScreenHeader';
import SelectCard from '@/components/SelectCard';
import StateView from '@/components/StateView';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, getAddresses, getAvailability, getCheckoutOptions, placeOrder, quoteCart, type Address, type CheckoutBranch, type CheckoutOptions, type CouponQuote, type OrderItemInput } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { cart, lineUnitTotal, useCart, type CartLine } from '@/lib/cart';
import { deliveryFee } from '@/lib/delivery';
import { formatPrice } from '@/lib/money';
import { usableHere } from '@/lib/pay';
import { colors } from '@/theme/colors';

// The web summary column stays in view while the options scroll (react-native-web passes `sticky` through).
const sticky = (Platform.OS === 'web' ? { position: 'sticky', top: 16 } : {}) as ViewStyle;

const rxPayload = (rx: NonNullable<NonNullable<CartLine['lens']>['rx']>): NonNullable<NonNullable<OrderItemInput['lens']>['rx']> =>
  rx.mode === 'later' ? { mode: 'later' } : rx.mode === 'saved' ? { mode: 'saved', prescription_id: rx.prescriptionId } : { mode: 'manual', prescription: rx.prescription, consent: rx.consent };

/** Only ids and choices are sent: the server prices everything again. */
const toItem = (line: CartLine): OrderItemInput => ({
  variant_id: line.variant.id,
  ...(line.eye ? { eye: line.eye } : {}),
  ...(line.prescriptionId ? { prescription_id: line.prescriptionId } : {}),
  quantity: line.quantity,
  ...(line.lens
    ? {
        lens: {
          type_id: line.lens.typeId,
          addon_ids: line.lens.addons.map((a) => a.id),
          ...(line.lens.rx ? { rx: rxPayload(line.lens.rx) } : {}),
        },
      }
    : {}),
});

type Load = { status: 'loading' } | { status: 'error' } | { status: 'ready'; options: CheckoutOptions; addresses: Address[] };

// Mirrors the server's limit on one order.
const MAX_LINES = 100;

export default function CheckoutScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const lines = useCart();
  const [load, setLoad] = useState<Load>({ status: 'loading' });
  const [fulfillment, setFulfillment] = useState<'delivery' | 'pickup'>('delivery');
  const [addressId, setAddressId] = useState<number | null>(null);
  const [branchId, setBranchId] = useState<number | null>(null);
  const [branches, setBranches] = useState<CheckoutBranch[]>([]);
  const [method, setMethod] = useState<string | null>(null);
  const [notes, setNotes] = useState('');
  // A quote holds only for the cart it was made for.
  const [quoted, setQuoted] = useState<{ lines: CartLine[]; quote: CouponQuote } | null>(null);
  const [couponError, setCouponError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [tried, setTried] = useState(false);
  const knownIds = useRef<Set<number> | null>(null);

  const [repriced, setRepriced] = useState(false);

  const fetchAll = useCallback(() => {
    const items = lines.map((l) => ({ variant_id: l.variant.id, quantity: l.quantity }));
    // A discount may have started or ended since the items were added: show what will really be charged.
    const priced = lines.slice(0, MAX_LINES);
    if (priced.length > 0) {
      void quoteCart(priced.map(toItem)).then(
        (quote) => {
          if (cart.reprice(priced.map((l) => l.id), quote.lines)) setRepriced(true);
        },
        // The order itself reports what is wrong with a line.
        () => {},
      );
    }
    void Promise.all([getCheckoutOptions(), getAddresses(), items.length > 0 ? getAvailability(items.slice(0, MAX_LINES)) : []]).then(
      ([options, addresses, available]) => {
        setBranches(available);
        setLoad({ status: 'ready', options, addresses });
        // An address added on the addresses screen is picked on return; otherwise keep the choice, else the default.
        const added = knownIds.current ? addresses.filter((a) => !knownIds.current?.has(a.id)) : [];
        knownIds.current = new Set(addresses.map((a) => a.id));
        setAddressId((current) =>
          added.length > 0
            ? added[added.length - 1].id
            : addresses.some((a) => a.id === current)
              ? current
              : ((addresses.find((a) => a.is_default && a.deliverable) ?? addresses.find((a) => a.deliverable))?.id ?? null),
        );
      },
      () => setLoad((cur) => (cur.status === 'ready' ? cur : { status: 'error' })),
    );
  }, [lines]);

  // Reload on every focus: coming back from "add address" must show the new address at once.
  useFocusEffect(
    useCallback(() => {
      if (status === 'signedIn') fetchAll();
    }, [status, fetchAll]),
  );

  const retry = () => {
    setLoad({ status: 'loading' });
    fetchAll();
  };

  const currency = lines[0]?.currency;
  const count = lines.reduce((n, l) => n + l.quantity, 0);
  const total = lines.reduce((sum, l) => sum + lineUnitTotal(l) * l.quantity, 0);
  const estimated = lines.some((l) => l.estimated);
  const coupon = quoted?.lines === lines ? quoted.quote : null;
  // The cart changed after the code was applied (a price update or a quantity): it must be checked again.
  const couponStale = quoted !== null && coupon === null;
  // With a code, the server's figures: they are what the order will charge.
  const subtotal = coupon ? coupon.subtotal : total;
  const afterCoupon = subtotal - (coupon?.discount ?? 0);
  const options = load.status === 'ready' ? load.options : null;
  const rules = options?.delivery;
  const fee = fulfillment === 'delivery' && rules ? deliveryFee(rules, afterCoupon) : 0;
  const toPay = afterCoupon + fee;
  const addresses = load.status === 'ready' ? load.addresses : [];
  const methods = (options?.payment_methods ?? []).filter((m) => (m.fulfillment === null || m.fulfillment === fulfillment) && usableHere(m));
  const chosen = methods.find((m) => m.key === method) ?? methods[0];
  // Pickup only from branches that allow it. The order needs a chosen branch that has everything.
  const offered = branches.filter((b) => fulfillment === 'delivery' || b.allows_pickup);
  const complete = offered.filter((b) => b.missing.length === 0);
  // When only one branch has everything there is nothing to choose.
  const branch = offered.find((b) => b.id === branchId) ?? (complete.length === 1 ? complete[0] : undefined);
  const canPlace = !busy && lines.length > 0 && Boolean(chosen) && branch?.missing.length === 0 && (fulfillment === 'pickup' || Boolean(addresses.find((a) => a.id === addressId)?.deliverable));
  const nameOf = (variantId: number) => lines.find((l) => l.variant.id === variantId)?.product.name ?? '';

  // Why the order cannot be sent yet, in the order the screen shows it.
  const address = addresses.find((a) => a.id === addressId);
  const problem =
    fulfillment === 'delivery' && !address
      ? t(addresses.length === 0 ? 'checkout.noAddress' : 'checkout.need.address')
      : fulfillment === 'delivery' && !address?.deliverable
        ? t('checkout.need.city')
        : !branch
          ? t(offered.length === 0 ? 'checkout.noBranch' : 'checkout.chooseBranch')
          : branch.missing.length > 0
            ? t('checkout.chooseOther', { names: branch.missing.map(nameOf).join('، ') })
            : !chosen
              ? t('checkout.need.payment')
              : null;

  const submit = async () => {
    setTried(true);
    if (!chosen || !canPlace) return;
    setBusy(true);
    setError(null);
    try {
      const order = await placeOrder({
        fulfillment,
        ...(fulfillment === 'delivery' ? { address_id: addressId ?? undefined, delivery_fee: fee } : {}),
        branch_id: branch?.id,
        payment_method: chosen.key,
        notes: notes.trim() || undefined,
        coupon: coupon?.coupon,
        items: lines.map(toItem),
      });
      cart.clear();
      router.replace({ pathname: '/order/[number]', params: { number: order.number, placed: '1', ...(chosen.online && order.due_now > 0 ? { pay: chosen.key } : {}) } });
    } catch (e) {
      const field = e instanceof ApiError && e.status === 422 ? Object.keys(e.errors).find((k) => k.startsWith('items')) : undefined;
      const line = lines[Number(field?.split('.')[1] ?? NaN)];
      // The code may have run out since it was applied: drop it and say why.
      const refused = e instanceof ApiError ? e.errors.coupon?.[0] : undefined;
      if (refused) {
        setQuoted(null);
        setCouponError(refused);
      }
      // Said in the server's words: the fee or the delivery cities changed while this screen was open.
      const delivery = e instanceof ApiError ? (e.errors.delivery_fee?.[0] ?? e.errors.address_id?.[0]) : undefined;
      setError(
        (refused ?? delivery)
          ? (refused ?? delivery ?? null)
          : line
          ? t('checkout.lineError', { name: line.product.name })
          : field === 'items'
            ? t(lines.length > MAX_LINES ? 'checkout.tooMany' : 'checkout.unavailable', { count: MAX_LINES })
            : t('checkout.error'),
      );
      // Stock may have moved since the branches were listed.
      if (field || delivery) fetchAll();
    } finally {
      setBusy(false);
    }
  };

  const header = <ScreenHeader title={t('checkout.title')} back="/cart" />;

  if (status !== 'signedIn' || lines.length === 0 || load.status !== 'ready') {
    return (
      <SafeAreaView style={styles.safe}>
        <ScrollView contentContainerStyle={styles.content}>
          <View style={styles.inner}>
            {header}
            {status === 'signedOut' ? (
              <StateView
                title={t('checkout.loginNeeded')}
                action={{ label: t('checkout.login'), onPress: () => router.replace({ pathname: '/account', params: { next: '/checkout' } }) }}
              />
            ) : lines.length === 0 ? (
              <StateView title={t('cart.empty')} hint={t('cart.emptyHint')} action={{ label: t('cart.browse'), onPress: () => router.replace('/store') }} />
            ) : load.status === 'error' ? (
              <StateView title={t('common.loadError')} action={{ label: t('common.retry'), onPress: retry }} />
            ) : (
              <View style={styles.loader}>
                <GlassesLoader size={140} />
                <Text style={styles.muted}>{t('animations.loading')}</Text>
              </View>
            )}
          </View>
        </ScrollView>
      </SafeAreaView>
    );
  }

  const fulfillments = [
    { key: 'delivery', Icon: TruckIcon, title: t('checkout.delivery'), hint: t('checkout.deliveryHint') },
    { key: 'pickup', Icon: ShopFrontIcon, title: t('checkout.pickup'), hint: t('checkout.pickupHint') },
  ] as const;

  const form = (
    <View style={styles.form}>
      <Section title={t('checkout.fulfillment')} delay={60}>
        <View style={[styles.cards, desktop && styles.cardsRow]}>
          {fulfillments.map(({ key, Icon, title, hint }) => (
            <View key={key} style={desktop ? styles.flex : undefined}>
              <SelectCard selected={fulfillment === key} onPress={() => setFulfillment(key)} icon={<Icon size={28} />}>
                <Text style={styles.cardTitle}>{title}</Text>
                <Text style={styles.small}>{hint}</Text>
              </SelectCard>
            </View>
          ))}
        </View>
      </Section>

      {fulfillment === 'delivery' ? (
        <Section title={t('checkout.address')} delay={120}>
          {rules && rules.cities.length > 0 ? <Text style={styles.small}>{t('checkout.cities', { cities: rules.cities.join('، ') })}</Text> : null}
          <View style={[styles.cards, desktop && styles.cardsRow]}>
            {addresses.length === 0 ? <Text style={[styles.muted, styles.full]}>{t('checkout.noAddress')}</Text> : null}
            {addresses.map((a, i) => (
              <FadeInUp key={a.id} delay={stagger(i, 50)} style={desktop ? styles.half : undefined}>
                <SelectCard compact selected={a.id === addressId} onPress={() => setAddressId(a.id)} icon={<MapPinIcon size={26} />}>
                  <Text style={styles.cardTitle}>{a.label || a.city}</Text>
                  <Text style={styles.small} numberOfLines={2}>
                    {[a.city, a.district, a.street].filter(Boolean).join('، ')}
                  </Text>
                  {!a.deliverable ? <Text style={styles.outside}>{t('checkout.notDeliverable')}</Text> : null}
                </SelectCard>
              </FadeInUp>
            ))}
            <View style={desktop ? styles.half : undefined}>
              <PressableScale style={styles.addCard} onPress={() => router.push('/addresses')} accessibilityRole="button">
                <View style={styles.addIcon}>
                  <PlusIcon size={22} />
                </View>
                <Text style={styles.addText}>{t('checkout.addAddress')}</Text>
              </PressableScale>
            </View>
          </View>
        </Section>
      ) : null}

      <Section title={t(fulfillment === 'delivery' ? 'checkout.fromBranch' : 'checkout.branch')} delay={150}>
        {offered.length === 0 ? (
          <StateView
            title={t('checkout.noBranch')}
            hint={t(fulfillment === 'pickup' ? 'checkout.noPickupHint' : 'checkout.noBranchHint')}
            action={fulfillment === 'pickup' ? { label: t('checkout.useDelivery'), onPress: () => setFulfillment('delivery') } : undefined}
          />
        ) : (
          <BranchPicker branches={offered} selected={branch?.id ?? null} onSelect={setBranchId} nameOf={nameOf} />
        )}
      </Section>

      <Section title={t('checkout.payment')} delay={180}>
        <View style={[styles.cards, desktop && styles.cardsRow]}>
          {methods.map((m, i) => (
            <FadeInUp key={m.key} delay={stagger(i, 50)} style={desktop ? styles.half : undefined}>
              <SelectCard compact selected={m.key === chosen?.key} onPress={() => setMethod(m.key)} icon={<PaymentIcon method={m.key} size={26} />}>
                <Text style={styles.cardTitle}>{m.name}</Text>
                {m.deposit_percent > 0 ? <Text style={styles.tag}>{t('checkout.deposit', { percent: m.deposit_percent })}</Text> : null}
              </SelectCard>
            </FadeInUp>
          ))}
        </View>
      </Section>

      <FadeInUp delay={240}>
        <Field label={t('checkout.notes')} value={notes} onChangeText={setNotes} maxLength={500} multiline style={styles.notes} />
      </FadeInUp>
    </View>
  );

  const totalValue = currency ? formatPrice(toPay, currency) : '';

  const summary = (
    <View style={styles.summary}>
      <View style={styles.summaryHead}>
        <Text style={styles.sectionTitle}>{t('checkout.summary')}</Text>
        <Text style={styles.small}>{t('cart.count', { count })}</Text>
      </View>
      {lines.map((line) => (
        <View key={line.id} style={styles.line}>
          <View style={styles.thumb}>
            {line.variant.image_url ? <Image source={{ uri: line.variant.image_url }} style={styles.thumbImage} resizeMode="contain" /> : <KindIcon kind={line.kind ?? 'frame'} size={40} />}
          </View>
          <View style={styles.flex}>
            <Text style={styles.lineName} numberOfLines={1}>
              {line.product.name}
            </Text>
            <Text style={styles.small} numberOfLines={1}>
              {[line.variant.color_name, line.lens ? line.lens.typeName : (line.kind ?? 'frame') === 'frame' ? t('cart.frameOnly') : null].filter(Boolean).join(' · ')} × {line.quantity}
            </Text>
          </View>
          <Text style={styles.linePrice}>{formatPrice(lineUnitTotal(line) * line.quantity, line.currency)}</Text>
        </View>
      ))}
      <View style={styles.divider} />
      {repriced ? <Text style={styles.small}>{t('checkout.repriced')}</Text> : null}
      <CouponBox
        items={() => lines.map(toItem)}
        applied={coupon}
        onApply={(quote) => setQuoted(quote ? { lines, quote } : null)}
        error={couponError ?? (couponStale ? t('checkout.couponReapply') : null)}
        onError={setCouponError}
      />
      {currency && (coupon || fulfillment === 'delivery') ? (
        <View style={styles.totalRow}>
          <Text style={styles.small}>{t('checkout.subtotal')}</Text>
          <Text style={styles.linePrice}>{formatPrice(subtotal, currency)}</Text>
        </View>
      ) : null}
      {coupon && currency ? (
        <View style={styles.totalRow}>
          <Text style={styles.small}>{t('checkout.discount')}</Text>
          <Text style={styles.discount}>{formatPrice(-coupon.discount, currency)}</Text>
        </View>
      ) : null}
      {currency && fulfillment === 'delivery' ? (
        <FadeInUp key={fee} distance={4} duration={200} style={styles.feeBlock}>
          <View style={styles.totalRow}>
            <Text style={styles.small}>{t('checkout.deliveryFee')}</Text>
            <Text style={styles.linePrice}>{fee > 0 ? formatPrice(fee, currency) : t('checkout.free')}</Text>
          </View>
          {fee > 0 && rules && rules.free_from !== null ? <Text style={styles.small}>{t('checkout.freeFrom', { amount: formatPrice(rules.free_from, currency) })}</Text> : null}
        </FadeInUp>
      ) : null}
      <View style={styles.totalRow}>
        <Text style={styles.sectionTitle}>{t('checkout.total')}</Text>
        <Text style={styles.total}>{totalValue}</Text>
      </View>
      {estimated ? <Text style={styles.small}>{t('checkout.estimatedNote')}</Text> : null}
      <Text style={styles.small}>{t(!chosen?.online ? 'checkout.paymentNote' : estimated ? 'checkout.paymentLater' : 'checkout.paymentOnline')}</Text>
    </View>
  );

  const errorLine = tried && problem ? (
    <Notice text={problem} />
  ) : error ? (
    <FadeInUp distance={4} duration={200}>
      <Text style={styles.error}>{error}</Text>
    </FadeInUp>
  ) : null;
  const confirm = <Button label={busy ? t('checkout.placing') : t(chosen?.online && !estimated ? 'checkout.placeAndPay' : 'checkout.place')} onPress={submit} disabled={busy} style={desktop ? undefined : styles.flex} />;

  if (desktop) {
    return (
      <SafeAreaView style={styles.safe}>
        <ScrollView contentContainerStyle={[styles.content, styles.contentWide]} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" automaticallyAdjustKeyboardInsets>
          <View style={styles.inner}>
            {header}
            <View style={styles.desktopRow}>
              <View style={styles.flex}>{form}</View>
              <FadeInUp axis="start" distance={24} delay={120} style={[styles.aside, sticky]}>
                {summary}
                {errorLine}
                {confirm}
              </FadeInUp>
            </View>
          </View>
        </ScrollView>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <ScrollView contentContainerStyle={[styles.content, styles.contentPhone]} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" automaticallyAdjustKeyboardInsets>
        <View style={styles.inner}>
          {header}
          {form}
          <FadeInUp delay={300}>{summary}</FadeInUp>
        </View>
      </ScrollView>
      <View style={styles.bottomBar}>
        {errorLine}
        <View style={styles.barRow}>
          <View>
            <Text style={styles.small}>{t('checkout.total')}</Text>
            <Text style={styles.total}>{totalValue}</Text>
          </View>
          {confirm}
        </View>
      </View>
    </SafeAreaView>
  );
}

function Section({ title, delay, children }: { title: string; delay: number; children: ReactNode }) {
  return (
    <FadeInUp delay={delay} style={styles.section}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {children}
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 32 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24 },
  // Room for the sticky bottom bar.
  contentPhone: { paddingBottom: 150 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', gap: 16 },
  loader: { alignItems: 'center', gap: 8, paddingVertical: 60 },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'center' },
  small: { fontSize: 13, color: colors.muted },
  error: { fontSize: 14, color: colors.danger, textAlign: 'center' },
  form: { gap: 24 },
  section: { gap: 12 },
  sectionTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  cards: { gap: 10 },
  cardsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  half: { width: '48.8%' },
  full: { width: '100%' },
  cardTitle: { fontSize: 15, fontWeight: '700', color: colors.foreground },
  tag: { alignSelf: 'flex-start', marginTop: 4, fontSize: 12, color: colors.navy, backgroundColor: colors.surface, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2, overflow: 'hidden' },
  addCard: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 16, borderWidth: 1.5, borderStyle: 'dashed', borderColor: colors.border, minHeight: 72 },
  addIcon: { width: 52, height: 52, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  addText: { fontSize: 15, fontWeight: '500', color: colors.navy },
  notes: { minHeight: 88, paddingTop: 12, textAlignVertical: 'top' },
  summary: { gap: 12, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  summaryHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'baseline' },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  thumb: { width: 56, height: 44, borderRadius: 10, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  thumbImage: { width: 50, height: 34 },
  lineName: { fontSize: 14, fontWeight: '600', color: colors.foreground },
  linePrice: { fontSize: 14, fontWeight: '600', color: colors.navy },
  discount: { fontSize: 14, fontWeight: '700', color: colors.danger, writingDirection: 'ltr' },
  feeBlock: { gap: 4 },
  outside: { fontSize: 13, color: colors.danger, marginTop: 2 },
  divider: { height: 1, backgroundColor: colors.border },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  total: { fontSize: 20, fontWeight: '700', color: colors.navy },
  desktopRow: { flexDirection: 'row', gap: 32, alignItems: 'flex-start' },
  aside: { width: 380, gap: 12 },
  bottomBar: {
    position: 'absolute',
    bottom: 0,
    left: 0,
    right: 0,
    gap: 8,
    backgroundColor: colors.background,
    paddingHorizontal: 16,
    paddingTop: 12,
    paddingBottom: 16,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    shadowColor: colors.navy,
    shadowOpacity: 0.08,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: -4 },
    elevation: 8,
  },
  barRow: { flexDirection: 'row', alignItems: 'center', gap: 16 },
});
