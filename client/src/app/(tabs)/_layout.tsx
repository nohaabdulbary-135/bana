import { Tabs } from 'expo-router';
import type { ComponentType } from 'react';
import { useTranslation } from 'react-i18next';

import { AccountIcon, CartIcon, HomeIcon, type IconProps, OrdersIcon, StoreIcon } from '@/components/icons';
import { colors } from '@/theme/colors';

const tabs: { name: string; title: 'home' | 'store' | 'cart' | 'orders' | 'account'; Icon: ComponentType<IconProps> }[] = [
  { name: 'index', title: 'home', Icon: HomeIcon },
  { name: 'store', title: 'store', Icon: StoreIcon },
  { name: 'cart', title: 'cart', Icon: CartIcon },
  { name: 'orders', title: 'orders', Icon: OrdersIcon },
  { name: 'account', title: 'account', Icon: AccountIcon },
];

export default function TabsLayout() {
  const { t } = useTranslation();

  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.navy,
        tabBarInactiveTintColor: colors.muted,
        // Arabic glyphs descend below the baseline; give the label room so it isn't clipped.
        tabBarLabelStyle: { fontSize: 11, lineHeight: 18 },
        tabBarStyle: { borderTopColor: colors.border },
      }}>
      {tabs.map(({ name, title, Icon }) => (
        <Tabs.Screen
          key={name}
          name={name}
          options={{ title: t(`tabs.${title}`), tabBarIcon: ({ color }) => <Icon color={color} /> }}
        />
      ))}
    </Tabs>
  );
}
