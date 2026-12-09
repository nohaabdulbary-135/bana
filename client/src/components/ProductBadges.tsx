import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Platform, StyleSheet, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';

import Text from '@/components/Text';

import { useAnimValue, useReducedMotion } from '@/components/motion';
import type { Badge } from '@/lib/api';
import { insetEnd, insetStart } from '@/lib/rtl';
import { colors } from '@/theme/colors';

const useNative = Platform.OS !== 'web';
const RIBBON_SIZE = 64;
const SEAL_SIZE = 44;

/** Zig-zag price-seal outline (alternating outer/inner points), like a discount sticker. */
function sealPath(size: number, points = 18, depth = 0.13) {
  const c = size / 2;
  const outer = c - 1.5;
  const inner = outer * (1 - depth);
  const d = Array.from({ length: points * 2 }, (_, i) => {
    const r = i % 2 === 0 ? outer : inner;
    const a = (Math.PI * i) / points - Math.PI / 2;
    return `${i === 0 ? 'M' : 'L'}${(c + r * Math.cos(a)).toFixed(2)} ${(c + r * Math.sin(a)).toFixed(2)}`;
  });
  return `${d.join(' ')} Z`;
}
const SEAL_PATH = sealPath(SEAL_SIZE);

/**
 * Red zig-zag price seal (percentage only) sitting half outside the card's reading-end top corner.
 * Pops in with a spring, then wobbles every few seconds. Render it as a sibling of the card (outside overflow:hidden).
 */
export function DiscountSticker({ percent, delay = 450 }: { percent: number; delay?: number }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const enter = useAnimValue(reduced ? 1 : 0);
  const wobble = useAnimValue(0);

  useEffect(() => {
    if (reduced) {
      enter.setValue(1);
      return;
    }
    const swing = (to: number, duration: number) =>
      Animated.timing(wobble, { toValue: to, duration, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative });
    const pop = Animated.spring(enter, { toValue: 1, delay, speed: 12, bounciness: 14, useNativeDriver: useNative });
    const loop = Animated.loop(Animated.sequence([Animated.delay(3400), swing(1, 140), swing(-1, 220), swing(0.5, 180), swing(0, 160)]));
    pop.start(() => loop.start());
    return () => {
      pop.stop();
      loop.stop();
    };
  }, [delay, enter, reduced, wobble]);

  return (
    <Animated.View
      pointerEvents="none"
      accessibilityLabel={t('badges.sale', { percent })}
      style={[
        styles.sticker,
        insetEnd(-6),
        {
          opacity: enter,
          transform: [
            { scale: enter.interpolate({ inputRange: [0, 1], outputRange: [0.2, 1] }) },
            { rotate: wobble.interpolate({ inputRange: [-1, 0, 1], outputRange: ['-22deg', '-12deg', '-2deg'] }) },
          ],
        },
      ]}>
      <Svg width={SEAL_SIZE} height={SEAL_SIZE} style={StyleSheet.absoluteFill}>
        <Path d={SEAL_PATH} fill={colors.danger} stroke={colors.background} strokeWidth={2} strokeLinejoin="round" />
      </Svg>
      <Text style={styles.stickerPercent}>{`-${percent}%`}</Text>
    </Animated.View>
  );
}

/**
 * Diagonal ribbon across the card's reading-start top corner ("new" or "bestseller").
 * Render it INSIDE the card so the card's overflow:hidden trims the sash ends.
 */
export function CornerRibbon({ badge, delay = 300 }: { badge: Exclude<Badge, 'sale'>; delay?: number }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const enter = useAnimValue(reduced ? 1 : 0);
  const shine = useAnimValue(0);
  const [bandWidth, setBandWidth] = useState(0);

  useEffect(() => {
    if (reduced) {
      enter.setValue(1);
      return;
    }
    const slide = Animated.timing(enter, { toValue: 1, delay, duration: 520, easing: Easing.out(Easing.back(1.4)), useNativeDriver: useNative });
    const loop = Animated.loop(
      Animated.sequence([
        Animated.delay(2800),
        Animated.timing(shine, { toValue: 1, duration: 800, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative }),
        Animated.timing(shine, { toValue: 0, duration: 0, useNativeDriver: useNative }),
      ]),
    );
    slide.start(() => loop.start());
    return () => {
      slide.stop();
      loop.stop();
    };
  }, [delay, enter, reduced, shine]);

  return (
    <View pointerEvents="none" style={[styles.ribbonBox, insetStart(0)]}>
      <Animated.View
        onLayout={(e) => setBandWidth(e.nativeEvent.layout.width)}
        style={[
          styles.band,
          insetStart(-24),
          badge === 'new' ? styles.bandNew : styles.bandBest,
          {
            opacity: enter,
            // The start corner is the right one in RTL: a "\" sash cuts it on web (right-anchored);
            // native mirrors the start edge, so the same visual sash needs the opposite angle there.
            transform: [{ rotate: Platform.OS === 'web' ? '45deg' : '-45deg' }, { scale: enter }],
          },
        ]}>
        <Text style={styles.bandText}>{t(`badges.${badge}`)}</Text>
        {bandWidth > 0 && (
          <Animated.View
            style={[
              styles.bandShine,
              { transform: [{ translateX: shine.interpolate({ inputRange: [0, 1], outputRange: [-bandWidth, bandWidth] }) }, { skewX: '-20deg' }] },
            ]}
          />
        )}
      </Animated.View>
    </View>
  );
}

/** Ribbon priority: "new" first, otherwise "bestseller". */
export const ribbonBadge = (badges: Badge[]): Exclude<Badge, 'sale'> | null =>
  badges.includes('new') ? 'new' : badges.includes('bestseller') ? 'bestseller' : null;

const styles = StyleSheet.create({
  sticker: {
    position: 'absolute',
    top: -9,
    zIndex: 3,
    width: SEAL_SIZE,
    height: SEAL_SIZE,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stickerPercent: { color: colors.background, fontSize: 11, fontWeight: '700', writingDirection: 'ltr' },
  ribbonBox: { position: 'absolute', top: 0, width: RIBBON_SIZE, height: RIBBON_SIZE, overflow: 'hidden', zIndex: 2 },
  band: {
    position: 'absolute',
    top: 11,
    width: 96,
    paddingVertical: 2,
    alignItems: 'center',
    overflow: 'hidden',
    shadowColor: colors.foreground,
    shadowOpacity: 0.2,
    shadowRadius: 4,
    shadowOffset: { width: 0, height: 2 },
    elevation: 3,
  },
  bandNew: { backgroundColor: colors.navy },
  bandBest: { backgroundColor: colors.warn },
  bandText: { color: colors.background, fontSize: 10, fontWeight: '700' },
  bandShine: { position: 'absolute', top: -6, bottom: -6, width: 18, backgroundColor: 'rgba(255,255,255,0.4)' },
});
