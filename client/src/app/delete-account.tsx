import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import Button from '@/components/Button';
import Field from '@/components/Field';
import { CheckIcon, InfoIcon, TrashIcon, UserRemoveIcon } from '@/components/icons';
import { FadeInUp, Float, stagger } from '@/components/motion';
import ScreenHeader from '@/components/ScreenHeader';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, deleteAccount } from '@/lib/api';
import { auth, useAuth } from '@/lib/auth';
import { cart } from '@/lib/cart';
import { colors } from '@/theme/colors';

/**
 * Account deletion (App Store rule): says what goes and what stays, asks for a typed word, then signs out.
 * An order in progress blocks deletion on the server; the screen explains and links to the orders.
 */
export default function DeleteAccountScreen() {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';
  const { status } = useAuth();
  const [word, setWord] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<'openOrders' | 'error' | null>(null);
  const [done, setDone] = useState(false);

  useEffect(() => {
    if (status === 'signedOut' && !done) router.replace('/account');
  }, [status, done]);

  const confirmWord = t('deleteAccount.confirmWord');
  const ready = word.trim() === confirmWord;

  const submit = async () => {
    setBusy(true);
    setError(null);
    try {
      await deleteAccount(word.trim());
      setDone(true);
      cart.clear();
      await auth.clear();
    } catch (e) {
      setError(e instanceof ApiError && e.code === 'open_orders' ? 'openOrders' : 'error');
    } finally {
      setBusy(false);
    }
  };

  if (done) {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={styles.doneWrap}>
          <FadeInUp fromScale={0.6} distance={0}>
            <Float distance={6}>
              <View style={styles.doneBadge}>
                <CheckIcon size={44} color={colors.navy} />
              </View>
            </Float>
          </FadeInUp>
          <FadeInUp delay={160}>
            <Text style={styles.doneTitle}>{t('deleteAccount.doneTitle')}</Text>
          </FadeInUp>
          <FadeInUp delay={220}>
            <Text style={styles.doneHint}>{t('deleteAccount.doneHint')}</Text>
          </FadeInUp>
          <FadeInUp delay={300}>
            <Button label={t('deleteAccount.home')} onPress={() => router.replace('/')} style={styles.capped} />
          </FadeInUp>
        </View>
      </SafeAreaView>
    );
  }

  const removed = t('deleteAccount.removed', { returnObjects: true }) as string[];

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentDesktop]} keyboardShouldPersistTaps="handled">
          <View style={[styles.inner, desktop && styles.card]}>
            <ScreenHeader title={t('deleteAccount.title')} back="/account" />

            <FadeInUp delay={40} style={styles.intro}>
              <View style={styles.tile}>
                <UserRemoveIcon size={26} />
              </View>
              <Text style={[styles.body, styles.flex]}>{t('deleteAccount.intro')}</Text>
            </FadeInUp>

            <FadeInUp delay={100}>
              <Text style={styles.section}>{t('deleteAccount.removedTitle')}</Text>
            </FadeInUp>
            <View style={styles.list}>
              {removed.map((line, i) => (
                <FadeInUp key={line} delay={130 + stagger(i, 50)} style={[styles.row, i > 0 && styles.divider]}>
                  <TrashIcon size={20} />
                  <Text style={[styles.body, styles.flex]}>{line}</Text>
                </FadeInUp>
              ))}
            </View>

            <FadeInUp delay={340}>
              <Text style={styles.section}>{t('deleteAccount.keptTitle')}</Text>
            </FadeInUp>
            <FadeInUp delay={370} style={styles.kept}>
              <InfoIcon size={20} />
              <Text style={[styles.small, styles.flex]}>{t('deleteAccount.kept')}</Text>
            </FadeInUp>

            <FadeInUp delay={420} style={styles.confirm}>
              <Field label={t('deleteAccount.confirmLabel')} value={word} onChangeText={setWord} autoCapitalize="none" autoCorrect={false} />
              {error ? (
                <FadeInUp distance={6} duration={220} style={styles.alert}>
                  <Text style={styles.alertText}>{t(`deleteAccount.${error}`)}</Text>
                  {error === 'openOrders' ? (
                    <Button variant="secondary" label={t('deleteAccount.viewOrders')} onPress={() => router.navigate('/orders')} style={styles.capped} />
                  ) : null}
                </FadeInUp>
              ) : null}
              <View style={[styles.actions, desktop && styles.actionsDesktop]}>
                <Button label={t('deleteAccount.submit')} onPress={submit} disabled={!ready || busy} style={[styles.danger, desktop && styles.capped]} />
                <Button variant="secondary" label={t('deleteAccount.cancel')} onPress={() => (router.canGoBack() ? router.back() : router.replace('/account'))} style={desktop && styles.capped} />
              </View>
            </FadeInUp>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 48 },
  contentDesktop: { paddingHorizontal: 24, paddingTop: 32, paddingBottom: 64 },
  inner: { width: '100%', gap: 12 },
  // Desktop: a centered form card, not the phone column stretched.
  card: { maxWidth: 620, alignSelf: 'center', padding: 32, borderRadius: 24, borderWidth: 1, borderColor: colors.border },
  intro: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, backgroundColor: colors.surface },
  tile: { width: 48, height: 48, borderRadius: 14, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center' },
  section: { fontSize: 14, fontWeight: '700', color: colors.navy, marginTop: 8 },
  list: { borderRadius: 16, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 12 },
  divider: { borderTopWidth: 1, borderTopColor: colors.border },
  kept: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, padding: 14, borderRadius: 16, backgroundColor: colors.surface },
  body: { fontSize: 15, lineHeight: 24, color: colors.foreground },
  small: { fontSize: 14, lineHeight: 22, color: colors.muted },
  confirm: { gap: 12, marginTop: 8 },
  alert: { gap: 10, padding: 12, borderRadius: 12, borderWidth: 1, borderColor: colors.danger },
  alertText: { fontSize: 14, lineHeight: 22, color: colors.danger },
  actions: { gap: 10 },
  actionsDesktop: { flexDirection: 'row', alignItems: 'center' },
  danger: { backgroundColor: colors.danger },
  capped: { minWidth: 200, maxWidth: 360 },
  doneWrap: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12, padding: 24 },
  doneBadge: { width: 96, height: 96, borderRadius: 48, backgroundColor: 'rgba(75,195,198,0.18)', alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderColor: colors.teal },
  doneTitle: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  doneHint: { fontSize: 15, color: colors.muted, textAlign: 'center', maxWidth: 420 },
});
