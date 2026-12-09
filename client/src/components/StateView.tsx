import { StyleSheet } from 'react-native';

import { BlinkEmpty } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import { FadeInUp } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

type Props = { title: string; hint?: string; action?: { label: string; onPress: () => void } };

/** Empty or error state: our blinking Lottie, a short title, an optional hint and one clear action (e.g. retry). */
export default function StateView({ title, hint, action }: Props) {
  return (
    <FadeInUp style={styles.wrap}>
      <FadeInUp fromScale={0.9}>
        <BlinkEmpty size={160} />
      </FadeInUp>
      <FadeInUp delay={100}>
        <Text style={styles.title}>{title}</Text>
      </FadeInUp>
      {hint ? (
        <FadeInUp delay={160}>
          <Text style={styles.hint}>{hint}</Text>
        </FadeInUp>
      ) : null}
      {action ? (
        <FadeInUp delay={220}>
          <Button label={action.label} onPress={action.onPress} style={styles.button} />
        </FadeInUp>
      ) : null}
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  wrap: { alignItems: 'center', gap: 10, paddingVertical: 32, paddingHorizontal: 16 },
  title: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  hint: { fontSize: 14, color: colors.muted, textAlign: 'center', maxWidth: 420 },
  button: { minWidth: 200, maxWidth: 360, marginTop: 6 },
});
