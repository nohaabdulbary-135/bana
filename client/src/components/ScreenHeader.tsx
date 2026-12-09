import type { Href } from 'expo-router';
import type { ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';

import BackButton from '@/components/BackButton';
import { FadeInUp } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

type Props = {
  title: string;
  subtitle?: string | null;
  /** Where back goes when there is no history; omit `back` on tab screens (no back button). */
  back?: Href | false;
  action?: ReactNode;
};

/** Screen header: back button + title on one row, optional action at the end, subtitle only when it adds information. */
export default function ScreenHeader({ title, subtitle, back = false, action }: Props) {
  return (
    <FadeInUp style={styles.wrap}>
      <View style={styles.row}>
        {back ? <BackButton fallback={back} /> : null}
        <Text style={styles.title} numberOfLines={1}>
          {title}
        </Text>
        {action}
      </View>
      {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 4, marginBottom: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44 },
  title: { flex: 1, fontSize: 22, fontWeight: '700', color: colors.navy },
  subtitle: { fontSize: 14, color: colors.muted },
});
