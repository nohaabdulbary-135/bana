import { router, type Href } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { StyleSheet } from 'react-native';

import { BackIcon } from '@/components/icons';
import { PressableScale } from '@/components/motion';
import { colors } from '@/theme/colors';

/** Back for stack screens; a deep link opened in a fresh tab has no history, so it falls back to `fallback`. */
export default function BackButton({ fallback = '/store' }: { fallback?: Href }) {
  const { t } = useTranslation();
  return (
    <PressableScale
      style={styles.btn}
      onPress={() => (router.canGoBack() ? router.back() : router.replace(fallback))}
      accessibilityRole="button"
      accessibilityLabel={t('product.back')}>
      <BackIcon size={20} />
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  btn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
});
