import { useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Image, PanResponder, Platform, StyleSheet, View } from 'react-native';
import Text from '@/components/Text';

import { BannerSparkles } from '@/components/animations/BanaLottie';
import { FadeInUp, Float, PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import type { HomeBanner } from '@/lib/api';
import { openBannerTarget } from '@/lib/bannerTarget';
import { insetEnd, insetStart } from '@/lib/rtl';
import { colors } from '@/theme/colors';

// The offers (text, image, button, destination) come from the dashboard; with none live, a general text about bana shows.
const HERO_IMAGE = require('../../assets/brand/hero-frame.png');
const IMAGE_RATIO = 331 / 137;
/** How long each offer stays before the next one. */
const SLIDE_MS = 6000;
const useNative = Platform.OS !== 'web';

/**
 * Pop-out offer banner: the product breaks out of the top of the navy card, drops in with a spring, then floats.
 * Several offers take turns on the same card: on their own, by swiping, or from the dots.
 * Phone/tablet: image sits on the card's top edge at the start side, copy runs full width below it.
 * Desktop: image overflows the top at the start side, copy sits beside it.
 */
export default function HeroBanner({ banners, wide, delay = 0, style }: { banners: HomeBanner[]; wide: boolean; delay?: number; style?: object }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const drop = useAnimValue(0);
  const [slide, setSlide] = useState({ index: 0, first: true });
  const [hovered, setHovered] = useState(false);
  const [swiping, setSwiping] = useState(false);
  // Every offer's text is laid out (invisibly), so the card fits the tallest and the page never jumps between offers.
  const [heights, setHeights] = useState<Record<number, number>>({});

  const count = Math.max(banners.length, 1);
  const index = slide.index % count;
  const banner: HomeBanner | null = banners[index] ?? null;

  const title = banner ? banner.title : t('home.heroTitle');
  const target = banner ? banner.target : { type: 'store' as const, value: null };
  const ctaLabel = banner ? (target ? banner.button_label : null) : t('home.heroCta');
  const source = banner?.image_url ? { uri: banner.image_url } : HERO_IMAGE;
  // On the web a swipe with the mouse ends in a click, which must not open the offer.
  const open = target ? () => void (!swiping && openBannerTarget(target)) : undefined;

  const imageWidth = wide ? 340 : 200;
  const imageHeight = imageWidth / IMAGE_RATIO;
  const above = Math.round(imageHeight * 0.45); // part of the product that sits above the card

  const go = useCallback(
    (to: number) => {
      const next = { index: (to + count) % count, first: false };
      if (reduced) return setSlide(next);
      // The current offer lifts away, then the next one drops in. A newer choice interrupts this one.
      Animated.timing(drop, { toValue: 0, duration: 220, useNativeDriver: useNative }).start(({ finished }) => {
        if (finished) setSlide(next);
      });
    },
    [count, reduced, drop],
  );

  useEffect(() => {
    if (reduced) {
      drop.setValue(1);
      return;
    }
    const anim = Animated.spring(drop, { toValue: 1, delay: slide.first ? delay + 250 : 0, speed: 6, bounciness: 10, useNativeDriver: useNative });
    anim.start();
    return () => anim.stop();
  }, [reduced, delay, drop, slide]);

  // Only while the home is on screen, never under the pointer, and never for people who asked for less motion.
  useFocusEffect(
    useCallback(() => {
      if (count < 2 || reduced || hovered || swiping) return;
      const timer = setTimeout(() => go(index + 1), SLIDE_MS + (slide.first ? delay : 0));
      return () => clearTimeout(timer);
    }, [count, reduced, hovered, swiping, go, index, slide.first, delay]),
  );

  useEffect(() => {
    banners.forEach((b) => b.image_url && void Image.prefetch(b.image_url).catch(() => undefined));
  }, [banners]);

  const swipe = useMemo(
    () =>
      PanResponder.create({
        onMoveShouldSetPanResponderCapture: (_, g) => count > 1 && Math.abs(g.dx) > 12 && Math.abs(g.dx) > Math.abs(g.dy) * 1.5,
        onPanResponderGrant: () => setSwiping(true),
        // Cleared just after the click that may follow the release.
        onPanResponderEnd: () => void setTimeout(() => setSwiping(false), 100),
        onPanResponderRelease: (_, g) => {
          // shortcut: assumes RTL, where the next offer waits on the left, so dragging right brings it in.
          if (Math.abs(g.dx) > 40) go(index + (g.dx > 0 ? 1 : -1));
        },
      }),
    [count, go, index],
  );

  const opacity = drop.interpolate({ inputRange: [0, 1], outputRange: [0, 1], extrapolate: 'clamp' });
  const dropStyle = {
    opacity,
    transform: [
      { translateY: drop.interpolate({ inputRange: [0, 1], outputRange: [-40, 0] }) },
      { scale: drop.interpolate({ inputRange: [0, 1], outputRange: [0.85, 1] }) },
    ],
  };

  return (
    <FadeInUp delay={delay} distance={24} style={[{ marginTop: above + 8 }, style]}>
      <View {...swipe.panHandlers}>
        {/*
          Tapping the offer itself does what its button does, with press feedback on the whole banner.
          With a visible button, the banner is not a second (duplicate) button for screen readers or keyboard.
        */}
        <PressableScale
          onPress={open}
          disabled={!open}
          onHoverIn={() => setHovered(true)}
          onHoverOut={() => setHovered(false)}
          accessible={Boolean(open && !ctaLabel)}
          focusable={Boolean(open && !ctaLabel)}
          importantForAccessibility={open && !ctaLabel ? 'yes' : 'no'}
          accessibilityRole={open && !ctaLabel ? 'button' : undefined}
          accessibilityLabel={open && !ctaLabel ? title : undefined}>
          <View
            style={[
              styles.card,
              wide ? styles.cardWide : { paddingTop: imageHeight - above + 12 },
              wide && { minHeight: imageHeight + 24 },
              count > 1 && styles.cardWithDots,
            ]}>
            <View style={[styles.glow, wide && styles.glowWide, insetStart(wide ? -20 : -40)]} />
            <View style={[styles.sparkles, insetStart(0), { width: imageWidth + 40, height: wide ? imageHeight + 40 : imageHeight }]} pointerEvents="none">
              <BannerSparkles width={imageWidth + 40} height={wide ? imageHeight + 40 : imageHeight} />
            </View>
            <View style={[styles.shadow, { width: imageWidth * 0.7, top: imageHeight - above - 6 }, insetStart(16 + imageWidth * 0.15)]} />

            {wide && <View style={{ width: imageWidth + 8 }} />}
            <View style={[styles.copy, wide && styles.copyWide, { minHeight: Math.max(0, ...Object.values(heights)) }]}>
              {Array.from({ length: count }, (_, i) => {
                const b = banners[i] ?? null;
                const current = i === index;
                const eyebrow = b ? b.eyebrow : t('home.heroEyebrow');
                const cta = b ? (b.target ? b.button_label : null) : t('home.heroCta');
                return (
                  <Animated.View
                    key={b?.id ?? 'general'}
                    style={current ? { opacity } : styles.measure}
                    aria-hidden={!current}
                    importantForAccessibility={current ? 'auto' : 'no-hide-descendants'}
                    pointerEvents={current ? 'auto' : 'none'}
                    onLayout={({ nativeEvent }) => {
                      const height = Math.ceil(nativeEvent.layout.height);
                      setHeights((h) => (h[i] === height ? h : { ...h, [i]: height }));
                    }}>
                    {eyebrow ? <Text style={styles.eyebrow}>{eyebrow}</Text> : null}
                    <Text style={[styles.title, wide && styles.titleWide]}>{b ? b.title : t('home.heroTitle')}</Text>
                    {cta && current ? (
                      <PressableScale style={styles.cta} onPress={open} accessibilityRole="button">
                        <Text style={styles.ctaText}>{cta}</Text>
                      </PressableScale>
                    ) : cta ? (
                      <View style={styles.cta}>
                        <Text style={styles.ctaText}>{cta}</Text>
                      </View>
                    ) : null}
                  </Animated.View>
                );
              })}
            </View>
          </View>

          {/* The product sits outside the card so it can break past the card's top edge. */}
          <Animated.View style={[styles.product, { top: -above, width: imageWidth, height: imageHeight }, insetStart(16), dropStyle]} pointerEvents="none">
            <Float distance={wide ? 8 : 6} rotate={2}>
              <Image source={source} style={[styles.image, { width: imageWidth, height: imageHeight }]} resizeMode="contain" />
            </Float>
          </Animated.View>
        </PressableScale>

        {count > 1 ? (
          <View style={[styles.dots, insetEnd(12)]}>
            {banners.map((b, i) => (
              <PressableScale
                key={b.id}
                style={styles.dotTarget}
                onPress={() => i !== index && go(i)}
                accessibilityRole="button"
                aria-current={i === index}
                accessibilityLabel={t('home.offerOf', { number: i + 1, count })}>
                <Dot active={i === index} />
              </PressableScale>
            ))}
          </View>
        ) : null}
      </View>
    </FadeInUp>
  );
}

/** Grows into a pill while its offer shows. */
function Dot({ active }: { active: boolean }) {
  const reduced = useReducedMotion();
  const on = useAnimValue(active ? 1 : 0);

  useEffect(() => {
    // Width can't use the native driver.
    const anim = Animated.timing(on, { toValue: active ? 1 : 0, duration: reduced ? 0 : 240, useNativeDriver: false });
    anim.start();
    return () => anim.stop();
  }, [active, reduced, on]);

  return (
    <Animated.View
      style={[
        styles.dot,
        {
          width: on.interpolate({ inputRange: [0, 1], outputRange: [8, 20] }),
          backgroundColor: on.interpolate({ inputRange: [0, 1], outputRange: ['rgba(255,255,255,0.45)', colors.teal] }),
        },
      ]}
    />
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.navy,
    borderRadius: 20,
    padding: 20,
    overflow: 'hidden',
  },
  cardWide: { flexDirection: 'row', alignItems: 'center', padding: 32 },
  glow: {
    position: 'absolute',
    top: -70,
    width: 220,
    height: 220,
    borderRadius: 110,
    backgroundColor: colors.teal,
    opacity: 0.18,
  },
  glowWide: { top: -60, width: 320, height: 320, borderRadius: 160 },
  sparkles: { position: 'absolute', top: 0 },
  shadow: { position: 'absolute', height: 10, borderRadius: 999, backgroundColor: 'rgba(0,0,0,0.28)' },
  // Room under the text for the dots.
  cardWithDots: { paddingBottom: 36 },
  copy: { flex: 1, zIndex: 2 },
  copyWide: { justifyContent: 'center' },
  measure: { position: 'absolute', top: 0, left: 0, right: 0, opacity: 0 },
  eyebrow: { fontSize: 12, fontWeight: '500', color: colors.teal },
  title: { fontSize: 18, fontWeight: '700', color: colors.background, marginTop: 4, marginBottom: 12, lineHeight: 28 },
  titleWide: { fontSize: 28, lineHeight: 42 },
  cta: { alignSelf: 'flex-start', backgroundColor: colors.teal, borderRadius: 12, paddingVertical: 8, paddingHorizontal: 16 },
  ctaText: { fontSize: 14, fontWeight: '700', color: colors.navy },
  product: { position: 'absolute', zIndex: 2 },
  dots: { position: 'absolute', bottom: 4, flexDirection: 'row', zIndex: 3 },
  dotTarget: { minWidth: 24, height: 28, paddingHorizontal: 4, alignItems: 'center', justifyContent: 'center' },
  dot: { height: 8, borderRadius: 4 },
  // Slight tilt makes the frame read as an object resting on the card, not a flat sticker.
  image: { transform: [{ rotate: '-8deg' }] },
});
