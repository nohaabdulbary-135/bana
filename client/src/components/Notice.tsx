import { StyleSheet } from 'react-native';

import { InfoIcon } from '@/components/icons';
import { FadeInUp } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

/** Says in red why the button above or below it did not go on. */
export default function Notice({ text }: { text: string }) {
  return (
    <FadeInUp key={text} distance={6} duration={220} style={styles.box}>
      <InfoIcon size={20} color={colors.danger} />
      <Text style={styles.text} accessibilityLiveRegion="polite" role="alert">
        {text}
      </Text>
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  box: { marginBottom: 8, flexDirection: 'row', alignItems: 'center', gap: 10, padding: 12, borderRadius: 12, borderWidth: 1, borderColor: colors.danger, backgroundColor: 'rgba(220,38,38,0.06)' },
  text: { flex: 1, fontSize: 14, lineHeight: 21, fontWeight: '500', color: colors.danger },
});
