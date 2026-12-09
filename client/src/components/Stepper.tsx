import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { MinusIcon, PlusIcon } from '@/components/icons';
import { FadeInUp, PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { formatPower } from '@/lib/lens';
import { colors } from '@/theme/colors';

/** Optical power stepper (SPH / CYL / ADD): quarter-diopter steps, value shown signed and LTR. */
export default function Stepper({ value, min, max, label, onChange }: { value: number; min: number; max: number; label: string; onChange: (v: number) => void }) {
  const { t } = useTranslation();
  // Rounding keeps float drift out of the value.
  const step = (d: number) => onChange(Math.min(max, Math.max(min, Math.round((value + d) * 4) / 4)));
  return (
    <View style={styles.stepper} accessibilityRole="adjustable" accessibilityLabel={label} accessibilityValue={{ text: formatPower(value) }}>
      <PressableScale style={styles.btn} onPress={() => step(0.25)} disabled={value >= max} accessibilityRole="button" accessibilityLabel={t('lenses.increase', { field: label })}>
        <PlusIcon size={18} />
      </PressableScale>
      <View style={styles.valueBox}>
        <FadeInUp key={value} distance={4} duration={160}>
          <Text style={styles.value}>{formatPower(value)}</Text>
        </FadeInUp>
      </View>
      <PressableScale style={styles.btn} onPress={() => step(-0.25)} disabled={value <= min} accessibilityRole="button" accessibilityLabel={t('lenses.decrease', { field: label })}>
        <MinusIcon size={18} />
      </PressableScale>
    </View>
  );
}

const styles = StyleSheet.create({
  stepper: { flexDirection: 'row', alignItems: 'center', height: 44, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  btn: { width: 40, height: 42, alignItems: 'center', justifyContent: 'center' },
  valueBox: { flex: 1, alignItems: 'center' },
  value: { fontSize: 15, fontWeight: '600', color: colors.navy, writingDirection: 'ltr' },
});
