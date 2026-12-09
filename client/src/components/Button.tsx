import type { ReactNode } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';

import { PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

type Props = {
  label: string;
  onPress?: () => void;
  variant?: 'primary' | 'secondary';
  disabled?: boolean;
  icon?: ReactNode;
  style?: StyleProp<ViewStyle>;
  accessibilityHint?: string;
};

/** DESIGN.md button: 12px radius, min height 48. Primary = navy fill, secondary = navy border. */
export default function Button({ label, onPress, variant = 'primary', disabled, icon, style, accessibilityHint }: Props) {
  const primary = variant === 'primary';
  return (
    <PressableScale
      onPress={disabled ? undefined : onPress}
      disabled={disabled}
      accessibilityRole="button"
      accessibilityState={{ disabled }}
      accessibilityHint={accessibilityHint}
      style={[styles.base, primary ? styles.primary : styles.secondary, disabled && styles.disabled, style]}>
      {icon ? <View>{icon}</View> : null}
      <Text style={[styles.label, { color: primary ? colors.background : colors.navy }]}>{label}</Text>
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  base: { minHeight: 48, borderRadius: 12, paddingHorizontal: 20, paddingVertical: 12, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  primary: { backgroundColor: colors.navy },
  secondary: { borderWidth: 1, borderColor: colors.navy, backgroundColor: colors.background },
  disabled: { opacity: 0.45 },
  label: { fontSize: 15, fontWeight: '500' },
});
