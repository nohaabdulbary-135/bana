import { router } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { DoctorIcon, TechnicianIcon } from '@/components/icons';
import { PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

const TEAM = [
  { topic: 'technician', Icon: TechnicianIcon, label: 'chatHelp.technician' },
  { topic: 'doctor', Icon: DoctorIcon, label: 'chatHelp.doctor' },
] as const;

/** «Need help with your prescription?» Shown at the prescription step only, so the team hears from buyers. */
export default function ChatHelp() {
  const { t } = useTranslation();
  return (
    <View style={styles.box}>
      <Text style={styles.title}>{t('chatHelp.title')}</Text>
      <View style={styles.row}>
        {TEAM.map(({ topic, Icon, label }) => (
          <PressableScale key={topic} style={styles.btn} onPress={() => router.push({ pathname: '/chat', params: { with: topic } })} accessibilityRole="button">
            <Icon size={22} />
            <Text style={styles.label}>{t(label)}</Text>
          </PressableScale>
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { gap: 8, marginTop: 6 },
  title: { fontSize: 13, color: colors.muted },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  btn: { flexGrow: 1, flexBasis: 140, maxWidth: 240, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 12, paddingHorizontal: 12, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  label: { fontSize: 14, fontWeight: '500', color: colors.navy },
});
