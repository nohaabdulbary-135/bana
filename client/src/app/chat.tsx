import * as ImagePicker from 'expo-image-picker';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState, type ComponentType } from 'react';
import { useTranslation } from 'react-i18next';
import {
  AppState,
  Image,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  TextInput,
  View,
  type NativeScrollEvent,
  type NativeSyntheticEvent,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, ChatTyping } from '@/components/animations/BanaLottie';
import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import { ChatAttachIcon, ChatSendIcon, CloseIcon, DoctorIcon, TechnicianIcon, type IconProps } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger } from '@/components/motion';
import Text, { FONT_FAMILY } from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { chatImageUrl, getChat, getChatStaff, sendChatMessage, type ChatMessage, type ChatStaff, type ChatTopic } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

const POLL_MS = 5000;
const NEAR_BOTTOM_PX = 120;
const TOPICS: { key: ChatTopic; Icon: ComponentType<IconProps> }[] = [
  { key: 'technician', Icon: TechnicianIcon },
  { key: 'doctor', Icon: DoctorIcon },
];

type Phase = 'loading' | 'error' | 'ready';
type Picked = { uri: string; name: string; type: string };

// Polling only makes sense while someone is looking at the thread.
const appVisible = () => AppState.currentState === 'active' && !(Platform.OS === 'web' && typeof document !== 'undefined' && document.hidden);

const timeOf = (iso: string) => {
  const d = new Date(iso);
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
};

/** The customer's threads with the team (technician / doctor). New messages arrive by polling while the screen is focused and visible. */
export default function ChatScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const params = useLocalSearchParams<{ with?: string; staff?: string }>();
  const topic: ChatTopic = params.with === 'doctor' ? 'doctor' : 'technician';
  // No `staff` yet = the customer is still choosing whom to talk to; 0 = whoever is available.
  const staff = params.staff === undefined || params.staff === '' ? null : Number(params.staff) || 0;

  if (status === 'signedOut') {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={[styles.page, styles.header]}>
          <BackButton fallback="/account" />
          <Text style={styles.title}>{t(`chat.title_${topic}`)}</Text>
        </View>
        <FadeInUp style={styles.center}>
          <ChatTyping size={120} />
          <Text style={styles.stateTitle}>{t('chat.loginTitle')}</Text>
          <Text style={styles.stateText}>{t(`chat.loginNeeded_${topic}`)}</Text>
          <Button label={t('checkout.login')} onPress={() => router.replace('/account')} style={styles.cappedBtn} />
        </FadeInUp>
      </SafeAreaView>
    );
  }

  const choose = (id: number) => router.setParams({ staff: String(id) });
  const thread =
    staff === null ? (
      <StaffPicker key={topic} topic={topic} desktop={desktop} onPick={choose} />
    ) : (
      <Thread key={`${topic}-${staff}`} topic={topic} staff={staff} desktop={desktop} onChange={() => router.setParams({ staff: '' })} />
    );

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        {desktop ? (
          <View style={[styles.page, styles.flex, styles.desktopPage]}>
            <FadeInUp style={styles.header}>
              <BackButton fallback="/account" />
              <Text style={styles.title}>{t('chat.threads')}</Text>
            </FadeInUp>
            <View style={[styles.flex, styles.desktopRow]}>
              <View style={styles.sideList}>
                {TOPICS.map(({ key, Icon }, i) => {
                  const selected = key === topic;
                  return (
                    <FadeInUp key={key} delay={stagger(i, 80)} axis="start" distance={16}>
                      <PressableScale
                        style={[styles.threadCard, selected && styles.threadCardOn]}
                        onPress={() => router.setParams({ with: key, staff: '' })}
                        accessibilityRole="tab"
                        accessibilityState={{ selected }}>
                        <View style={[styles.avatar, selected && styles.avatarOn]}>
                          <Icon size={24} />
                        </View>
                        <View style={styles.flex}>
                          <Text style={styles.threadTitle}>{t(`chat.with_${key}`)}</Text>
                          <Text style={styles.threadHint}>{t(`chat.threadHint_${key}`)}</Text>
                        </View>
                      </PressableScale>
                    </FadeInUp>
                  );
                })}
                <Text style={styles.disclaimer}>{t('chat.disclaimer')}</Text>
              </View>
              <FadeInUp style={[styles.flex, styles.pane]} delay={120}>
                {thread}
              </FadeInUp>
            </View>
          </View>
        ) : (
          <View style={[styles.flex, styles.phonePage]}>{thread}</View>
        )}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

