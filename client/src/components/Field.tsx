import { StyleSheet, TextInput, View, type TextInputProps } from 'react-native';

import Text, { FONT_FAMILY } from '@/components/Text';
import { inputAlign } from '@/lib/rtl';
import { colors } from '@/theme/colors';

type Props = TextInputProps & { label: string; error?: string | null };

/** Labelled text input. Text aligns to the start edge, so Arabic reads right-to-left and digits stay LTR where typed. */
export default function Field({ label, error, style, ...props }: Props) {
  return (
    <View style={styles.wrap}>
      <Text style={styles.label}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.muted}
        {...props}
        style={[styles.input, error ? styles.inputError : null, style]}
      />
      {error ? (
        <Text style={styles.error} accessibilityLiveRegion="polite" role="alert">
          {error}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 6 },
  label: { fontSize: 14, color: colors.navy, fontWeight: '500' },
  input: {
    minHeight: 48,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 12,
    paddingHorizontal: 14,
    fontSize: 16,
    fontFamily: FONT_FAMILY.regular,
    color: colors.foreground,
    backgroundColor: colors.background,
    ...inputAlign,
  },
  inputError: { borderColor: colors.danger },
  error: { fontSize: 13, color: colors.danger },
});
