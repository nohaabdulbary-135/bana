import { useEffect, useState } from 'react';
import { Animated, Easing, Platform, StyleSheet, TextInput, View } from 'react-native';

import { FadeInUp, useAnimValue, useReducedMotion } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

const LENGTH = 6;

type Props = { value: string; onChange: (code: string) => void; label: string; error?: string | null; autoFocus?: boolean };

/**
 * 6-box code entry. One real TextInput lies invisibly over the boxes, so typing, SMS autofill and paste all work
 * the platform's way; the boxes only mirror its value. Digits read left to right even in the RTL layout.
 */
export default function OtpInput({ value, onChange, label, error, autoFocus }: Props) {
  const [focused, setFocused] = useState(false);
  return (
    <View style={styles.wrap}>
      <View style={styles.boxes}>
        {Array.from({ length: LENGTH }, (_, i) => (
          <Box key={i} digit={value[i]} active={focused && (i === value.length || (i === LENGTH - 1 && value.length === LENGTH))} error={Boolean(error)} />
        ))}
        <TextInput
          value={value}
          onChangeText={(v) => onChange(v.replace(/\D/g, '').slice(0, LENGTH))}
          onFocus={() => setFocused(true)}
          onBlur={() => setFocused(false)}
          keyboardType="number-pad"
          textContentType="oneTimeCode"
          autoComplete={Platform.OS === 'android' ? 'sms-otp' : 'one-time-code'}
          maxLength={LENGTH}
          autoFocus={autoFocus}
          accessibilityLabel={label}
          caretHidden
          style={styles.hidden}
        />
      </View>
      {error ? (
        <FadeInUp distance={4} duration={200}>
          <Text style={styles.error}>{error}</Text>
        </FadeInUp>
      ) : null}
    </View>
  );
}

function Box({ digit, active, error }: { digit?: string; active: boolean; error: boolean }) {
  const reduced = useReducedMotion();
  const on = useAnimValue(active ? 1 : 0);
  useEffect(() => {
    Animated.timing(on, { toValue: active ? 1 : 0, duration: reduced ? 0 : 180, easing: Easing.out(Easing.quad), useNativeDriver: false }).start();
  }, [active, reduced, on]);

  return (
    <Animated.View
      style={[
        styles.box,
        {
          borderColor: error ? colors.danger : on.interpolate({ inputRange: [0, 1], outputRange: [digit ? colors.navy : colors.border, colors.teal] }),
          backgroundColor: on.interpolate({ inputRange: [0, 1], outputRange: [colors.surface, 'rgba(75,195,198,0.08)'] }),
          transform: [{ scale: on.interpolate({ inputRange: [0, 1], outputRange: [1, 1.06] }) }],
        },
      ]}>
      {digit ? (
        <FadeInUp key={digit} distance={6} duration={160} fromScale={0.6}>
          <Text style={styles.digit}>{digit}</Text>
        </FadeInUp>
      ) : null}
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 8 },
  // First digit on the left like any written number. shortcut: row-reverse assumes the RTL layout (as lib/rtl does); flip when an LTR locale ships.
  boxes: { flexDirection: 'row-reverse', gap: 8, justifyContent: 'center' },
  box: { width: 46, height: 56, borderRadius: 12, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  digit: { fontSize: 22, fontWeight: '700', color: colors.navy },
  hidden: { position: 'absolute', top: 0, bottom: 0, left: 0, right: 0, opacity: 0.02, color: 'transparent', fontSize: 1 },
  error: { fontSize: 13, color: colors.danger, textAlign: 'center' },
});