/** Who to talk to: each doctor or technician by name and branch, or whoever is available. */
function StaffPicker({ topic, desktop, onPick }: { topic: ChatTopic; desktop: boolean; onPick: (id: number) => void }) {
  const { t } = useTranslation();
  const { token } = useAuth();
  const [people, setPeople] = useState<ChatStaff[] | null>(null);
  const [failed, setFailed] = useState(false);

  const load = useCallback(() => {
    getChatStaff(topic).then(setPeople, () => setFailed(true));
  }, [topic]);
  useEffect(() => {
    if (token) load();
  }, [token, load]);
  const retry = () => {
    setFailed(false);
    setPeople(null);
    load();
  };

  const Icon = topic === 'doctor' ? DoctorIcon : TechnicianIcon;
  const options: (ChatStaff | null)[] = people ? [...people, null] : [];

  return (
    <View style={styles.flex}>
      <View style={[styles.threadHeader, desktop && styles.threadHeaderDesktop]}>
        {!desktop && <BackButton fallback="/account" />}
        <View style={styles.flex}>
          <Text style={styles.threadName}>{t(`chat.pick_${topic}`)}</Text>
          <Text style={styles.threadHint}>{t('chat.pickHint')}</Text>
        </View>
      </View>
      <ScrollView style={styles.flex} contentContainerStyle={[styles.pickList, (!people || failed) && styles.listCentered]}>
        {failed ? (
          <FadeInUp style={styles.center}>
            <BlinkEmpty size={140} />
            <Text style={styles.stateText}>{t('chat.staffError')}</Text>
            <Button variant="secondary" label={t('common.retry')} onPress={retry} style={styles.cappedBtn} />
          </FadeInUp>
        ) : !people ? (
          <BubbleSkeletons />
        ) : (
          options.map((person, i) => (
            <FadeInUp key={person?.id ?? 0} delay={stagger(i, 70)}>
              <PressableScale style={styles.threadCard} onPress={() => onPick(person?.id ?? 0)} accessibilityRole="button">
                <View style={styles.avatar}>
                  <Icon size={24} />
                </View>
                <View style={styles.flex}>
                  <Text style={styles.threadTitle}>{person ? person.name : t(`chat.any_${topic}`)}</Text>
                  <Text style={styles.threadHint}>{person ? (person.branch ?? t('chat.noBranch')) : t('chat.anyHint')}</Text>
                </View>
              </PressableScale>
            </FadeInUp>
          ))
        )}
        {!desktop && <Text style={styles.disclaimerCenter}>{t('chat.disclaimer')}</Text>}
      </ScrollView>
    </View>
  );
}

