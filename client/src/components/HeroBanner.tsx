import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Image, Platform, StyleSheet, View } from 'react-native';
import Text from '@/components/Text';

import { BannerSparkles } from '@/components/animations/BanaLottie';
import { FadeInUp, Float, PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import type { HomeBanner } from '@/lib/api';
import { openBannerTarget } from '@/lib/bannerTarget';
import { insetStart } from '@/lib/rtl';
import { colors } from '@/theme/colors';

// The offer (text, image, button, destination) comes from the dashboard; with none live, a general text about bana shows.
const HERO_IMAGE = require('../../assets/brand/hero-frame.png');
const IMAGE_RATIO = 331 / 137;

/**
 * Pop-out offer banner: the product breaks out of the top of the navy card, drops in with a spring, then floats.
 * Phone/tablet: image sits on the card's top edge at the start side, copy runs full width below it.
 * Desktop: image overflows the top at the start side, copy sits beside it.
 */
export default function HeroBanner({ banner, wide, delay = 0, style }: { banner: HomeBanner | null; wide: boolean; delay?: number; style?: object }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const drop = useAnimValue(0);

  const eyebrow = banner ? banner.eyebrow : t('home.heroEyebrow');
  const title = banner ? banner.title : t('home.heroTitle');
  const target = banner ? banner.target : { type: 'store' as const, value: null };
  const ctaLabel = banner ? (target ? banner.button_label : null) : t('home.heroCta');
  const source = banner?.image_url ? { uri: banner.image_url } : HERO_IMAGE;
  const open = target ? () => openBannerTarget(target) : undefined;

  const imageWidth = wide ? 340 : 200;
  const imageHeight = imageWidth / IMAGE_RATIO;
  const above = Math.round(imageHeight * 0.45); // part of the product that sits above the card

  useEffect(() => {
    if (reduced) {
      drop.setValue(1);
      return;
    }
    const anim = Animated.spring(drop, { toValue: 1, delay: delay + 250, speed: 6, bounciness: 10, useNativeDriver: Platform.OS !== 'web' });
    anim.start();
    return () => anim.stop();
  }, [reduced, delay, drop]);

  const dropStyle = {
    opacity: drop,
    transform: [
      { translateY: drop.interpolate({ inputRange: [0, 1], outputRange: [-40, 0] }) },
      { scale: drop.interpolate({ inputRange: [0, 1], outputRange: [0.85, 1] }) },
    ],
  };

  return (
    <FadeInUp delay={delay} distance={24} style={[{ marginTop: above + 8 }, style]}>
      {/*
        Tapping the offer itself does what its button does, with press feedback on the whole banner.
        With a visible button, the banner is not a second (duplicate) button for screen readers or keyboard.
      */}
      <PressableScale
        onPress={open}
        disabled={!open}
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
          ]}>
          <View style={[styles.glow, wide && styles.glowWide, insetStart(wide ? -20 : -40)]} />
          <View style={[styles.sparkles, insetStart(0), { width: imageWidth + 40, height: wide ? imageHeight + 40 : imageHeight }]} pointerEvents="none">
            <BannerSparkles width={imageWidth + 40} height={wide ? imageHeight + 40 : imageHeight} />
          </View>
          <View style={[styles.shadow, { width: imageWidth * 0.7, top: imageHeight - above - 6 }, insetStart(16 + imageWidth * 0.15)]} />

          {wide && <View style={{ width: imageWidth + 8 }} />}
          <View style={styles.copy}>
            {eyebrow ? <Text style={styles.eyebrow}>{eyebrow}</Text> : null}
            <Text style={[styles.title, wide && styles.titleWide]}>{title}</Text>
            {ctaLabel ? (
              <PressableScale style={styles.cta} onPress={open} accessibilityRole="button">
                <Text style={styles.ctaText}>{ctaLabel}</Text>
              </PressableScale>
            ) : null}
          </View>
        </View>

        {/* The product sits outside the card so it can break past the card's top edge. */}
        <Animated.View style={[styles.product, { top: -above, width: imageWidth, height: imageHeight }, insetStart(16), dropStyle]} pointerEvents="none">
          <Float distance={wide ? 8 : 6} rotate={2}>
            <Image source={source} style={[styles.image, { width: imageWidth, height: imageHeight }]} resizeMode="contain" />
          </Float>
        </Animated.View>
      </PressableScale>
    </FadeInUp>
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
  copy: { flex: 1, zIndex: 2 },
  eyebrow: { fontSize: 12, fontWeight: '500', color: colors.teal },
  title: { fontSize: 18, fontWeight: '700', color: colors.background, marginTop: 4, marginBottom: 12, lineHeight: 28 },
  titleWide: { fontSize: 28, lineHeight: 42 },
  cta: { alignSelf: 'flex-start', backgroundColor: colors.teal, borderRadius: 12, paddingVertical: 8, paddingHorizontal: 16 },
  ctaText: { fontSize: 14, fontWeight: '700', color: colors.navy },
  product: { position: 'absolute', zIndex: 2 },
  // Slight tilt makes the frame read as an object resting on the card, not a flat sticker.
  image: { transform: [{ rotate: '-8deg' }] },
});
