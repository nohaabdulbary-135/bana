import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, StyleSheet, View } from 'react-native';

import { FadeInUp, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

/** The customer-facing path of an order (backend Order::TRANSITIONS without cancel). */
const STEPS = ['pending', 'confirmed', 'preparing', 'ready', 'completed'] as const;

/** Status pill: dot + the server's label; red tint when cancelled, navy when done, teal while in progress. */
export function OrderStatusChip({ status, label }: { status: string; label: string }) {
  const tone = status === 'cancelled' ? styles.cancelled : status === 'completed' ? styles.completed : styles.active;
  const dot = status === 'cancelled' ? colors.danger : status === 'completed' ? colors.navy : colors.teal;
  return (
    <View style={[styles.chip, tone]}>
      <View style={[styles.dot, { backgroundColor: dot }]} />
      <Text style={styles.chipText}>{label}</Text>
    </View>
  );
}

/** Five-step timeline; the teal bar grows to the current step and each reached dot pops in. */
export function OrderTimeline({ status }: { status: string }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const index = Math.max(0, STEPS.indexOf(status as (typeof STEPS)[number]));
  const progress = useAnimValue(0);

  useEffect(() => {
    // Width can't run on the native driver.
    Animated.timing(progress, { toValue: index / (STEPS.length - 1), duration: reduced ? 0 : 700, delay: reduced ? 0 : 200, easing: Easing.out(Easing.cubic), useNativeDriver: false }).start();
  }, [index, reduced, progress]);

  return (
    <View accessibilityRole="progressbar" accessibilityValue={{ min: 1, max: STEPS.length, now: index + 1, text: t(`orders.steps.${STEPS[index]}`) }}>
      <View style={styles.track}>
        <Animated.View style={[styles.bar, { width: progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }) }]} />
      </View>
      <View style={styles.steps}>
        {STEPS.map((step, i) => (
          <View key={step} style={styles.step}>
            {i <= index ? (
              <FadeInUp delay={200 + stagger(i, 140)} fromScale={0.3} distance={0} style={[styles.node, styles.nodeOn, i === index && styles.nodeCurrent]}>
                <View style={styles.nodeInner} />
              </FadeInUp>
            ) : (
              <View style={styles.node} />
            )}
            <Text style={[styles.stepText, i <= index && styles.stepTextOn]} numberOfLines={2}>
              {t(`orders.steps.${step}`)}
            </Text>
          </View>
        ))}
      </View>
    </View>
  );
}

const NODE = 18;

const styles = StyleSheet.create({
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  active: { backgroundColor: 'rgba(75,195,198,0.15)' },
  completed: { backgroundColor: colors.surface },
  cancelled: { backgroundColor: 'rgba(220,38,38,0.08)' },
  dot: { width: 8, height: 8, borderRadius: 4 },
  chipText: { fontSize: 12, fontWeight: '500', color: colors.navy },
  // The track runs between the first and last dot centres.
  track: { position: 'absolute', top: NODE / 2 - 2, left: '10%', right: '10%', height: 4, borderRadius: 2, backgroundColor: colors.border, overflow: 'hidden', flexDirection: 'row' },
  bar: { height: 4, borderRadius: 2, backgroundColor: colors.teal },
  steps: { flexDirection: 'row' },
  step: { flex: 1, alignItems: 'center', gap: 6 },
  node: { width: NODE, height: NODE, borderRadius: NODE / 2, borderWidth: 2, borderColor: colors.border, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center' },
  nodeOn: { borderColor: colors.teal, backgroundColor: colors.teal },
  nodeCurrent: { borderColor: colors.navy },
  nodeInner: { width: 6, height: 6, borderRadius: 3, backgroundColor: colors.background },
  stepText: { fontSize: 11, color: colors.muted, textAlign: 'center' },
  stepTextOn: { color: colors.navy, fontWeight: '500' },
});