/** One thread: header, messages and the composer. Remounted per topic and person, so switching starts clean. */
function Thread({ topic, staff, desktop, onChange }: { topic: ChatTopic; staff: number; desktop: boolean; onChange: () => void }) {
  const { t } = useTranslation();
  const { token } = useAuth();
  const [phase, setPhase] = useState<Phase>('loading');
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [assignee, setAssignee] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [image, setImage] = useState<Picked | null>(null);
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState(false);
  const [attempt, setAttempt] = useState(0);

  const seen = useRef(new Set<number>());
  const lastId = useRef(0);
  const [firstBatchMax, setFirstBatchMax] = useState(0); // messages after the first load animate in
  const inFlight = useRef(false);
  const stick = useRef(true); // follow new messages only while the reader is near the bottom
  // Only the scroll method is needed; a callback ref keeps this independent of RN's internal instance type.
  const scroller = useRef<{ scrollToEnd: (options?: { animated?: boolean }) => void } | null>(null);

  const merge = useCallback((incoming: ChatMessage[]) => {
    const fresh = incoming.filter((m) => !seen.current.has(m.id));
    for (const m of incoming) {
      seen.current.add(m.id);
      lastId.current = Math.max(lastId.current, m.id);
    }
    if (fresh.length) setMessages((cur) => [...cur, ...fresh].sort((a, b) => a.id - b.id));
  }, []);

  // First load: the server returns the latest 100, oldest first.
  useEffect(() => {
    if (!token) return; // session still restoring
    let current = true;
    getChat(topic, staff).then(
      (res) => {
        if (!current) return;
        seen.current = new Set();
        lastId.current = 0;
        merge(res.data);
        setFirstBatchMax(lastId.current);
        setAssignee(res.meta.assignee);
        stick.current = true;
        setPhase('ready');
      },
      () => current && setPhase('error'),
    );
    return () => {
      current = false;
    };
  }, [topic, staff, attempt, merge, token]);

  const poll = useCallback(async () => {
    if (inFlight.current || !appVisible()) return;
    inFlight.current = true;
    try {
      const res = await getChat(topic, staff, lastId.current || undefined);
      setAssignee(res.meta.assignee);
      merge(res.data);
    } catch {
      // A failed tick is retried by the next one.
    } finally {
      inFlight.current = false;
    }
  }, [topic, staff, merge]);

  useFocusEffect(
    useCallback(() => {
      if (phase !== 'ready') return;
      const timer = setInterval(() => void poll(), POLL_MS);
      return () => clearInterval(timer);
    }, [phase, poll]),
  );

  const onScroll = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    const { contentOffset, contentSize, layoutMeasurement } = e.nativeEvent;
    stick.current = contentSize.height - (contentOffset.y + layoutMeasurement.height) < NEAR_BOTTOM_PX;
  };

  // shortcut: picked photos stay in the picker's cache dir on native (expo-file-system isn't installed to delete them); the OS clears that cache.
  const pick = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 });
    const asset = res.canceled ? null : res.assets[0];
    if (asset) setImage({ uri: asset.uri, name: asset.fileName ?? 'photo.jpg', type: asset.mimeType ?? 'image/jpeg' });
  };

  const canSend = !sending && (text.trim() !== '' || image !== null);
  const send = async () => {
    if (!canSend) return;
    setSending(true);
    setSendError(false);
    stick.current = true;
    try {
      const sent = await sendChatMessage({ topic, staff, body: text.trim() || undefined, image: image ?? undefined });
      setText('');
      setImage(null);
      // Not counted in lastId: a staff reply older than this message must still arrive on the next poll.
      if (!seen.current.has(sent.id)) {
        seen.current.add(sent.id);
        setMessages((cur) => [...cur, sent].sort((a, b) => a.id - b.id));
      }
    } catch {
      setSendError(true);
    } finally {
      setSending(false);
    }
  };

  const Icon = topic === 'doctor' ? DoctorIcon : TechnicianIcon;

  return (
    <View style={styles.flex}>
      <View style={[styles.threadHeader, desktop && styles.threadHeaderDesktop]}>
        {!desktop && <BackButton fallback="/account" />}
        <View style={styles.avatar}>
          <Icon size={24} />
        </View>
        <View style={styles.flex}>
          <Text style={styles.threadName}>{t(`chat.title_${topic}`)}</Text>
          <Text style={styles.threadHint} numberOfLines={1}>
            {assignee ? t('chat.assignedTo', { name: assignee }) : t(`chat.threadHint_${topic}`)}
          </Text>
        </View>
        <PressableScale style={styles.changeBtn} onPress={onChange} accessibilityRole="button">
          <Text style={styles.changeText}>{t('chat.change')}</Text>
        </PressableScale>
      </View>

      <ScrollView
        ref={(node) => {
          scroller.current = node;
        }}
        style={styles.flex}
        contentContainerStyle={[styles.list, (phase !== 'ready' || messages.length === 0) && styles.listCentered]}
        onScroll={onScroll}
        scrollEventThrottle={64}
        onContentSizeChange={() => stick.current && scroller.current?.scrollToEnd({ animated: phase === 'ready' && lastId.current > firstBatchMax })}
        keyboardShouldPersistTaps="handled">
        {phase === 'loading' ? (
          <BubbleSkeletons />
        ) : phase === 'error' ? (
          <FadeInUp style={styles.center}>
            <BlinkEmpty size={140} />
            <Text style={styles.stateText}>{t('chat.loadError')}</Text>
            <Button variant="secondary" label={t('common.retry')} onPress={() => {
                setPhase('loading');
                setAttempt((a) => a + 1);
              }} style={styles.cappedBtn} />
          </FadeInUp>
        ) : messages.length === 0 && !sending ? (
          <FadeInUp style={styles.center}>
            <ChatTyping size={120} />
            <Text style={styles.stateTitle}>{t('chat.emptyTitle')}</Text>
            <Text style={styles.stateText}>{t(`chat.emptyHint_${topic}`)}</Text>
            <Text style={styles.disclaimerCenter}>{t('chat.disclaimer')}</Text>
          </FadeInUp>
        ) : (
          <FadeInUp style={styles.bubbles}>
            {messages.map((m) => (
              <Bubble key={m.id} message={m} token={token} animate={m.id > firstBatchMax} />
            ))}
            {sending && (
              <FadeInUp distance={8} style={[styles.bubble, styles.mine, styles.sendingBubble]}>
                <ChatTyping size={32} />
                <Text style={styles.sendingText}>{t('chat.sending')}</Text>
              </FadeInUp>
            )}
          </FadeInUp>
        )}
      </ScrollView>

      {sendError && (
        <Text style={styles.error} accessibilityLiveRegion="polite" role="alert">
          {t('chat.error')}
        </Text>
      )}
      {image && (
        <FadeInUp distance={8} style={styles.preview}>
          <Image source={{ uri: image.uri }} style={styles.previewThumb} accessibilityLabel={t('chat.imageChosen')} />
          <Text style={[styles.flex, styles.threadHint]}>{t('chat.imageChosen')}</Text>
          <PressableScale style={styles.iconBtn} onPress={() => setImage(null)} accessibilityRole="button" accessibilityLabel={t('chat.removeImage')}>
            <CloseIcon size={18} />
          </PressableScale>
        </FadeInUp>
      )}
      <View style={[styles.composer, desktop && styles.composerDesktop]}>
        <PressableScale style={styles.iconBtn} onPress={pick} disabled={phase !== 'ready'} accessibilityRole="button" accessibilityLabel={t('chat.attach')}>
          <ChatAttachIcon size={22} />
        </PressableScale>
        <TextInput
          value={text}
          onChangeText={setText}
          placeholder={t('chat.placeholder')}
          placeholderTextColor={colors.muted}
          accessibilityLabel={t('chat.placeholder')}
          multiline
          numberOfLines={1}
          maxLength={2000}
          editable={phase === 'ready'}
          style={styles.input}
        />
        <PressableScale
          style={[styles.sendBtn, !canSend && styles.sendOff]}
          onPress={send}
          disabled={!canSend}
          accessibilityRole="button"
          accessibilityLabel={t('chat.send')}
          accessibilityState={{ disabled: !canSend, busy: sending }}>
          <ChatSendIcon size={22} color={colors.background} />
        </PressableScale>
      </View>
    </View>
  );
}

