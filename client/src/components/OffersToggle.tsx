import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { FadeInUp, PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { setOffersOptIn } from '@/lib/api';
import { auth, useAuth } from '@/lib/auth';
import { registerPush } from '@/lib/push';
import { colors } from '@/theme/colors';

/** The customer's consent to offers on their phone. Off until they turn it on. */
export default function OffersToggle() {
  const { t } = useTranslation();
  const { customer } = useAuth();
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<string | null>(null);
  if (!customer) return null;

  const change = async (on: boolean) => {
    setBusy(true);
    setNote(null);
    try {
      auth.setCustomer(await setOffersOptIn(on));
      if (on && (await registerPush(true)) === 'denied') setNote(t('notifications.offersDenied'));
    } catch {
      setNote(t('notifications.offersFailed'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <FadeInUp delay={60} style={styles.card}>
      <View style={styles.flex}>
        <Text style={styles.title}>{t('notifications.offers')}</Text>
        <Text style={styles.hint}>{note ?? t('notifications.offersHint')}</Text>
      </View>
      <PressableScale
        onPress={() => change(!customer.offers_opt_in)}
        disabled={busy}
        accessibilityRole="switch"
        accessibilityState={{ checked: customer.offers_opt_in, disabled: busy }}
        accessibilityLabel={t('notifications.offers')}
        style={[styles.track, customer.offers_opt_in && styles.trackOn]}>
        <View style={styles.thumb} />
      </PressableScale>
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, backgroundColor: colors.surface },
  flex: { flex: 1 },
  title: { fontSize: 15, fontWeight: '600', color: colors.navy },
  hint: { fontSize: 13, lineHeight: 21, color: colors.muted },
  // Start/end follow the reading direction, so no left/right math is needed.
  track: { width: 48, height: 28, borderRadius: 14, padding: 3, flexDirection: 'row', justifyContent: 'flex-start', backgroundColor: colors.border },
  trackOn: { justifyContent: 'flex-end', backgroundColor: colors.teal },
  thumb: { width: 22, height: 22, borderRadius: 11, backgroundColor: colors.background },
});
