import type { Tabs } from 'expo-router';
import type { ComponentProps } from 'react';
import { useTranslation } from 'react-i18next';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';

import { BellIcon, CartIcon } from '@/components/icons';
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
        {options.tabBarIcon?.({ focused, color, size: 24 })}
        <Text style={[desktop ? styles.topLabel : styles.bottomLabel, { color }, focused && styles.labelOn]}>{options.title}</Text>
      </Pressable>
    );
  });

  if (!desktop) {
    return <View style={[styles.bottomBar, { paddingBottom: Math.max(insets.bottom, 8) }]}>{items}</View>;
  }

  const cart = state.routes.find((r) => r.name === 'cart');
  return (
    <View style={[styles.topBar, { paddingTop: insets.top }]}>
      <View style={styles.topInner}>
        <View style={styles.brand}>
          <Image source={require('../../assets/brand/logo-mark.png')} style={styles.logo} resizeMode="contain" accessibilityLabel={t('home.logoLabel')} />
          <Text style={styles.wordmark}>{t('home.wordmark')}</Text>
        </View>
        <View style={styles.topItems}>{items}</View>
        <View style={styles.actions}>
          <Pressable style={styles.iconBtn} accessibilityRole="button" accessibilityLabel={t('home.notifications')}>
            <BellIcon size={20} />
          </Pressable>
          {cart && (
            <Pressable style={styles.iconBtn} onPress={() => navigateToTab(cart.key)} accessibilityRole="button" accessibilityLabel={t('tabs.cart')}>
              <CartIcon size={20} />
            </Pressable>
          )}
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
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
