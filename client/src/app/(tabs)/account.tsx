import { router, useFocusEffect, useLocalSearchParams, type Href } from 'expo-router';
import { useCallback, useEffect, useState, type ComponentType } from 'react';
import { useTranslation } from 'react-i18next';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BrandMarkIntro, GlassesLoader } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import Field from '@/components/Field';
import {
  AccountIcon,
  BackIcon,
  BellIcon,
  ChevronForwardIcon,
  DocumentIcon,
  DoctorIcon,
  InfoIcon,
  KeyIcon,
  MapPinIcon,
  MessageIcon,
  OrdersIcon,
  PencilIcon,
  ReturnIcon,
  SavedRxIcon,
  ShieldIcon,
  SignOutIcon,
  TechnicianIcon,
  UserPlusIcon,
  UserRemoveIcon,
  WhatsAppIcon,
  type IconProps,
} from '@/components/icons';
import { FadeInUp, FocusFade, PressableScale, stagger } from '@/components/motion';
import OtpInput from '@/components/OtpInput';
import ScreenHeader from '@/components/ScreenHeader';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, getOtpChannels, getUnreadCount, sendOtp, type AuthIntent, type OtpChannel, updateMe, verifyOtp } from '@/lib/api';
import { auth, useAuth } from '@/lib/auth';
import { insetEnd } from '@/lib/rtl';
import { colors } from '@/theme/colors';

type MenuKey = 'notifications' | 'orders' | 'chat' | 'chatDoctor' | 'addresses' | 'prescriptions';

const menu: { key: MenuKey; Icon: ComponentType<IconProps>; open: () => void }[] = [
  { key: 'notifications', Icon: BellIcon, open: () => router.push('/notifications') },
  { key: 'orders', Icon: OrdersIcon, open: () => router.navigate('/orders') },
  { key: 'chat', Icon: TechnicianIcon, open: () => router.push({ pathname: '/chat', params: { with: 'technician' } }) },
  { key: 'chatDoctor', Icon: DoctorIcon, open: () => router.push({ pathname: '/chat', params: { with: 'doctor' } }) },
  { key: 'addresses', Icon: MapPinIcon, open: () => router.push('/addresses') },
  { key: 'prescriptions', Icon: SavedRxIcon, open: () => router.push('/prescriptions') },
];

const policies = [
  { key: 'about', Icon: InfoIcon },
  { key: 'privacy', Icon: ShieldIcon },
  { key: 'terms', Icon: DocumentIcon },
  { key: 'returns', Icon: ReturnIcon },
] as const;
const openPolicy = (key: (typeof policies)[number]['key']) => router.push({ pathname: '/page/[key]', params: { key } });

/** About us and policy links: a row list on phone (signed in), compact links elsewhere. Required by the app stores. */
function PolicyLinks({ variant, delay = 0 }: { variant: 'list' | 'links'; delay?: number }) {
  const { t } = useTranslation();
  if (variant === 'links') {
    return (
      <FadeInUp delay={delay} style={styles.policyLinks}>
        {policies.map(({ key, Icon }) => (
          <PressableScale key={key} style={styles.policyLink} onPress={() => openPolicy(key)} accessibilityRole="link">
            <Icon size={18} />
            <Text style={styles.policyLinkText}>{t(`account.pages.${key}`)}</Text>
          </PressableScale>
        ))}
      </FadeInUp>
    );
  }
  return (
    <>
      <FadeInUp delay={delay}>
        <Text style={styles.section}>{t('account.about')}</Text>
      </FadeInUp>
      <View style={styles.list}>
        {policies.map(({ key, Icon }, i) => (
          <FadeInUp key={key} delay={delay + 30 + stagger(i, 50)}>
            <PressableScale style={[styles.row, i > 0 && styles.rowDivider]} onPress={() => openPolicy(key)} accessibilityRole="link">
              <View style={styles.tile}>
                <Icon size={22} />
              </View>
              <Text style={[styles.rowTitle, styles.flex]}>{t(`account.pages.${key}`)}</Text>
              <ChevronForwardIcon size={18} color={colors.muted} />
            </PressableScale>
          </FadeInUp>
        ))}
      </View>
    </>
  );
}

/** Only in-app paths are followed after sign-in (`/account?next=/checkout`), never another origin. */
const safeNext = (next?: string): Href | null => (next && /^\/[a-z]/i.test(next) ? (next as Href) : null);

