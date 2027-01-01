import { useState } from 'react';
import { Platform, RefreshControl } from 'react-native';

import { colors } from '@/theme/colors';

/** Pull down to refresh, for a ScrollView's `refreshControl`. Phones only: the browser has its own reload. */
export function useRefresh(load: () => Promise<unknown>) {
  const [refreshing, setRefreshing] = useState(false);
  if (Platform.OS === 'web') return undefined;
  const refresh = () => {
    setRefreshing(true);
    void load().finally(() => setRefreshing(false));
  };
  return <RefreshControl refreshing={refreshing} onRefresh={refresh} tintColor={colors.teal} colors={[colors.navy, colors.teal]} />;
}
