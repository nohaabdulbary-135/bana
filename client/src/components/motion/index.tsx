import { useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import {
  AccessibilityInfo,
  Animated,
  Easing,
  Platform,
  Pressable,
  type PressableProps,
  type StyleProp,
  type ViewStyle,
} from 'react-native';

import { colors } from '@/theme/colors';

// The native driver isn't available on web; Animated falls back to JS there.
const useNative = Platform.OS !== 'web';
const MAX_STAGGER = 600;

/** A stable Animated.Value for the component's lifetime (react-native-web has no `useAnimatedValue`). */
export function useAnimValue(initial: number) {
  const [value] = useState(() => new Animated.Value(initial));
  return value;
}

/** True when the user asked the OS to reduce motion; every primitive then renders its final state. */
export function useReducedMotion() {
  const [reduced, setReduced] = useState(false);
  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled()
      .then(setReduced)
      .catch(() => {});
    const sub = AccessibilityInfo.addEventListener('reduceMotionChanged', setReduced);
    return () => sub.remove();
  }, []);
  return reduced;
}

/** Stagger delay for the n-th item of a section, capped so a section never waits more than 600ms. */
export const stagger = (index: number, step = 60) => Math.min(index * step, MAX_STAGGER);

type FadeInUpProps = {
  children: ReactNode;
  delay?: number;
  duration?: number;
  /** Start offset in px along the axis (default 16 = rise up). */
  distance?: number;
  /** 'y' rises from below; 'start' slides in from the reading-start side. */
  axis?: 'y' | 'start';
  /** Start scale (1 = none). */
  fromScale?: number;
  style?: StyleProp<ViewStyle>;
};

/** Entrance: fades in while rising (or sliding) into place. */
export function FadeInUp({ children, delay = 0, duration = 420, distance = 16, axis = 'y', fromScale = 1, style }: FadeInUpProps) {
  const reduced = useReducedMotion();
  const progress = useAnimValue(0);

  useEffect(() => {
    if (reduced) {
      progress.setValue(1);
      return;
    }
    const anim = Animated.timing(progress, {
      toValue: 1,
      duration,
      delay: Math.min(delay, MAX_STAGGER),
      easing: Easing.out(Easing.cubic),
      useNativeDriver: useNative,
    });
    anim.start();
    return () => anim.stop();
  }, [reduced, delay, duration, progress]);

  const offset = progress.interpolate({ inputRange: [0, 1], outputRange: [distance, 0] });
  const transform = [
    // shortcut: 'start' assumes RTL (start = right, so it slides in from +x); flip the sign when an LTR locale ships.
    axis === 'y' ? { translateY: offset } : { translateX: offset },
    { scale: progress.interpolate({ inputRange: [0, 1], outputRange: [fromScale, 1] }) },
  ];
  return <Animated.View style={[style, { opacity: progress, transform }]}>{children}</Animated.View>;
}

const AnimatedPressable = Animated.createAnimatedComponent(Pressable);

type PressableScaleProps = Omit<PressableProps, 'style'> & { style?: StyleProp<ViewStyle>; children: ReactNode };

/** Pressable that springs down to 0.96 while pressed. */
export function PressableScale({ style, children, onPressIn, onPressOut, ...props }: PressableScaleProps) {
  const reduced = useReducedMotion();
  const scale = useAnimValue(1);
  const springTo = (toValue: number) => {
    if (!reduced) Animated.spring(scale, { toValue, speed: 40, bounciness: 8, useNativeDriver: useNative }).start();
  };

  return (
    <AnimatedPressable
      {...props}
      onPressIn={(e) => {
        springTo(0.96);
        onPressIn?.(e);
      }}
      onPressOut={(e) => {
        springTo(1);
        onPressOut?.(e);
      }}
      style={[style, { transform: [{ scale }] }]}>
      {children}
    </AnimatedPressable>
  );
}

type FloatProps = { children: ReactNode; distance?: number; duration?: number; rotate?: number; style?: StyleProp<ViewStyle> };

/** Gentle endless bob (and optional sway) for hero art. */
export function Float({ children, distance = 6, duration = 3000, rotate = 0, style }: FloatProps) {
  const reduced = useReducedMotion();
  const t = useAnimValue(0);

  useEffect(() => {
    if (reduced) {
      t.setValue(0);
      return;
    }
    const half = { duration: duration / 2, easing: Easing.inOut(Easing.sin), useNativeDriver: useNative };
    const loop = Animated.loop(Animated.sequence([Animated.timing(t, { toValue: 1, ...half }), Animated.timing(t, { toValue: 0, ...half })]));
    loop.start();
    return () => loop.stop();
  }, [reduced, duration, t]);

  const transform = [
    { translateY: t.interpolate({ inputRange: [0, 1], outputRange: [0, -distance] }) },
    { rotate: t.interpolate({ inputRange: [0, 1], outputRange: [`${-rotate}deg`, `${rotate}deg`] }) },
  ];
  return <Animated.View style={[style, { transform }]}>{children}</Animated.View>;
}

/** Fades a tab screen in every time it gains focus. */
export function FocusFade({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  const reduced = useReducedMotion();
  const opacity = useAnimValue(1);

  useFocusEffect(
    useCallback(() => {
      if (reduced) return;
      opacity.setValue(0);
      const anim = Animated.timing(opacity, { toValue: 1, duration: 320, easing: Easing.out(Easing.quad), useNativeDriver: useNative });
      anim.start();
      return () => anim.stop();
    }, [reduced, opacity]),
  );

  return <Animated.View style={[{ flex: 1 }, style, { opacity }]}>{children}</Animated.View>;
}

/** Shared shimmer clock so all skeleton blocks pulse together. */
function useShimmer() {
  const reduced = useReducedMotion();
  const t = useAnimValue(0);
  useEffect(() => {
    if (reduced) return;
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(t, { toValue: 1, duration: 700, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative }),
        Animated.timing(t, { toValue: 0, duration: 700, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [reduced, t]);
  return t;
}

/** Skeleton block: surface color pulsing toward white. */
export function Skeleton({ style }: { style?: StyleProp<ViewStyle> }) {
  const t = useShimmer();
  return (
    <Animated.View
      style={[{ backgroundColor: colors.surface, borderRadius: 12 }, style, { opacity: t.interpolate({ inputRange: [0, 1], outputRange: [1, 0.45] }) }]}
    />
  );
}
