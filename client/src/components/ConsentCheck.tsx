import { router } from 'expo-router';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, StyleSheet, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';

import { FadeInUp, PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

type Props = { checked: boolean; onChange: (checked: boolean) => void; /** Shown after the customer tried to go on without agreeing. */ error?: boolean };

/** The customer's agreement to us keeping their prescription. Never ticked for them. */
export default function ConsentCheck({ checked, onChange, error }: Props) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const mark = useAnimValue(checked ? 1 : 0);

  useEffect(() => {
    const toValue = checked ? 1 : 0;
    if (reduced) mark.setValue(toValue);
    else Animated.spring(mark, { toValue, speed: 30, bounciness: 10, useNativeDriver: false }).start();
  }, [checked, reduced, mark]);

  return (
    <View style={[styles.card, error && !checked && styles.cardError]}>
      <PressableScale
        style={styles.row}
        onPress={() => onChange(!checked)}
        accessibilityRole="checkbox"
        aria-checked={checked}
        accessibilityLabel={t('consent.label')}>
        <View style={[styles.box, checked && styles.boxOn]}>
          <Animated.View style={{ opacity: mark, transform: [{ scale: mark }] }}>
            <Svg width={16} height={16} viewBox="0 0 16 16" fill="none">
              <Path d="m3 8.5 3.2 3.2L13 4.8" stroke={colors.teal} strokeWidth={2.4} strokeLinecap="round" strokeLinejoin="round" />
            </Svg>
          </Animated.View>
        </View>
        <Text style={[styles.label, styles.flex]}>{t('consent.label')}</Text>
      </PressableScale>
      <PressableScale style={styles.link} onPress={() => router.push({ pathname: '/page/[key]', params: { key: 'privacy' } })} accessibilityRole="link">
        <Text style={styles.linkText}>{t('consent.privacy')}</Text>
      </PressableScale>
      {error && !checked ? (
        <FadeInUp distance={6} duration={220}>
          <Text style={styles.error} accessibilityLiveRegion="polite" role="alert">
            {t('consent.needed')}
          </Text>
        </FadeInUp>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  card: { gap: 4, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  cardError: { borderColor: colors.danger },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, minHeight: 44 },
  box: { width: 24, height: 24, borderRadius: 7, borderWidth: 1.5, borderColor: colors.navy, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center' },
  boxOn: { backgroundColor: colors.navy },
  label: { fontSize: 14, lineHeight: 24, color: colors.foreground },
  // Lined up with the text, past the box and its gap.
  link: { alignSelf: 'flex-start', marginStart: 36, paddingVertical: 6 },
  linkText: { fontSize: 13, fontWeight: '500', color: colors.navy, textDecorationLine: 'underline' },
  error: { fontSize: 13, color: colors.danger, marginStart: 36 },
});
