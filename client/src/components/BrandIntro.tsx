import { useEffect, useState } from 'react';
import { Animated, Easing, Platform, StyleSheet } from 'react-native';

import { BrandMarkIntro } from '@/components/animations/BanaLottie';
import { useAnimValue, useReducedMotion } from '@/components/motion';
import { colors } from '@/theme/colors';

// Once per app session: the module stays loaded while the app runs.
let shownThisSession = false;

/** How long screen entrances should wait so they play after the intro (0 once it has been shown). */
export const introDelay = () => (shownThisSession ? 0 : 1250);

/** Full-screen brand intro (logo draws itself), then fades and scales away to reveal the home screen. */
export default function BrandIntro() {
  const reduced = useReducedMotion();
  const [visible, setVisible] = useState(!shownThisSession);
  const out = useAnimValue(0);

  useEffect(() => {
    if (!visible || reduced) return;
    shownThisSession = true;
    const anim = Animated.timing(out, {
      toValue: 1,
      delay: 1100,
      duration: 380,
      easing: Easing.in(Easing.cubic),
      useNativeDriver: Platform.OS !== 'web',
    });
    anim.start(({ finished }) => finished && setVisible(false));
    return () => anim.stop();
  }, [visible, reduced, out]);

  if (!visible || reduced) return null;

  return (
    <Animated.View
      pointerEvents="none"
      style={[
        StyleSheet.absoluteFill,
        styles.overlay,
        { opacity: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }) },
      ]}>
      <Animated.View style={{ transform: [{ scale: out.interpolate({ inputRange: [0, 1], outputRange: [1, 1.25] }) }] }}>
        <BrandMarkIntro size={240} />
      </Animated.View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  overlay: { backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center', zIndex: 10 },
});
