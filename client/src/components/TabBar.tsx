import { router, type Tabs } from 'expo-router';
import { useEffect, type ComponentProps, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Image, Platform, Pressable, StyleSheet, View } from 'react-native';
import Text from '@/components/Text';

import { TabLottie } from '@/components/animations/BanaLottie';
import { BellIcon, CartIcon, HeartIcon } from '@/components/icons';
import { PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { colors } from '@/theme/colors';

type TabBarProps = Parameters<NonNullable<ComponentProps<typeof Tabs>['tabBar']>>[0];

/**
 * Our own tab bar: a bottom bar on phone/tablet (safe-area aware, never clips Arabic labels)
 * and a top navigation bar on desktop (docs/design/DESIGN.md, Responsive Behavior).
 */
export default function TabBar({ state, descriptors, navigateToTab, insets }: TabBarProps) {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';

  const items = state.routes.map((route, index) => {
    const { options } = descriptors[route.key];
    const focused = index === state.index;
    const color = focused ? colors.navy : colors.muted;
    return (
      <Pressable
        key={route.key}
        onPress={() => navigateToTab(route.key)}
        accessibilityRole="tab"
        accessibilityState={{ selected: focused }}
        accessibilityLabel={options.title}
        style={desktop ? styles.topItem : styles.bottomItem}>
        {({ pressed }) => (
          <>
            <ActiveMotion focused={focused} pressed={pressed} desktop={desktop}>
              <TabLottie route={route.name} focused={focused} fallback={options.tabBarIcon?.({ focused, color, size: 24 })} />
            </ActiveMotion>
            <Text style={[desktop ? styles.topLabel : styles.bottomLabel, { color }, focused && styles.labelOn]}>{options.title}</Text>
          </>
        )}
      </Pressable>
    );
  });

  if (!desktop) {
    return <View style={[styles.bottomBar, { paddingBottom: Math.max(insets.bottom, 8) }]}>{items}</View>;
  }

  const cart = state.routes.find((r) => r.name === 'cart');
  const favorites = state.routes.find((r) => r.name === 'favorites');
  return (
    <View style={[styles.topBar, { paddingTop: insets.top }]}>
      <View style={styles.topInner}>
        <View style={styles.brand}>
          <Image source={require('../../assets/brand/logo-mark.png')} style={styles.logo} resizeMode="contain" accessibilityLabel={t('home.logoLabel')} />
          <Text style={styles.wordmark}>{t('home.wordmark')}</Text>
        </View>
        <View style={styles.topItems}>{items}</View>
        <View style={styles.actions}>
          <PressableScale style={styles.iconBtn} onPress={() => router.push('/notifications')} accessibilityRole="button" accessibilityLabel={t('home.notifications')}>
            <BellIcon size={20} />
          </PressableScale>
          {favorites && (
            <PressableScale style={styles.iconBtn} onPress={() => navigateToTab(favorites.key)} accessibilityRole="button" accessibilityLabel={t('tabs.favorites')}>
              <HeartIcon size={20} />
            </PressableScale>
          )}
          {cart && (
            <PressableScale style={styles.iconBtn} onPress={() => navigateToTab(cart.key)} accessibilityRole="button" accessibilityLabel={t('tabs.cart')}>
              <CartIcon size={20} />
            </PressableScale>
          )}
        </View>
      </View>
    </View>
  );
}

const native = Platform.OS !== 'web';

/**
 * Tab icon motion around the Lottie icon (which carries the activation animation itself):
 * squashes while pressed; on activation it lifts, a soft teal bubble grows behind it, and a teal indicator grows in
 * (a pill above the icon on the bottom bar, an underline on the desktop top nav).
 */
function ActiveMotion({ focused, pressed, desktop, children }: { focused: boolean; pressed: boolean; desktop: boolean; children: ReactNode }) {
  const reduced = useReducedMotion();
  const on = useAnimValue(focused ? 1 : 0);
  const press = useAnimValue(0);

  useEffect(() => {
    if (reduced) {
      on.setValue(focused ? 1 : 0);
      return;
    }
    Animated.spring(on, { toValue: focused ? 1 : 0, speed: 14, bounciness: 12, useNativeDriver: native }).start();
  }, [focused, reduced, on]);

  useEffect(() => {
    if (reduced) return;
    Animated.spring(press, { toValue: pressed ? 1 : 0, speed: 40, bounciness: pressed ? 0 : 8, useNativeDriver: native }).start();
  }, [pressed, reduced, press]);

  const indicator = {
    opacity: on,
    transform: [{ scaleX: on.interpolate({ inputRange: [0, 1], outputRange: [0.2, 1] }) }],
  };
  const bubble = {
    opacity: on.interpolate({ inputRange: [0, 1], outputRange: [0, 1] }),
    transform: [{ scale: on.interpolate({ inputRange: [0, 1], outputRange: [0.3, 1] }) }],
  };
  const icon = {
    transform: [
      { translateY: on.interpolate({ inputRange: [0, 1], outputRange: [0, desktop ? 0 : -2] }) },
      { scale: Animated.multiply(on.interpolate({ inputRange: [0, 1], outputRange: [1, 1.08] }), press.interpolate({ inputRange: [0, 1], outputRange: [1, 0.82] })) },
    ],
  };
  return (
    <View style={styles.iconWrap}>
      <Animated.View style={[styles.bubble, bubble]} />
      <Animated.View style={[desktop ? styles.underline : styles.pill, indicator]} />
      <Animated.View style={icon}>{children}</Animated.View>
    </View>
  );
}

const styles = StyleSheet.create({
  iconWrap: { alignItems: 'center', justifyContent: 'center' },
  bubble: { position: 'absolute', width: 38, height: 38, borderRadius: 19, backgroundColor: colors.teal + '22' },
  pill: { position: 'absolute', top: -10, width: 28, height: 4, borderRadius: 2, backgroundColor: colors.teal },
  underline: { position: 'absolute', bottom: -14, width: 24, height: 3, borderRadius: 2, backgroundColor: colors.teal },
  bottomBar: {
    flexDirection: 'row',
    backgroundColor: colors.background,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    paddingTop: 8,
  },
  bottomItem: { flex: 1, alignItems: 'center', gap: 4, minHeight: 52, justifyContent: 'center' },
  // Arabic glyphs descend below the baseline; explicit lineHeight keeps labels from clipping.
  bottomLabel: { fontSize: 11, lineHeight: 18 },
  labelOn: { fontWeight: '700' },
  topBar: { backgroundColor: colors.background, borderBottomWidth: 1, borderBottomColor: colors.border },
  topInner: {
    width: '100%',
    maxWidth: CONTENT_MAX_WIDTH,
    alignSelf: 'center',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 24,
    height: 72,
  },
  brand: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  logo: { width: 44, height: 30 },
  wordmark: { fontSize: 20, fontWeight: '800', color: colors.navy, letterSpacing: 1.6 },
  topItems: { flexDirection: 'row', gap: 8 },
  topItem: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 8, paddingHorizontal: 14, borderRadius: 12 },
  topLabel: { fontSize: 14, lineHeight: 22 },
  actions: { flexDirection: 'row', gap: 8 },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
});
