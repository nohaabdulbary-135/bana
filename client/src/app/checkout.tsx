import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Chip from '@/components/Chip';
import Field from '@/components/Field';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { ApiError, getAddresses, getCheckoutOptions, placeOrder, type Address, type CheckoutOptions, type OrderItemInput } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { cart, lineUnitTotal, useCart, type CartLine } from '@/lib/cart';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

const rxPayload = (rx: NonNullable<NonNullable<CartLine['lens']>['rx']>): NonNullable<NonNullable<OrderItemInput['lens']>['rx']> =>
  rx.mode === 'later' ? { mode: 'later' } : rx.mode === 'saved' ? { mode: 'saved', prescription_id: rx.prescriptionId } : { mode: 'manual', prescription: rx.prescription };

/** Only ids and choices are sent: the server prices everything again. */
const toItem = (line: CartLine): OrderItemInput => ({
  variant_id: line.variant.id,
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

export default function CheckoutScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const lines = useCart();
  const [options, setOptions] = useState<CheckoutOptions | null>(null);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [fulfillment, setFulfillment] = useState<'delivery' | 'pickup'>('delivery');
  const [addressId, setAddressId] = useState<number | null>(null);
  const [branchId, setBranchId] = useState<number | null>(null);
  const [method, setMethod] = useState<string | null>(null);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (status !== 'signedIn') return;
    void Promise.all([getCheckoutOptions(), getAddresses()]).then(
      ([opts, list]) => {
        setOptions(opts);
        setAddresses(list);
        setAddressId(list.find((a) => a.is_default)?.id ?? list[0]?.id ?? null);
        setBranchId(opts.branches[0]?.id ?? null);
      },
      () => setError(t('checkout.error')),
    );
  }, [status, t]);

  const currency = lines[0]?.currency;
  const total = lines.reduce((sum, l) => sum + lineUnitTotal(l) * l.quantity, 0);
  const estimated = lines.some((l) => l.estimated);
  const methods = (options?.payment_methods ?? []).filter((m) => m.fulfillment === null || m.fulfillment === fulfillment);
  const chosen = methods.find((m) => m.key === method) ?? methods[0];
  const canPlace = !busy && lines.length > 0 && chosen && (fulfillment === 'delivery' ? addressId !== null : branchId !== null);

  const submit = async () => {
    if (!chosen) return;
    setBusy(true);
    setError(null);
    try {
      const order = await placeOrder({
        fulfillment,
        ...(fulfillment === 'delivery' ? { address_id: addressId ?? undefined } : { branch_id: branchId ?? undefined }),
        payment_method: chosen.key,
        notes: notes.trim() || undefined,
        items: lines.map(toItem),
      });
      cart.clear();
      router.replace({ pathname: '/order/[number]', params: { number: order.number, placed: '1' } });
    } catch (e) {
      setError(e instanceof ApiError && e.status === 422 && e.errors.items?.[0] ? t('checkout.unavailable') : t('checkout.error'));
    } finally {
      setBusy(false);
    }
  };

  if (status === 'signedOut') {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={styles.column}>
          <BackButton fallback="/cart" />
          <Text style={styles.muted}>{t('checkout.loginNeeded')}</Text>
          <Button label={t('checkout.login')} onPress={() => router.replace('/account')} />
        </View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <View style={styles.column}>
          <BackButton fallback="/cart" />
          <Text style={styles.title}>{t('checkout.title')}</Text>
          {!options && !error ? <ActivityIndicator color={colors.navy} /> : null}
          {options ? (
            <>
              <Text style={styles.label}>{t('checkout.fulfillment')}</Text>
              <View style={styles.row}>
                <Chip label={t('checkout.delivery')} selected={fulfillment === 'delivery'} onPress={() => setFulfillment('delivery')} />
                <Chip label={t('checkout.pickup')} selected={fulfillment === 'pickup'} onPress={() => setFulfillment('pickup')} />
              </View>

              {fulfillment === 'delivery' ? (
                <>
                  <Text style={styles.label}>{t('checkout.address')}</Text>
                  {addresses.length === 0 ? <Text style={styles.muted}>{t('checkout.noAddress')}</Text> : null}
                  {addresses.map((a) => (
                    <Chip key={a.id} label={[a.label, a.city, a.street].filter(Boolean).join('، ')} selected={a.id === addressId} onPress={() => setAddressId(a.id)} />
                  ))}
                  <Button variant="secondary" label={t('checkout.addAddress')} onPress={() => router.push('/addresses')} />
                </>
              ) : (
                <>
                  <Text style={styles.label}>{t('checkout.branch')}</Text>
                  {options.branches.map((b) => (
                    <Chip key={b.id} label={[b.name, b.city].filter(Boolean).join('، ')} selected={b.id === branchId} onPress={() => setBranchId(b.id)} />
                  ))}
                </>
              )}

              <Text style={styles.label}>{t('checkout.payment')}</Text>
              {methods.map((m) => (
                <Chip key={m.key} label={m.deposit_percent > 0 ? `${m.name} (${t('checkout.deposit', { percent: m.deposit_percent })})` : m.name} selected={m.key === chosen?.key} onPress={() => setMethod(m.key)} />
              ))}

              <Field label={t('checkout.notes')} value={notes} onChangeText={setNotes} maxLength={500} multiline />

              {currency ? (
                <View style={styles.totalBox}>
                  <View style={styles.totalRow}>
                    <Text style={styles.label}>{t('checkout.total')}</Text>
                    <Text style={styles.title}>{formatPrice(total, currency)}</Text>
                  </View>
                  {estimated ? <Text style={styles.muted}>{t('checkout.estimatedNote')}</Text> : null}
                  <Text style={styles.muted}>{t('checkout.paymentNote')}</Text>
                </View>
              ) : null}
            </>
          ) : null}
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Button label={busy ? t('checkout.placing') : t('checkout.place')} onPress={submit} disabled={!canPlace} />
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 14, padding: 4 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  label: { fontSize: 15, fontWeight: '600', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  row: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  totalBox: { gap: 6, padding: 16, borderRadius: 12, backgroundColor: colors.surface },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
});
