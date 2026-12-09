import { useTranslation } from 'react-i18next';
import { StyleSheet } from 'react-native';

import { ComingSoonAnim } from '@/components/animations/BanaLottie';
import { FadeInUp, FocusFade } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

/** Placeholder for tabs that are not built yet: the "eyewear workshop" animation + a friendly line. */
export default function ComingSoon() {
  const { t } = useTranslation();

  return (
    <FocusFade style={styles.container}>
      <FadeInUp fromScale={0.9}>
        <ComingSoonAnim size={220} />
      </FadeInUp>
      <FadeInUp delay={150}>
        <Text style={styles.title}>{t('common.soon')}</Text>
      </FadeInUp>
      <FadeInUp delay={260}>
        <Text style={styles.text}>{t('common.soonHint')}</Text>
      </FadeInUp>
    </FocusFade>
  );
}

const styles = StyleSheet.create({
  container: { alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: colors.background, paddingHorizontal: 24 },
  title: { fontSize: 20, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  text: { fontSize: 15, color: colors.muted, textAlign: 'center' },
});
