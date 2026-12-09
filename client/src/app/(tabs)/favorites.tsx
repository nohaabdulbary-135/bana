import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import Button from '@/components/Button';
import ProductCard from '@/components/ProductCard';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { getCatalogMeta, getFavorites, type Currency, type Product } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useFavorites } from '@/lib/favorites';
import { colors } from '@/theme/colors';

const COLUMNS = { phone: 2, tablet: 3, desktop: 4 } as const;

/** Everything the customer marked with a heart. Reloads each time the tab is shown; un-hearting removes the card. */
export default function FavoritesScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const { ids } = useFavorites();
  const columns = COLUMNS[useBreakpoint()];
  const [items, setItems] = useState<Product[] | null>(null);
  const [currency, setCurrency] = useState<Currency | null>(null);
  const [failed, setFailed] = useState(false);

  useFocusEffect(
    useCallback(() => {
      if (status !== 'signedIn') return;
      void Promise.all([getFavorites(), getCatalogMeta()]).then(
        ([list, meta]) => {
          setItems(list);
          setCurrency(meta.currency);
          setFailed(false);
        },
        () => setFailed(true),
      );
    }, [status]),
  );

  // A heart removed here disappears at once, without waiting for the next load.
  const shown = items?.filter((p) => ids.has(p.id)) ?? null;

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.column}>
          <Text style={styles.title}>{t('favorites.title')}</Text>
          {status === 'signedOut' ? (
            <View style={styles.gap}>
              <Text style={styles.muted}>{t('favorites.loginNeeded')}</Text>
              <Button label={t('checkout.login')} onPress={() => router.navigate('/account')} />
            </View>
          ) : failed ? (
            <Text style={styles.muted}>{t('common.loadError')}</Text>
          ) : shown === null ? (
            <ActivityIndicator color={colors.navy} />
          ) : shown.length === 0 ? (
            <View style={styles.gap}>
              <Text style={styles.muted}>{t('favorites.empty')}</Text>
              <Button label={t('cart.browse')} onPress={() => router.navigate('/store')} />
            </View>
          ) : (
            <View style={styles.grid}>
              {shown.map((p) => (
                <View key={p.id} style={{ width: `${100 / columns}%`, padding: 6 }}>
                  {currency ? <ProductCard product={p} currency={currency} /> : null}
                </View>
              ))}
            </View>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 14, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 12 },
  gap: { gap: 12 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -6 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
});
