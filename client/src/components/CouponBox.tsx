import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import Button from '@/components/Button';
import Field from '@/components/Field';
import { FadeInUp, PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { ApiError, checkCoupon, type CouponQuote, type OrderItemInput } from '@/lib/api';
import { colors } from '@/theme/colors';

/** Type a discount code; the server says what it takes off this cart, or why not. */
export default function CouponBox({ items, applied, onApply, error, onError }: {
  items: () => OrderItemInput[];
  applied: CouponQuote | null;
  onApply: (quote: CouponQuote | null) => void;
  error: string | null;
  onError: (message: string | null) => void;
}) {
  const { t } = useTranslation();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);

  const apply = async () => {
    setBusy(true);
    onError(null);
    try {
      onApply(await checkCoupon(code.trim(), items()));
    } catch (e) {
      onApply(null);
      onError((e instanceof ApiError ? e.errors.coupon?.[0] : undefined) ?? t('checkout.couponFailed'));
    } finally {
      setBusy(false);
    }
  };

  if (applied) {
    return (
      <FadeInUp distance={4} duration={200} style={styles.applied}>
        <Text style={styles.ok}>{t('checkout.couponApplied', { code: applied.coupon })}</Text>
        <PressableScale onPress={() => onApply(null)} accessibilityRole="button" style={styles.remove}>
          <Text style={styles.removeText}>{t('checkout.couponRemove')}</Text>
        </PressableScale>
      </FadeInUp>
    );
  }

  return (
    <View style={styles.row}>
      <View style={styles.flex}>
        <Field label={t('checkout.coupon')} value={code} onChangeText={setCode} autoCapitalize="characters" autoCorrect={false} maxLength={40} error={error ?? undefined} onSubmitEditing={() => !busy && code.trim() && apply()} />
      </View>
      <Button variant="secondary" label={t('checkout.couponApply')} onPress={apply} disabled={busy || !code.trim()} style={styles.button} />
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  flex: { flex: 1 },
  // Level with the input under its label.
  button: { marginTop: 25 },
  applied: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: 12, borderRadius: 12, backgroundColor: colors.surface },
  ok: { flex: 1, fontSize: 14, fontWeight: '600', color: colors.navy },
  remove: { padding: 4 },
  removeText: { fontSize: 13, color: colors.danger },
});
