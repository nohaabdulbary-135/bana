import { useTranslation } from 'react-i18next';
import { Image, StyleSheet, Text, View } from 'react-native';

import { colors } from '@/theme/colors';

export default function HomeScreen() {
  const { t } = useTranslation();

  return (
    <View style={styles.container}>
      <Image
        source={require('../../assets/brand/logo-mark.png')}
        style={styles.logo}
        resizeMode="contain"
        accessibilityLabel={t('home.logoLabel')}
      />
      <Text style={styles.title}>{t('home.title')}</Text>
      <Text style={styles.brandLine}>{t('home.brandLine')}</Text>
      <Text style={styles.subtitle}>{t('home.subtitle')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
    gap: 4,
  },
  logo: { width: 200, height: 136, marginBottom: 16 },
  title: { fontSize: 44, fontWeight: '800', color: colors.navy, letterSpacing: 2 },
  brandLine: { fontSize: 16, fontWeight: '600', color: colors.navy, letterSpacing: 6 },
  subtitle: { fontSize: 18, color: colors.muted, marginTop: 16 },
});