function Bubble({ message: m, token, animate }: { message: ChatMessage; token: string | null; animate: boolean }) {
  const { t } = useTranslation();
  const mine = m.from === 'customer';
  const body = (
    <View style={[styles.bubble, mine ? styles.mine : styles.theirs]}>
      {!mine && <Text style={styles.who}>{t('chat.team')}</Text>}
      {m.has_image ? <ChatImage id={m.id} token={token} /> : null}
      {m.body ? <Text style={[styles.body, mine && styles.bodyMine]}>{m.body}</Text> : null}
      <Text style={[styles.time, mine && styles.timeMine]}>{timeOf(m.created_at)}</Text>
    </View>
  );
  return animate ? (
    <FadeInUp distance={10} axis="y" fromScale={0.96} style={mine ? styles.alignMine : styles.alignTheirs}>
      {body}
    </FadeInUp>
  ) : (
    <View style={mine ? styles.alignMine : styles.alignTheirs}>{body}</View>
  );
}

/** Chat photos live behind auth. Native sends the header with the image request; the web can't, so it fetches a blob URL. */
function ChatImage({ id, token }: { id: number; token: string | null }) {
  const { t } = useTranslation();
  const [src, setSrc] = useState<string | null>(Platform.OS === 'web' ? null : chatImageUrl(id));
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (Platform.OS !== 'web' || !token) return;
    let url: string | null = null;
    let current = true;
    fetch(chatImageUrl(id), { headers: { Authorization: `Bearer ${token}` } })
      .then((res) => (res.ok ? res.blob() : Promise.reject(new Error(String(res.status)))))
      .then((blob) => {
        url = URL.createObjectURL(blob);
        if (current) setSrc(url);
        else URL.revokeObjectURL(url);
      })
      .catch(() => current && setFailed(true));
    return () => {
      current = false;
      if (url) URL.revokeObjectURL(url);
    };
  }, [id, token]);

  if (failed) {
    return (
      <View style={[styles.photo, styles.photoFallback]}>
        <ChatAttachIcon size={28} />
        <Text style={styles.threadHint}>{t('chat.imageSent')}</Text>
      </View>
    );
  }
  if (!src) return <Skeleton style={styles.photo} />;
  return (
    <Image
      source={Platform.OS === 'web' ? { uri: src } : { uri: src, headers: { Authorization: `Bearer ${token}` } }}
      style={styles.photo}
      resizeMode="cover"
      onError={() => setFailed(true)}
      accessibilityLabel={t('chat.imageSent')}
    />
  );
}

