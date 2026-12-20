import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { MinusIcon, PlusIcon } from '@/components/icons';
import { PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { MAX_QUANTITY } from '@/lib/cart';
import { colors } from '@/theme/colors';

/** Plus and minus around a number. */
export default function QuantityStepper({ value, onChange, min = 1 }: { value: number; onChange: (value: number) => void; min?: number }) {
  const { t } = useTranslation();
  const field = t('cart.quantity');

  return (
    <View style={styles.box} accessibilityRole="adjustable" accessibilityLabel={field} accessibilityValue={{ min, max: MAX_QUANTITY, now: value }}>
      <PressableScale style={styles.button} disabled={value >= MAX_QUANTITY} onPress={() => onChange(value + 1)} accessibilityRole="button" accessibilityLabel={t('lenses.increase', { field })}>
        <PlusIcon size={18} />
      </PressableScale>
      <Text style={styles.value}>{value}</Text>
      <PressableScale style={styles.button} disabled={value <= min} onPress={() => onChange(value - 1)} accessibilityRole="button" accessibilityLabel={t('lenses.decrease', { field })}>
        <MinusIcon size={18} />
      </PressableScale>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { flexDirection: 'row', alignItems: 'center', borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  button: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  value: { minWidth: 28, textAlign: 'center', fontSize: 15, fontWeight: '600', color: colors.navy },
});
