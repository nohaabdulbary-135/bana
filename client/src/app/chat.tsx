import * as ImagePicker from 'expo-image-picker';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Image, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Field from '@/components/Field';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { chatImageUrl, getChat, sendChatMessage, type ChatMessage, type ChatTopic } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

const POLL_MS = 5000;

/** The customer's single thread with the team. New messages arrive by polling while this screen is focused. */
export default function ChatScreen() {
  const { t } = useTranslation();
  const { status, token } = useAuth();
  const params = useLocalSearchParams<{ with?: string }>();
  const topic: ChatTopic = params.with === 'doctor' ? 'doctor' : 'technician';
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [assignee, setAssignee] = useState<string | null>(null);
  const [text, setText] = useState('');
  const [image, setImage] = useState<{ uri: string; name: string; type: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const lastId = useRef(0);
  // Only the scroll method is needed; a callback ref keeps this independent of RN's internal instance type.
  const scroller = useRef<{ scrollToEnd: (options?: { animated?: boolean }) => void } | null>(null);

  const refresh = useCallback(async (full = false) => {
    try {
      const res = await getChat(topic, full ? undefined : lastId.current || undefined);
      setAssignee(res.meta.assignee);
      if (full) setMessages(res.data);
      else if (res.data.length) setMessages((cur) => [...cur, ...res.data.filter((m) => !cur.some((c) => c.id === m.id))]);
      lastId.current = Math.max(lastId.current, ...res.data.map((m) => m.id));
      if (res.data.length) setTimeout(() => scroller.current?.scrollToEnd({ animated: true }), 50);
    } catch {
      // Polling failures are silent; the next tick retries.
    }
  }, [topic]);

  useFocusEffect(
    useCallback(() => {
      if (status !== 'signedIn') return;
      lastId.current = 0;
      setMessages([]);
      void refresh(true);
      const timer = setInterval(() => void refresh(), POLL_MS);
      return () => clearInterval(timer);
    }, [status, refresh]),
  );

  const pick = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 });
    const asset = res.canceled ? null : res.assets[0];
    if (asset) setImage({ uri: asset.uri, name: asset.fileName ?? 'photo.jpg', type: asset.mimeType ?? 'image/jpeg' });
  };

  const send = async () => {
    if (!text.trim() && !image) return;
    setBusy(true);
    setError(null);
    try {
      await sendChatMessage({ topic, body: text.trim() || undefined, image: image ?? undefined });
      setText('');
      setImage(null);
      await refresh();
    } catch {
      setError(t('chat.error'));
    } finally {
      setBusy(false);
    }
  };

  if (status === 'signedOut') {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={styles.column}>
          <BackButton fallback="/account" />
          <Text style={styles.muted}>{t('chat.loginNeeded')}</Text>
          <Button label={t('checkout.login')} onPress={() => router.replace('/account')} />
        </View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <View style={[styles.column, styles.flex]}>
          <BackButton fallback="/account" />
          <Text style={styles.title}>{t(`chat.title_${topic}`)}</Text>
          <Text style={styles.muted}>{assignee ? t('chat.assignedTo', { name: assignee }) : t(`chat.intro_${topic}`)}</Text>
          <ScrollView ref={(node) => { scroller.current = node; }} style={styles.flex} contentContainerStyle={styles.list}>
            {messages.length === 0 ? <Text style={styles.muted}>{t('chat.empty')}</Text> : null}
            {messages.map((m) => (
              <View key={m.id} style={[styles.bubble, m.from === 'customer' ? styles.mine : styles.theirs]}>
                <Text style={styles.who}>{m.from === 'customer' ? t('chat.you') : t('chat.team')}</Text>
                {m.body ? <Text style={styles.body}>{m.body}</Text> : null}
                {m.has_image ? (
                  Platform.OS === 'web' ? (
                    <Text style={styles.muted}>{t('chat.imageSent')}</Text>
                  ) : (
                    <Image source={{ uri: chatImageUrl(m.id), headers: { Authorization: `Bearer ${token}` } }} style={styles.photo} resizeMode="cover" accessibilityLabel={t('chat.imageSent')} />
                  )
                ) : null}
              </View>
            ))}
          </ScrollView>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          {image ? <Text style={styles.muted}>{t('chat.imageChosen')}</Text> : null}
          <Field label={t('chat.placeholder')} value={text} onChangeText={setText} multiline maxLength={2000} />
          <View style={styles.row}>
            <Button variant="secondary" label={image ? t('chat.removeImage') : t('chat.attach')} onPress={image ? () => setImage(null) : pick} style={styles.flex} />
            <Button label={t('chat.send')} onPress={send} disabled={busy || (!text.trim() && !image)} style={styles.flex} />
          </View>
        </View>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center', padding: 20, gap: 10 },
  list: { gap: 8, paddingVertical: 8 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  row: { flexDirection: 'row', gap: 8 },
  bubble: { maxWidth: '85%', gap: 4, padding: 10, borderRadius: 12 },
  mine: { alignSelf: 'flex-start', backgroundColor: 'rgba(75,195,198,0.18)' },
  theirs: { alignSelf: 'flex-end', backgroundColor: colors.surface },
  who: { fontSize: 12, color: colors.muted },
  body: { fontSize: 15, color: colors.foreground, textAlign: 'auto' },
  photo: { width: 200, height: 200, borderRadius: 8, backgroundColor: colors.border },
});