/** Loading placeholder shaped like a conversation. */
function BubbleSkeletons() {
  const { t } = useTranslation();
  const rows = [
    { mine: false, w: 220 },
    { mine: true, w: 160 },
    { mine: false, w: 260 },
    { mine: true, w: 200 },
  ];
  return (
    <View style={styles.bubbles} accessibilityLabel={t('animations.loading')} accessible>
      {rows.map((r, i) => (
        <FadeInUp key={i} delay={stagger(i, 70)} style={r.mine ? styles.alignMine : styles.alignTheirs}>
          <Skeleton style={{ width: r.w, height: 52, borderRadius: 18 }} />
        </FadeInUp>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  page: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', paddingHorizontal: 16 },
  phonePage: { paddingHorizontal: 16 },
  desktopPage: { paddingHorizontal: 24, paddingBottom: 24 },
  desktopRow: { flexDirection: 'row', gap: 20, alignItems: 'stretch' },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 10, paddingVertical: 24, paddingHorizontal: 16 },
  stateTitle: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  stateText: { fontSize: 14, lineHeight: 24, color: colors.muted, textAlign: 'center', maxWidth: 360 },
  cappedBtn: { alignSelf: 'center', minWidth: 200, maxWidth: 360, marginTop: 6 },
  // Desktop side list of the two threads.
  sideList: { width: 300, gap: 10 },
  threadCard: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  threadCardOn: { borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.08)' },
  threadTitle: { fontSize: 16, fontWeight: '600', color: colors.navy },
  disclaimer: { fontSize: 12, lineHeight: 20, color: colors.muted, marginTop: 6 },
  disclaimerCenter: { fontSize: 12, lineHeight: 20, color: colors.muted, textAlign: 'center', maxWidth: 360, marginTop: 4 },
  pane: { maxWidth: 760, borderRadius: 20, borderWidth: 1, borderColor: colors.border, overflow: 'hidden', backgroundColor: colors.background },
  // Thread
  threadHeader: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12 },
  threadHeaderDesktop: { paddingHorizontal: 18, borderBottomWidth: 1, borderBottomColor: colors.border, backgroundColor: colors.surface },
  avatar: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: colors.border },
  avatarOn: { borderColor: colors.teal, backgroundColor: colors.background },
  threadName: { fontSize: 17, fontWeight: '700', color: colors.navy },
  threadHint: { fontSize: 13, color: colors.muted },
  pickList: { flexGrow: 1, gap: 10, padding: 12 },
  changeBtn: { paddingVertical: 8, paddingHorizontal: 12, borderRadius: 10, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  changeText: { fontSize: 13, fontWeight: '500', color: colors.navy },
  list: { flexGrow: 1, paddingVertical: 12, paddingHorizontal: 4 },
  listCentered: { justifyContent: 'center' },
  bubbles: { gap: 10, paddingHorizontal: 8 },
  alignMine: { alignSelf: 'flex-start', maxWidth: '82%' },
  alignTheirs: { alignSelf: 'flex-end', maxWidth: '82%' },
  bubble: { gap: 4, paddingVertical: 10, paddingHorizontal: 14, borderRadius: 18 },
  // Start side (right in RTL) = the customer, navy; the team answers from the end side on the surface tone.
  mine: { backgroundColor: colors.navy, borderTopStartRadius: 6 },
  theirs: { backgroundColor: colors.surface, borderTopEndRadius: 6 },
  sendingBubble: { alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 8, opacity: 0.85 },
  sendingText: { fontSize: 13, color: colors.background },
  who: { fontSize: 12, fontWeight: '500', color: colors.teal },
  body: { fontSize: 15, lineHeight: 24, color: colors.foreground },
  bodyMine: { color: colors.background },
  time: { fontSize: 11, color: colors.muted, writingDirection: 'ltr', alignSelf: 'flex-end' },
  timeMine: { color: 'rgba(255,255,255,0.7)' },
  photo: { width: 220, height: 220, borderRadius: 12, backgroundColor: colors.border },
  photoFallback: { alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: colors.surface, height: 120 },
  error: { fontSize: 13, color: colors.danger, paddingHorizontal: 16, paddingBottom: 4, textAlign: 'center' },
  preview: { flexDirection: 'row', alignItems: 'center', gap: 10, marginHorizontal: 12, marginBottom: 6, padding: 8, borderRadius: 14, backgroundColor: colors.surface },
  previewThumb: { width: 44, height: 44, borderRadius: 10, backgroundColor: colors.border },
  composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, paddingVertical: 10, borderTopWidth: 1, borderTopColor: colors.border, backgroundColor: colors.background },
  composerDesktop: { paddingHorizontal: 14 },
  iconBtn: { width: 44, height: 44, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  input: {
    flex: 1,
    minHeight: 44,
    maxHeight: 120,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: 14,
    paddingTop: 11,
    paddingBottom: 11,
    fontSize: 15,
    fontFamily: FONT_FAMILY.regular,
    color: colors.foreground,
    textAlign: 'auto',
  },
  sendBtn: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.navy, alignItems: 'center', justifyContent: 'center' },
  sendOff: { opacity: 0.4 },
});
