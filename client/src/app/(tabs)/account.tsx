import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ApiError, getNotifications, sendOtp, updateMe, verifyOtp } from '@/lib/api';
import { auth, useAuth } from '@/lib/auth';
import Button from '@/components/Button';
import Field from '@/components/Field';
import { FocusFade } from '@/components/motion';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { colors } from '@/theme/colors';

export default function AccountScreen() {
  const { status, customer } = useAuth();
  // A new key remounts the form once the saved profile arrives, so the name field starts with the stored name.
  const customerId = customer?.id ?? 'pending';

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <FocusFade style={styles.flex}>
          <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
            <View style={styles.column}>
              {status === 'loading' ? <ActivityIndicator color={colors.navy} /> : status === 'signedIn' ? <Profile key={customerId} /> : <Login />}
            </View>
          </ScrollView>
        </FocusFade>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

/** Maps a failed auth request to one friendly Arabic line; nothing from the request is shown or logged. */
function useAuthError() {
  const { t } = useTranslation();
  return (e: unknown, field: 'phone' | 'code'): string => {
    if (e instanceof ApiError) {
      if (e.status === 422 && e.errors[field]?.[0]) return e.errors[field][0];
      if (e.status === 429) return t('account.tooMany');
      if (e.status === 503) return t('account.unavailable');
    }
    return t('account.error');
  };
}

function Login() {
  const { t } = useTranslation();
  const describe = useAuthError();
  const [step, setStep] = useState<'phone' | 'code'>('phone');
  const [phone, setPhone] = useState('');
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [wait, setWait] = useState(0);

  useEffect(() => {
    if (wait <= 0) return;
    const timer = setTimeout(() => setWait(wait - 1), 1000);
    return () => clearTimeout(timer);
  }, [wait]);

  const send = async () => {
    setBusy(true);
    setError(null);
    try {
      const res = await sendOtp(phone);
      setWait(res.resend_in);
      setStep('code');
    } catch (e) {
      if (e instanceof ApiError && e.status === 429 && e.retryAfter) setWait(e.retryAfter);
      setError(describe(e, 'phone'));
    } finally {
      setBusy(false);
    }
  };

  const verify = async () => {
    setBusy(true);
    setError(null);
    try {
      const res = await verifyOtp(phone, code);
      await auth.signIn(res.token, res.customer);
    } catch (e) {
      setError(describe(e, 'code'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.gap}>
      <Text style={styles.title}>{t('account.welcome')}</Text>
      <Text style={styles.muted}>{t('account.welcomeHint')}</Text>
      {step === 'phone' ? (
        <>
          <Field label={t('account.phone')} value={phone} onChangeText={setPhone} placeholder={t('account.phonePlaceholder')} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" error={error} />
          <Button label={t('account.sendCode')} onPress={send} disabled={busy || phone.trim().length < 8} />
        </>
      ) : (
        <>
          <Text style={styles.muted}>{t('account.codeSent', { phone })}</Text>
          <Field label={t('account.code')} value={code} onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 6))} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={6} error={error} />
          <Button label={t('account.verify')} onPress={verify} disabled={busy || code.length !== 6} />
          <Button variant="secondary" label={wait > 0 ? t('account.resendIn', { seconds: wait }) : t('account.resend')} onPress={send} disabled={busy || wait > 0} />
          <Button variant="secondary" label={t('account.changePhone')} onPress={() => { setStep('phone'); setCode(''); setError(null); }} />
        </>
      )}
    </View>
  );
}

function Profile() {
  const { t } = useTranslation();
  const { customer } = useAuth();
  const [name, setName] = useState(customer?.name ?? '');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [unread, setUnread] = useState(0);

  // Refresh the unread count each time the tab is shown.
  useFocusEffect(
    useCallback(() => {
      void getNotifications().then((r) => setUnread(r.meta.unread), () => undefined);
    }, []),
  );
  const [error, setError] = useState<string | null>(null);

  const save = async () => {
    setBusy(true);
    setError(null);
    setMessage(null);
    try {
      auth.setCustomer(await updateMe(name.trim()));
      setMessage(t('account.saved'));
    } catch (e) {
      setError(e instanceof ApiError && e.status === 422 && e.errors.name?.[0] ? e.errors.name[0] : t('account.error'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.gap}>
      <Text style={styles.title}>{customer?.name ? t('account.hello', { name: customer.name }) : t('account.welcome')}</Text>
      {customer ? <Text style={[styles.muted, styles.ltr]}>{customer.phone}</Text> : null}
      {!customer?.name ? <Text style={styles.muted}>{t('account.nameMissing')}</Text> : null}
      <Field label={t('account.name')} value={name} onChangeText={setName} placeholder={t('account.namePlaceholder')} autoComplete="name" error={error} />
      {message ? <Text style={styles.ok}>{message}</Text> : null}
      <Button label={t('account.save')} onPress={save} disabled={busy || name.trim().length < 2} />
      <Button variant="secondary" label={unread > 0 ? t('notifications.withCount', { count: unread }) : t('account.notifications')} onPress={() => router.push('/notifications')} />
      <Button variant="secondary" label={t('account.chat')} onPress={() => router.push('/chat')} />
      <Button variant="secondary" label={t('account.addresses')} onPress={() => router.push('/addresses')} />
      <Button variant="secondary" label={t('account.prescriptions')} onPress={() => router.push('/prescriptions')} />
      <Button variant="secondary" label={t('account.signOut')} onPress={() => void auth.signOut()} />
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH },
  gap: { gap: 16 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 15, color: colors.muted, textAlign: 'auto' },
  ltr: { writingDirection: 'ltr', textAlign: 'left' },
  ok: { fontSize: 14, color: colors.teal },
});