export default function AccountScreen() {
  const { status, customer } = useAuth();
  const breakpoint = useBreakpoint();
  const desktop = breakpoint === 'desktop';
  // A new key remounts the profile once the saved customer arrives, so the name field starts with the stored name.
  const customerId = customer?.id ?? 'pending';

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <FocusFade style={styles.flex}>
          <ScrollView contentContainerStyle={[styles.content, breakpoint !== 'phone' && styles.contentWide]} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
            <View style={styles.inner}>
              {status === 'loading' ? (
                <View style={styles.loader}>
                  <GlassesLoader size={140} />
                </View>
              ) : status === 'signedIn' ? (
                <SignedIn key={customerId} desktop={desktop} />
              ) : (
                <Login desktop={desktop} />
              )}
            </View>
          </ScrollView>
        </FocusFade>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

// ── Signed out ───────────────────────────────────────────────────────────────

/** Maps a failed auth request to one translated line; server text and request data are never shown or logged. */
function useAuthError() {
  const { t } = useTranslation();
  return (e: unknown, field: 'phone' | 'code'): string => {
    if (e instanceof ApiError) {
      if (e.code === 'no_account') return t('account.noAccountError');
      if (e.code === 'account_exists') return t('account.accountExistsError');
      if (e.code === 'channel_unavailable') return t('account.channelUnavailable');
      if (e.code === 'delivery_failed') return t('account.deliveryFailed');
      if (e.status === 422) return t(field === 'phone' ? 'account.invalidPhone' : 'account.invalidCode');
      if (e.status === 429) return t('account.tooMany');
      if (e.status === 503) return t('account.unavailable');
    }
    return t('account.error');
  };
}

/** First the customer says whether they already have an account; each choice has its own short form. */
function Login({ desktop }: { desktop: boolean }) {
  const { t } = useTranslation();
  const [intent, setIntent] = useState<AuthIntent | null>(null);

  if (intent !== null) return <LoginForm key={intent} intent={intent} desktop={desktop} onSwitch={setIntent} onBack={() => setIntent(null)} />;

  const choices = [
    { key: 'register', Icon: UserPlusIcon, title: t('account.registerTitle'), hint: t('account.registerHint') },
    { key: 'login', Icon: KeyIcon, title: t('account.loginTitle'), hint: t('account.loginHint') },
  ] as const;

  return (
    <View style={[styles.welcome, desktop && styles.welcomeDesktop]}>
      <FadeInUp fromScale={0.9} style={styles.center}>
        <BrandMarkIntro size={desktop ? 240 : 200} />
      </FadeInUp>
      <FadeInUp delay={80}>
        <Text style={[styles.title, styles.centerText]}>{t('account.welcome')}</Text>
      </FadeInUp>
      <FadeInUp delay={140}>
        <Text style={[styles.muted, styles.centerText]}>{t('account.welcomeHint')}</Text>
      </FadeInUp>
      <View style={[styles.choices, desktop && styles.choicesRow]}>
        {choices.map(({ key, Icon, title, hint }, i) => (
          <FadeInUp key={key} delay={220 + stagger(i, 90)} style={desktop ? styles.flex : undefined}>
            <PressableScale style={[styles.choice, key === 'register' && styles.choicePrimary]} onPress={() => setIntent(key)} accessibilityRole="button" accessibilityHint={hint}>
              <View style={[styles.tile, styles.tileLarge, key === 'register' && styles.tileOnTint]}>
                <Icon size={30} />
              </View>
              <View style={styles.flex}>
                <Text style={styles.choiceTitle}>{title}</Text>
                <Text style={styles.small}>{hint}</Text>
              </View>
              <ChevronForwardIcon size={20} color={colors.muted} />
            </PressableScale>
          </FadeInUp>
        ))}
      </View>
      <PolicyLinks variant="links" delay={420} />
    </View>
  );
}

function LoginForm({ intent, desktop, onSwitch, onBack }: { intent: AuthIntent; desktop: boolean; onSwitch: (intent: AuthIntent) => void; onBack: () => void }) {
  const { t } = useTranslation();
  const describe = useAuthError();
  // `back` = the screen asking to sign in is still underneath: return to it with its choices intact.
  const { next, back } = useLocalSearchParams<{ next?: string; back?: string }>();
  const [name, setName] = useState('');
  const [step, setStep] = useState<'phone' | 'code'>('phone');
  const [phone, setPhone] = useState('');
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [wait, setWait] = useState(0);
  // The ways to receive the code. Until the server answers (or if it cannot) there is one plain button, as the main way always works.
  const [channels, setChannels] = useState<OtpChannel[]>([]);
  const [channel, setChannel] = useState<OtpChannel>('sms');
  const both = channels.length > 1;
  const other: OtpChannel = channel === 'sms' ? 'whatsapp' : 'sms';

  const loadChannels = useCallback(() => {
    getOtpChannels().then(
      (list) => {
        setChannels(list);
        if (list[0]) setChannel((cur) => (list.includes(cur) ? cur : list[0]));
      },
      () => {},
    );
  }, []);
  useEffect(loadChannels, [loadChannels]);

  useEffect(() => {
    if (wait <= 0) return;
    const timer = setTimeout(() => setWait(wait - 1), 1000);
    return () => clearTimeout(timer);
  }, [wait]);

  const send = async (via: OtpChannel = channel) => {
    setBusy(true);
    setError(null);
    try {
      const res = await sendOtp(phone, intent, channels.length > 0 ? via : undefined);
      setChannel(via);
      setWait(res.resend_in);
      setCode('');
      setStep('code');
    } catch (e) {
      if (e instanceof ApiError && e.status === 429 && e.retryAfter) setWait(e.retryAfter);
      setError(describe(e, 'phone'));
      // Staff switched a way off meanwhile: show what is left.
      if (e instanceof ApiError && e.code === 'channel_unavailable') loadChannels();
    } finally {
      setBusy(false);
    }
  };

  const verify = async (value: string) => {
    setBusy(true);
    setError(null);
    try {
      const res = await verifyOtp(phone, value, intent === 'register' ? name.trim() || undefined : undefined);
      await auth.signIn(res.token, res.customer);
      const target = safeNext(next);
      if (target) {
        // Drop the param so a later sign-in on this tab doesn't jump again.
        router.setParams({ next: undefined, back: undefined });
        // Not router.back(): inside the tabs it goes to the home tab first.
        if (back) router.dismissTo(target);
        else router.replace(target);
      }
    } catch (e) {
      setError(describe(e, 'code'));
    } finally {
      setBusy(false);
    }
  };

  const changeCode = (value: string) => {
    setCode(value);
    setError(null);
    // The sixth digit (typed, pasted or autofilled from the SMS) submits on its own.
    if (value.length === 6 && !busy) void verify(value);
  };

  const Icon = intent === 'register' ? UserPlusIcon : KeyIcon;
  return (
    <FadeInUp style={[styles.form, desktop && styles.formDesktop]}>
      <View style={styles.formHead}>
        <PressableScale
          style={styles.iconBtn}
          onPress={step === 'code' ? () => { setStep('phone'); setError(null); } : onBack}
          accessibilityRole="button"
          accessibilityLabel={t('common.back')}>
          <BackIcon size={20} />
        </PressableScale>
        <Text style={[styles.title, styles.flex]}>{t(step === 'code' ? 'account.codeTitle' : intent === 'register' ? 'account.registerTitle' : 'account.loginTitle')}</Text>
      </View>

      {step === 'phone' ? (
        <FadeInUp key="phone" axis="start" distance={24} style={styles.gap}>
          <View style={styles.formIntro}>
            <View style={[styles.tile, styles.tileLarge]}>
              <Icon size={30} />
            </View>
            <Text style={[styles.muted, styles.flex]}>{t(both ? 'account.phoneHintChoose' : 'account.phoneHint')}</Text>
          </View>
          {intent === 'register' ? <Field label={t('account.nameOptional')} value={name} onChangeText={setName} autoComplete="name" textContentType="name" /> : null}
          <Field
            label={t('account.phone')}
            value={phone}
            onChangeText={(v) => { setPhone(v); setError(null); }}
            placeholder={t('account.phonePlaceholder')}
            keyboardType="phone-pad"
            autoComplete="tel"
            textContentType="telephoneNumber"
            onSubmitEditing={() => phone.trim().length >= 8 && !busy && void send(channels[0] ?? 'sms')}
            style={styles.ltrInput}
            error={error}
          />
          <View style={styles.agree}>
            <Text style={styles.small}>{t('account.agree.before')}</Text>
            <PressableScale onPress={() => openPolicy('terms')} accessibilityRole="link">
              <Text style={styles.agreeLink}>{t('account.pages.terms')}</Text>
            </PressableScale>
            <Text style={styles.small}>{t('account.agree.and')}</Text>
            <PressableScale onPress={() => openPolicy('privacy')} accessibilityRole="link">
              <Text style={styles.agreeLink}>{t('account.pages.privacy')}</Text>
            </PressableScale>
          </View>
          {both ? (
            <View style={styles.sendWays}>
              {channels.map((via, i) => (
                <Button
                  key={via}
                  variant={i === 0 ? 'primary' : 'secondary'}
                  label={t(`account.sendBy.${via}`)}
                  icon={via === 'whatsapp' ? <WhatsAppIcon size={20} color={i === 0 ? colors.background : undefined} /> : <MessageIcon size={20} color={i === 0 ? colors.background : undefined} />}
                  onPress={() => void send(via)}
                  disabled={busy || phone.trim().length < 8}
                />
              ))}
            </View>
          ) : (
            <Button label={t('account.sendCode')} onPress={() => void send()} disabled={busy || phone.trim().length < 8} />
          )}
          <PressableScale style={styles.link} onPress={() => onSwitch(intent === 'register' ? 'login' : 'register')} accessibilityRole="button">
            <Text style={styles.linkText}>{t(intent === 'register' ? 'account.haveAccount' : 'account.noAccount')}</Text>
          </PressableScale>
        </FadeInUp>
      ) : (
        <FadeInUp key="code" axis="start" distance={24} style={styles.gap}>
          <Text style={styles.muted}>{t(both ? `account.codeSentBy.${channel}` : 'account.codeSent', { phone: `⁦${phone}⁩` })}</Text>
          <OtpInput value={code} onChange={changeCode} label={t('account.code')} error={error} autoFocus />
          <Button label={t('account.verify')} onPress={() => void verify(code)} disabled={busy || code.length !== 6} />
          <View style={styles.links}>
            <PressableScale style={styles.link} onPress={() => void send()} disabled={busy || wait > 0} accessibilityRole="button" accessibilityState={{ disabled: busy || wait > 0 }}>
              <Text style={[styles.linkText, (busy || wait > 0) && styles.linkOff]}>{wait > 0 ? t('account.resendIn', { seconds: wait }) : t('account.resend')}</Text>
            </PressableScale>
            {both && wait <= 0 ? (
              <PressableScale style={styles.link} onPress={() => void send(other)} disabled={busy} accessibilityRole="button">
                <Text style={[styles.linkText, busy && styles.linkOff]}>{t(`account.sendBy.${other}`)}</Text>
              </PressableScale>
            ) : null}
            <PressableScale style={styles.link} onPress={() => { setStep('phone'); setCode(''); setError(null); }} accessibilityRole="button">
              <Text style={styles.linkText}>{t('account.changePhone')}</Text>
            </PressableScale>
          </View>
        </FadeInUp>
      )}
    </FadeInUp>
  );
}

// ── Signed in ────────────────────────────────────────────────────────────────

function SignedIn({ desktop }: { desktop: boolean }) {
  const { t } = useTranslation();
  const [unread, setUnread] = useState(0);

  // Badge only: the count without downloading the inbox, refreshed each time the tab is shown.
  useFocusEffect(
    useCallback(() => {
      void getUnreadCount().then(setUnread, () => undefined);
    }, []),
  );

  const signOut = (
    <PressableScale style={styles.signOut} onPress={() => void auth.signOut()} accessibilityRole="button">
      <View style={styles.tile}>
        <SignOutIcon size={22} />
      </View>
      <Text style={styles.signOutText}>{t('account.signOut')}</Text>
    </PressableScale>
  );

  // Destructive and rare: a quiet row after sign out, confirmed on its own screen.
  const remove = (
    <PressableScale style={styles.signOut} onPress={() => router.push('/delete-account')} accessibilityRole="button">
      <View style={styles.tile}>
        <UserRemoveIcon size={22} />
      </View>
      <Text style={[styles.signOutText, styles.dangerText]}>{t('account.deleteAccount')}</Text>
    </PressableScale>
  );

  if (desktop) {
    return (
      <>
        <ScreenHeader title={t('tabs.account')} />
        <View style={styles.desktopRow}>
          <FadeInUp axis="start" distance={24} style={styles.aside}>
            <ProfileCard />
            {signOut}
            {remove}
            <PolicyLinks variant="links" delay={200} />
          </FadeInUp>
          <View style={styles.grid}>
            {menu.map(({ key, Icon, open }, i) => (
              <FadeInUp key={key} delay={80 + stagger(i, 60)} fromScale={0.96} style={styles.gridCell}>
                <PressableScale style={styles.card} onPress={open} accessibilityRole="button">
                  <View style={[styles.tile, styles.tileLarge]}>
                    <Icon size={30} />
                  </View>
                  <Text style={styles.cardTitle}>{t(`account.${key}`)}</Text>
                  <Text style={styles.small}>{t(`account.hints.${key}`)}</Text>
                  {key === 'notifications' && unread > 0 ? <Badge count={unread} style={[styles.cardBadge, insetEnd(14)]} /> : null}
                </PressableScale>
              </FadeInUp>
            ))}
          </View>
        </View>
      </>
    );
  }

  return (
    <>
      <ScreenHeader title={t('tabs.account')} />
      <FadeInUp delay={40}>
        <ProfileCard />
      </FadeInUp>
      <FadeInUp delay={100}>
        <Text style={styles.section}>{t('account.menu')}</Text>
      </FadeInUp>
      <View style={styles.list}>
        {menu.map(({ key, Icon, open }, i) => (
          <FadeInUp key={key} delay={120 + stagger(i, 50)}>
            <PressableScale style={[styles.row, i > 0 && styles.rowDivider]} onPress={open} accessibilityRole="button">
              <View style={styles.tile}>
                <Icon size={22} />
              </View>
              <View style={styles.flex}>
                <Text style={styles.rowTitle}>{t(`account.${key}`)}</Text>
                <Text style={styles.small}>{t(`account.hints.${key}`)}</Text>
              </View>
              {key === 'notifications' && unread > 0 ? <Badge count={unread} /> : null}
              <ChevronForwardIcon size={18} color={colors.muted} />
            </PressableScale>
          </FadeInUp>
        ))}
      </View>
      <PolicyLinks variant="list" delay={440} />
      <FadeInUp delay={560}>{signOut}</FadeInUp>
      <FadeInUp delay={600}>{remove}</FadeInUp>
    </>
  );
}

function Badge({ count, style }: { count: number; style?: StyleProp<ViewStyle> }) {
  return (
    <FadeInUp fromScale={0.4} distance={0} duration={260} style={[styles.badge, style]}>
      <Text style={styles.badgeText}>{count > 99 ? '99+' : count}</Text>
    </FadeInUp>
  );
}

function ProfileCard() {
  const { t } = useTranslation();
  const { customer } = useAuth();
  const [name, setName] = useState(customer?.name ?? '');
  const [editing, setEditing] = useState(!customer?.name);
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const save = async () => {
    setBusy(true);
    setError(null);
    setSaved(false);
    try {
      auth.setCustomer(await updateMe(name.trim()));
      setSaved(true);
      setEditing(false);
    } catch (e) {
      setError(e instanceof ApiError && e.status === 422 ? t('account.nameInvalid') : t('account.error'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={styles.profile}>
      <View style={styles.profileRow}>
        <View style={styles.avatar}>
          <AccountIcon size={30} />
        </View>
        <View style={styles.flex}>
          <Text style={styles.name} numberOfLines={1}>
            {customer?.name ? t('account.hello', { name: customer.name }) : t('account.welcome')}
          </Text>
          {customer ? <Text style={styles.phone}>{`⁦${customer.phone}⁩`}</Text> : null}
        </View>
        <PressableScale
          style={styles.iconBtn}
          onPress={() => { setEditing((v) => !v); setSaved(false); setError(null); }}
          accessibilityRole="button"
          accessibilityLabel={t('account.editName')}
          accessibilityState={{ expanded: editing }}>
          <PencilIcon size={18} />
        </PressableScale>
      </View>
      {saved ? (
        <FadeInUp distance={4} duration={220}>
          <Text style={styles.ok}>{t('account.saved')}</Text>
        </FadeInUp>
      ) : null}
      {editing ? (
        <FadeInUp distance={8} duration={260} style={styles.gap}>
          {!customer?.name ? <Text style={styles.small}>{t('account.nameMissing')}</Text> : null}
          <Field label={t('account.name')} value={name} onChangeText={setName} placeholder={t('account.namePlaceholder')} autoComplete="name" error={error} />
          <Button label={t('account.save')} onPress={save} disabled={busy || name.trim().length < 2} style={styles.saveBtn} />
        </FadeInUp>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  // Bottom room so the floating bana bot never covers the last row on phones.
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 120 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24, paddingBottom: 48 },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', gap: 12 },
  loader: { alignItems: 'center', paddingVertical: 80 },
  gap: { gap: 14 },
  center: { alignItems: 'center' },
  centerText: { textAlign: 'center' },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  muted: { fontSize: 14, lineHeight: 22, color: colors.muted },
  small: { fontSize: 13, color: colors.muted },
  section: { fontSize: 14, fontWeight: '700', color: colors.navy, marginTop: 8 },
  tile: { width: 44, height: 44, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  tileLarge: { width: 56, height: 56, borderRadius: 16 },
  tileOnTint: { backgroundColor: colors.background },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  // Signed out
  welcome: { gap: 10, paddingTop: 8 },
  welcomeDesktop: { maxWidth: 780, width: '100%', alignSelf: 'center', paddingTop: 24 },
  choices: { gap: 12, marginTop: 14 },
  choicesRow: { flexDirection: 'row', gap: 16 },
  choice: { flexDirection: 'row', alignItems: 'center', gap: 14, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background, minHeight: 96 },
  choicePrimary: { borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.08)' },
  choiceTitle: { fontSize: 16, fontWeight: '700', color: colors.navy, marginBottom: 2 },
  form: { gap: 16 },
  formDesktop: { width: '100%', maxWidth: 480, alignSelf: 'center', marginTop: 32, padding: 28, borderRadius: 20, borderWidth: 1, borderColor: colors.border },
  formHead: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  formIntro: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 16, backgroundColor: colors.surface },
  ltrInput: { writingDirection: 'ltr', textAlign: 'left' },
  sendWays: { gap: 10 },
  links: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' },
  link: { paddingVertical: 8, alignSelf: 'center' },
  linkText: { fontSize: 14, fontWeight: '500', color: colors.navy, textDecorationLine: 'underline' },
  agree: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: 4 },
  agreeLink: { fontSize: 13, fontWeight: '500', color: colors.navy, textDecorationLine: 'underline', paddingVertical: 6 },
  linkOff: { color: colors.muted, textDecorationLine: 'none' },
  // Signed in
  profile: { gap: 12, padding: 16, borderRadius: 20, backgroundColor: colors.surface },
  profileRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  avatar: { width: 56, height: 56, borderRadius: 28, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderColor: colors.teal },
  name: { fontSize: 18, fontWeight: '700', color: colors.navy },
  phone: { fontSize: 14, color: colors.muted },
  ok: { fontSize: 13, color: colors.navy },
  saveBtn: { alignSelf: 'flex-start', minWidth: 140 },
  list: { borderRadius: 16, borderWidth: 1, borderColor: colors.border, overflow: 'hidden' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 12, backgroundColor: colors.background },
  rowDivider: { borderTopWidth: 1, borderTopColor: colors.border },
  rowTitle: { fontSize: 15, fontWeight: '600', color: colors.foreground },
  badge: { minWidth: 24, height: 24, borderRadius: 12, paddingHorizontal: 7, backgroundColor: colors.teal, alignItems: 'center', justifyContent: 'center' },
  badgeText: { fontSize: 12, fontWeight: '700', color: colors.navy },
  signOut: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 14, paddingVertical: 10, alignSelf: 'flex-start' },
  signOutText: { fontSize: 15, fontWeight: '500', color: colors.muted },
  dangerText: { color: colors.danger },
  policyLinks: { gap: 2, marginTop: 8, paddingTop: 12, borderTopWidth: 1, borderTopColor: colors.border },
  policyLink: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 8, alignSelf: 'flex-start' },
  policyLinkText: { fontSize: 14, color: colors.navy },
  desktopRow: { flexDirection: 'row', gap: 28, alignItems: 'flex-start' },
  aside: { width: 340, gap: 8 },
  grid: { flex: 1, flexDirection: 'row', flexWrap: 'wrap', gap: 16 },
  gridCell: { width: '31.5%', flexGrow: 1 },
  card: { gap: 8, padding: 20, borderRadius: 20, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background, minHeight: 168 },
  cardTitle: { fontSize: 16, fontWeight: '700', color: colors.navy, marginTop: 6 },
  cardBadge: { position: 'absolute', top: 14 },
});
