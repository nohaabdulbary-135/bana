import { useEffect } from 'react';
import { StyleSheet, View } from 'react-native';

import { CartSuccess } from '@/components/animations/BanaLottie';
import { FadeInUp } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

/** Full-screen "added to cart" moment: our success Lottie + a line, then `onDone` (usually: go to the cart). */
export default function AddedToCart({ label, onDone }: { label: string; onDone: () => void }) {
  useEffect(() => {
    const timer = setTimeout(onDone, 1700);
    return () => clearTimeout(timer);
  }, [onDone]);

  return (
    <View style={styles.overlay} accessibilityViewIsModal accessibilityLiveRegion="assertive">
      <FadeInUp fromScale={0.8} distance={0} duration={300} style={styles.card}>
        <CartSuccess size={140} />
        <Text style={styles.text}>{label}</Text>
      </FadeInUp>
    </View>
  );
}

const styles = StyleSheet.create({
  overlay: { ...StyleSheet.absoluteFill, backgroundColor: 'rgba(255,255,255,0.92)', alignItems: 'center', justifyContent: 'center', zIndex: 10 },
  card: { alignItems: 'center', gap: 8, padding: 24 },
  text: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
});
