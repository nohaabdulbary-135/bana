import { useTranslation } from 'react-i18next';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';

import { FrameIcon, HeartIcon } from '@/components/icons';
import type { Currency, Product } from '@/lib/api';
import { formatPrice } from '@/lib/money';
import { colors } from '@/theme/colors';

export default function ProductCard({ product, currency }: { product: Product; currency: Currency }) {
  const { t } = useTranslation();

  return (
    <View style={styles.card}>
      <View style={styles.imageBox}>
        {product.image_url ? (
          <Image source={{ uri: product.image_url }} style={styles.image} resizeMode="contain" accessibilityLabel={product.name} />
        ) : (
          <FrameIcon size={96} />
        )}
        <Pressable style={styles.fav} accessibilityRole="button" accessibilityLabel={t('home.favorite')}>
          <HeartIcon size={16} />
        </Pressable>
      </View>
      <View style={styles.info}>
        <Text style={styles.brand}>{product.brand.name}</Text>
        <Text style={styles.name} numberOfLines={1}>
          {product.name}
        </Text>
        <View style={styles.row}>
          <Text style={styles.price}>{formatPrice(product.price, currency)}</Text>
          <View style={styles.colors}>
            {product.variants.slice(0, 4).map((v) => (
              <View key={v.id} style={[styles.dot, { backgroundColor: v.color_hex }]} accessibilityLabel={v.color_name} />
            ))}
          </View>
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { flex: 1, borderWidth: 1, borderColor: colors.border, borderRadius: 16, overflow: 'hidden', backgroundColor: colors.background },
  // Fixed aspect ratio keeps cards proportional at any column width (phone 2, tablet 3, desktop 4).
  imageBox: { aspectRatio: 1.45, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  image: { width: '86%', height: '76%' },
  fav: {
    position: 'absolute',
    top: 8,
    start: 8,
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: colors.background,
    alignItems: 'center',
    justifyContent: 'center',
  },
  info: { paddingHorizontal: 12, paddingTop: 10, paddingBottom: 12 },
  brand: { fontSize: 11, fontWeight: '600', color: colors.muted, textAlign: 'left', writingDirection: 'ltr' },
  name: { fontSize: 14, fontWeight: '500', color: colors.foreground, marginTop: 2, marginBottom: 6 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  price: { fontSize: 13, fontWeight: '800', color: colors.navy, writingDirection: 'ltr' },
  colors: { flexDirection: 'row', gap: 4 },
  dot: { width: 12, height: 12, borderRadius: 6, borderWidth: 1, borderColor: colors.border },
});
