import { useEffect, useState } from 'react';
import { Animated, Easing, Platform, Pressable, StyleSheet } from 'react-native';
import Text from '@/components/Text';

import { ArrowForwardIcon } from '@/components/icons';
import { useAnimValue, useReducedMotion } from '@/components/motion';
import { colors } from '@/theme/colors';

const useNative = Platform.OS !== 'web';
// Forward in RTL is towards the left; transforms are not mirrored, so negative X on web and native.
const NUDGE = -4;
const REST = -7;

type Props = { label: string; onPress?: () => void; startDelay?: number };

/**
 * "View all" link with a two-tone arrow that invites a tap: a double nudge every few seconds,
 * and it slides forward on hover/press. Still under reduced motion.
 */
export default function ViewAllLink({ label, onPress, startDelay = 0 }: Props) {
  const reduced = useReducedMotion();
  const x = useAnimValue(0);
  const [engaged, setEngaged] = useState(false);

  useEffect(() => {
    if (reduced || engaged) {
      return;
    }
    const nudge = (to: number, duration: number) =>
      Animated.timing(x, { toValue: to, duration, easing: Easing.out(Easing.quad), useNativeDriver: useNative });
    const loop = Animated.loop(
      Animated.sequence([
        Animated.delay(3200),
        nudge(NUDGE, 170),
        nudge(0, 170),
        nudge(NUDGE, 170),
        nudge(0, 240),
      ]),
    );
    const start = setTimeout(() => loop.start(), startDelay);
    return () => {
      clearTimeout(start);
      loop.stop();
    };
  }, [reduced, engaged, startDelay, x]);

  const engage = (on: boolean) => {
    setEngaged(on);
    if (reduced) {
      return;
    }
    Animated.spring(x, { toValue: on ? REST : 0, useNativeDriver: useNative, speed: 22, bounciness: 8 }).start();
  };

  return (
    <Pressable
      onPress={onPress}
      onHoverIn={() => engage(true)}
      onHoverOut={() => engage(false)}
      onPressIn={() => engage(true)}
      onPressOut={() => engage(false)}
      accessibilityRole="link"
      accessibilityLabel={label}
      hitSlop={8}
      style={styles.link}>
      <Text style={[styles.label, engaged && styles.labelEngaged]}>{label}</Text>
      <Animated.View style={{ transform: [{ translateX: x }] }}>
        <ArrowForwardIcon size={16} />
      </Animated.View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  link: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  label: { fontSize: 12, color: colors.muted },
  labelEngaged: { color: colors.navy },
});
