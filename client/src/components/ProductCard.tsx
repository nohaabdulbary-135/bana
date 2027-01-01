import { router } from "expo-router";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Animated, Easing, Platform, StyleSheet, View } from "react-native";
import Photo from "@/components/Photo";
import Text from "@/components/Text";

import { HeartPop } from "@/components/animations/BanaLottie";
import { KindIcon } from "@/components/icons";
import {
  PressableScale,
  useAnimValue,
  useReducedMotion,
} from "@/components/motion";
import type { Currency, Product } from "@/lib/api";
import { formatPrice } from "@/lib/money";
import {
  CornerRibbon,
  DiscountSticker,
  ribbonBadge,
} from "@/components/ProductBadges";
import { favorites, useFavorites } from "@/lib/favorites";
import { insetStart } from "@/lib/rtl";
import { colors } from "@/theme/colors";

export default function ProductCard({
  product,
  currency,
}: {
  product: Product;
  currency: Currency;
}) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const { ids, signedIn } = useFavorites();
  const favorite = ids.has(product.id);
  const imageIn = useAnimValue(0);
  // The heart sits at the photo's bottom corner; it is a sibling of the card, so track the photo height.
  const [imageHeight, setImageHeight] = useState(0);
  const ribbon = ribbonBadge(product.badges);
  const thumb = product.thumb_url ?? product.image_url;

  const revealImage = () =>
    reduced
      ? imageIn.setValue(1)
      : Animated.timing(imageIn, {
          toValue: 1,
          duration: 450,
          easing: Easing.out(Easing.cubic),
          useNativeDriver: Platform.OS !== "web",
        }).start();

  return (
    // The favorite button is a sibling of the card's press area, never nested inside it (no button-in-button).
    <View style={styles.wrap}>
      <PressableScale
        style={styles.card}
        onPress={() => router.push({ pathname: "/product/[slug]", params: { slug: product.slug } })}
        accessibilityRole="button"
        accessibilityLabel={product.name}
      >
        <View
          style={styles.imageBox}
          onLayout={(e) => setImageHeight(e.nativeEvent.layout.height)}
        >
          {thumb ? (
            <Animated.View
              style={[
                styles.image,
                {
                  opacity: imageIn,
                  transform: [
                    {
                      scale: imageIn.interpolate({
                        inputRange: [0, 1],
                        outputRange: [0.92, 1],
                      }),
                    },
                  ],
                },
              ]}
            >
              <Photo uri={thumb} label={product.name} onLoad={revealImage} />
            </Animated.View>
          ) : (
            <KindIcon kind={product.kind} size={96} />
          )}
          {product.in_stock === false ? (
            <View style={styles.soldOut}>
              <Text style={styles.soldOutText}>{t("stock.soldOut")}</Text>
            </View>
          ) : null}
        </View>
        {ribbon ? <CornerRibbon badge={ribbon} /> : null}
        <View style={styles.info}>
          {product.kind === 'frame' ? <Text style={styles.brand}>{product.brand.name}</Text> : null}
          <Text style={styles.name} numberOfLines={1}>
            {product.name}
          </Text>
          <View style={styles.row}>
            <View style={styles.prices}>
              <Text style={styles.price}>
                {formatPrice(product.price, currency)}
              </Text>
              {product.compare_at_price ? (
                <Text style={styles.oldPrice}>
                  {formatPrice(product.compare_at_price, currency)}
                </Text>
              ) : null}
            </View>
            <View style={styles.colors}>
              {(product.kind === 'accessory' ? [] : product.variants.slice(0, 4)).map((v) => (
                <View
                  key={v.id}
                  style={[styles.dot, { backgroundColor: v.color_hex }]}
                  accessibilityLabel={v.color_name}
                />
              ))}
            </View>
          </View>
        </View>
      </PressableScale>
      <PressableScale
        style={[styles.fav, insetStart(8), { top: Math.max(imageHeight - 40, 8) }]}
        onPress={() => void favorites.toggle(product.id, signedIn)}
        hitSlop={8}
        accessibilityRole="button"
        accessibilityState={{ selected: favorite }}
        accessibilityLabel={t("home.favorite")}
      >
        <HeartPop active={favorite} size={24} />
      </PressableScale>
      {product.discount_percent ? (
        <DiscountSticker percent={product.discount_percent} />
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { flex: 1 },
  card: {
    flex: 1,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 16,
    overflow: "hidden",
    backgroundColor: colors.background,
  },
  // Fixed aspect ratio keeps cards proportional at any column width (phone 2, tablet 3, desktop 4).
  imageBox: {
    aspectRatio: 1.45,
    backgroundColor: colors.surface,
    alignItems: "center",
    justifyContent: "center",
  },
  image: { width: "86%", height: "76%" },
  soldOut: {
    position: "absolute",
    bottom: 8,
    alignSelf: "center",
    backgroundColor: colors.navy,
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 3,
  },
  soldOutText: { fontSize: 11, fontWeight: "700", color: colors.background },
  fav: {
    position: "absolute",
    top: 8,
    width: 32,
    height: 32,
    borderRadius: 16,
    backgroundColor: colors.background,
    alignItems: "center",
    justifyContent: "center",
  },
  info: { paddingHorizontal: 12, paddingTop: 10, paddingBottom: 12 },
  brand: {
    fontSize: 11,
    fontWeight: "600",
    color: colors.muted,
    textAlign: "left",
    writingDirection: "ltr",
  },
  name: {
    fontSize: 14,
    fontWeight: "500",
    color: colors.foreground,
    marginTop: 2,
    marginBottom: 6,
  },
  row: {
    flexDirection: "row",
    justifyContent: "space-between",
    alignItems: "center",
  },
  prices: { gap: 1 },
  oldPrice: {
    fontSize: 11,
    color: colors.muted,
    textDecorationLine: "line-through",
    writingDirection: "ltr",
  },
  price: {
    fontSize: 13,
    fontWeight: "800",
    color: colors.navy,
    writingDirection: "ltr",
  },
  colors: { flexDirection: "row", gap: 4 },
  dot: {
    width: 12,
    height: 12,
    borderRadius: 6,
    borderWidth: 1,
    borderColor: colors.border,
  },
});
