import { Tabs } from 'expo-router';
import type { ComponentType } from 'react';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';

import BotAssistant from '@/components/bot/BotAssistant';
import { AccountIcon, CartIcon, HeartIcon, HomeIcon, type IconProps, OrdersIcon, StoreIcon } from '@/components/icons';
import TabBar from '@/components/TabBar';
import { useBreakpoint } from '@/hooks/useBreakpoint';

const tabs: { name: string; title: 'home' | 'store' | 'favorites' | 'cart' | 'orders' | 'account'; Icon: ComponentType<IconProps> }[] = [
  { name: 'index', title: 'home', Icon: HomeIcon },
  { name: 'store', title: 'store', Icon: StoreIcon },
  { name: 'favorites', title: 'favorites', Icon: HeartIcon },
  { name: 'cart', title: 'cart', Icon: CartIcon },
  { name: 'orders', title: 'orders', Icon: OrdersIcon },
  { name: 'account', title: 'account', Icon: AccountIcon },
];

export default function TabsLayout() {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';

  return (
    <View style={{ flex: 1 }}>
      <Tabs
        tabBar={(props) => <TabBar {...props} />}
        // lazy: false mounts every tab up front so the first switch doesn't stall (and skip the tab Lottie).
        // shortcut: fine while tabs are light; revisit when store/orders screens load real data.
        screenOptions={{ headerShown: false, tabBarPosition: desktop ? 'top' : 'bottom', lazy: false }}>
        {tabs.map(({ name, title, Icon }) => (
          <Tabs.Screen
            key={name}
            name={name}
            options={{ title: t(`tabs.${title}`), tabBarIcon: ({ color }) => <Icon color={color} /> }}
          />
        ))}
      </Tabs>
      <BotAssistant />
    </View>
  );
}
