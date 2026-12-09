import { router, usePathname, type Href } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Platform, Pressable, StyleSheet, View, type ViewStyle } from 'react-native';
import Text from '@/components/Text';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Svg, { Path } from 'react-native-svg';

import { introDelay } from '@/components/BrandIntro';
import { FadeInUp, useAnimValue, useReducedMotion } from '@/components/motion';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { insetEnd, insetStart } from '@/lib/rtl';
import { colors } from '@/theme/colors';

import BotMascot, { type BotAction } from './BotMascot';


const PROMPTS = ['prescription', 'track', 'browse', 'technician', 'doctor'] as const;
const FIRST_PROMPT_MS = 2500;
const PROMPT_EVERY_MS = 8000;
const BUBBLE_MS = 5000; // a prompt hides itself; it never waits on the customer to close it
const TAB_BAR_HEIGHT = 72; // matches TabBar's bottom bar
const BOT_SIZE = { phone: 48, desktop: 64 };
const PHONE_GAP = 12; // between the tab bar and the bot

/** Bottom padding a phone tab screen's scroll content needs so its last row can scroll clear of the bot. */
export const BOT_CLEARANCE = PHONE_GAP + BOT_SIZE.phone * 1.1 + 24;

// Task screens: the customer is filling something in or talking to the team, so the bot steps aside.
const TASK_SCREENS = [/^\/checkout/, /^\/chat/, /^\/prescriptions/, /^\/addresses/, /^\/notifications/, /^\/product\/[^/]+\/lenses/];
const useNative = Platform.OS !== 'web';

const CHIPS: { key: 'prescription' | 'track' | 'technician' | 'doctor' | 'browse'; href: Href }[] = [
  { key: 'prescription', href: { pathname: '/prescriptions', params: { new: '1' } } },
  { key: 'track', href: '/orders' },
  { key: 'technician', href: { pathname: '/chat', params: { with: 'technician' } } },
  { key: 'doctor', href: { pathname: '/chat', params: { with: 'doctor' } } },
  { key: 'browse', href: '/store' },
];

type Chip = (typeof CHIPS)[number];

/**
 * Floating guided assistant (scripted, not AI): greets the customer, rotates friendly
 * prompts in a speech bubble, and opens a panel of quick replies that navigate.
 */
export default function BotAssistant() {
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const desktop = useBreakpoint() === 'desktop';
  const reduced = useReducedMotion();
  const pathname = usePathname();
  const hidden = TASK_SCREENS.some((r) => r.test(pathname));
  // Prompt bubbles only on home: on store, cart and account they would sit over cards and rows.
  const canPrompt = pathname === '/';
  const botSize = desktop ? BOT_SIZE.desktop : BOT_SIZE.phone;

  const [prompt, setPrompt] = useState<(typeof PROMPTS)[number] | null>(null);
  const [action, setAction] = useState<BotAction>('idle');
  const [open, setOpen] = useState(false);
  const [picked, setPicked] = useState<Chip | null>(null);
  const shown = useRef(0);
  const dismissed = useRef(false);
  // The bot enters only after the home screen's own entrance, so it never shows up before the page.
  const [ready, setReady] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => setReady(true), introDelay() + 900);
    return () => clearTimeout(timer);
  }, []);

  // Show the next prompt once the last one is gone; stop after one pass so the bot doesn't nag.
  useEffect(() => {
    if (!ready || open || !canPrompt || prompt || dismissed.current || shown.current >= PROMPTS.length) return;
    const timer = setTimeout(
      () => {
        setPrompt(PROMPTS[shown.current]);
        shown.current += 1;
        setAction('wave');
      },
      shown.current === 0 ? FIRST_PROMPT_MS : PROMPT_EVERY_MS,
    );
    return () => clearTimeout(timer);
  }, [ready, open, prompt, canPrompt]);

  // After waving, keep talking while the bubble is up; go quiet when it's gone.
  useEffect(() => {
    if (action !== 'wave') return;
    const timer = setTimeout(() => setAction(prompt || open ? 'talk' : 'idle'), 1600);
    return () => clearTimeout(timer);
  }, [action, prompt, open]);

  // Each prompt hides itself after a few seconds, or at once when the customer leaves home.
  useEffect(() => {
    if (!prompt || !canPrompt) return;
    const timer = setTimeout(() => {
      setPrompt(null);
      setAction('idle');
    }, BUBBLE_MS);
    return () => clearTimeout(timer);
  }, [prompt, canPrompt]);

  const dismissBubble = () => {
    dismissed.current = true;
    setPrompt(null);
    setAction('idle');
  };

  const openPanel = () => {
    setPrompt(null);
    setPicked(null);
    setOpen(true);
    setAction('wave');
  };

  const closePanel = useCallback(() => {
    setOpen(false);
    setAction('idle');
  }, []);

  const pick = (chip: Chip) => {
    setPicked(chip);
    setAction('talk');
    setTimeout(() => {
      closePanel();
      router.push(chip.href);
    }, 1100);
  };

  // Always on the reading-start side (right in RTL), on web and native alike.
  const anchor = desktop
    ? { bottom: 24, ...insetStart(24) }
    : { bottom: TAB_BAR_HEIGHT + insets.bottom + PHONE_GAP, ...insetStart(16) };

  if (!ready || hidden) return null;

  return (
    <View style={StyleSheet.absoluteFill} pointerEvents="box-none">
      {open && (
        <Panel desktop={desktop} reduced={reduced} anchor={anchor} onClose={closePanel}>
          <View style={styles.panelHeader}>
            <BotMascot size={56} action={action === 'idle' ? 'talk' : action} />
            <View style={styles.headerText}>
              <Text style={styles.botName}>{t('bot.name')}</Text>
              <Text style={styles.botRole}>{t('bot.role')}</Text>
            </View>
            <IconButton label={t('bot.close')} onPress={closePanel} />
          </View>

          <Message text={t('bot.greeting')} />
          {picked ? (
            <>
              <Message text={t(`bot.chips.${picked.key}`)} fromUser />
              <Message text={t(`bot.replies.${picked.key}`)} />
            </>
          ) : (
            <>
              <Message text={t('bot.ask')} />
              <View style={styles.chips}>
                {CHIPS.map((chip) => (
                  <Pressable
                    key={chip.key}
                    onPress={() => pick(chip)}
                    accessibilityRole="button"
                    style={({ pressed }) => [styles.chip, pressed && styles.chipPressed]}>
                    <Text style={styles.chipText}>{t(`bot.chips.${chip.key}`)}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          )}
          <Text style={styles.note}>{t('bot.note')}</Text>
        </Panel>
      )}

      {!open && (
        <View style={[styles.anchor, anchor]} pointerEvents="box-none">
          {prompt && canPrompt && (
            <Bubble key={prompt} text={t(`bot.prompts.${prompt}`)} reduced={reduced} onDismiss={dismissBubble} dismissLabel={t('bot.dismiss')} onPress={openPanel} bottom={botSize * 1.1 + 8} />
          )}
          <FadeInUp fromScale={0.5} distance={12}>
            <Pressable onPress={openPanel} accessibilityRole="button" accessibilityLabel={t('bot.a11yOpen')} style={styles.botButton}>
              <BotMascot size={botSize} action={action} />
            </Pressable>
          </FadeInUp>
        </View>
      )}
    </View>
  );
}

/** Speech bubble above the bot; pops in with a small spring. */
function Bubble({ text, reduced, onDismiss, dismissLabel, onPress, bottom }: { text: string; reduced: boolean; onDismiss: () => void; dismissLabel: string; onPress: () => void; bottom: number }) {
  const pop = useAnimValue(reduced ? 1 : 0);

  useEffect(() => {
    if (reduced) return;
    Animated.spring(pop, { toValue: 1, friction: 6, tension: 120, useNativeDriver: useNative }).start();
  }, [pop, reduced]);

  return (
    <Animated.View
      accessibilityLiveRegion="polite"
      style={[
        styles.bubble,
        {
          bottom,
          opacity: pop,
          transform: [
            { translateY: pop.interpolate({ inputRange: [0, 1], outputRange: [10, 0] }) },
            { scale: pop.interpolate({ inputRange: [0, 1], outputRange: [0.85, 1] }) },
          ],
        },
      ]}>
      <Pressable onPress={onPress}>
        <Text style={styles.bubbleText}>{text}</Text>
      </Pressable>
      <IconButton label={dismissLabel} onPress={onDismiss} small style={styles.bubbleClose} />
      <View style={styles.tail} />
    </Animated.View>
  );
}

/** Bottom sheet on phone/tablet, popover card on desktop. */
function Panel({ desktop, reduced, anchor, onClose, children }: { desktop: boolean; reduced: boolean; anchor: ViewStyle; onClose: () => void; children: React.ReactNode }) {
  const enter = useAnimValue(reduced ? 1 : 0);

  useEffect(() => {
    if (reduced) return;
    Animated.timing(enter, { toValue: 1, duration: 320, easing: Easing.out(Easing.cubic), useNativeDriver: useNative }).start();
  }, [enter, reduced]);

  const motion = desktop
    ? { opacity: enter, transform: [{ scale: enter.interpolate({ inputRange: [0, 1], outputRange: [0.9, 1] }) }] }
    : { transform: [{ translateY: enter.interpolate({ inputRange: [0, 1], outputRange: [400, 0] }) }] };

  return (
    <View style={StyleSheet.absoluteFill}>
      <Pressable style={styles.backdrop} onPress={onClose} accessibilityElementsHidden importantForAccessibility="no-hide-descendants" />
      <Animated.View accessibilityViewIsModal style={[desktop ? [styles.popover, anchor] : styles.sheet, motion]}>
        {children}
      </Animated.View>
    </View>
  );
}

function Message({ text, fromUser }: { text: string; fromUser?: boolean }) {
  return (
    <View style={[styles.msg, fromUser ? styles.msgUser : styles.msgBot]}>
      <Text style={[styles.msgText, fromUser && styles.msgTextUser]}>{text}</Text>
    </View>
  );
}

/** Our own two-tone close mark (navy stroke + teal stroke). */
function IconButton({ label, onPress, small, style }: { label: string; onPress: () => void; small?: boolean; style?: ViewStyle }) {
  const size = small ? 14 : 18;
  return (
    <Pressable onPress={onPress} accessibilityRole="button" accessibilityLabel={label} hitSlop={10} style={style ?? styles.close}>
      <Svg width={size} height={size} viewBox="0 0 24 24">
        <Path d="M6 6 L18 18" stroke={colors.navy} strokeWidth={2.4} strokeLinecap="round" />
        <Path d="M18 6 L6 18" stroke={colors.teal} strokeWidth={2.4} strokeLinecap="round" />
      </Svg>
    </Pressable>
  );
}

const shadow = Platform.select({
  web: { boxShadow: '0 6px 20px rgba(31,58,107,0.14)' },
  default: { shadowColor: colors.navy, shadowOpacity: 0.14, shadowRadius: 12, shadowOffset: { width: 0, height: 6 }, elevation: 6 },
});

// Room for the × on the reading-end side (web resolves start/end physically, like lib/rtl.ts).
const bubbleSidePadding = Platform.OS === 'web' ? { paddingRight: 14, paddingLeft: 32 } : { paddingStart: 14, paddingEnd: 32 };

const styles = StyleSheet.create({
  anchor: { position: 'absolute' },
  botButton: {},
  // Absolute above the bot so its width never shifts the bot (flex alignment flips with page direction on web).
  bubble: { position: 'absolute', ...insetStart(0), width: 220, backgroundColor: colors.background, borderRadius: 16, borderWidth: 1, borderColor: colors.border, paddingVertical: 10, ...bubbleSidePadding, ...shadow },
  // Pinned to the bubble's reading-end top corner, whatever the message length.
  bubbleClose: { position: 'absolute', top: 6, ...insetEnd(6), padding: 4 },
  bubbleText: { fontSize: 14, lineHeight: 22, color: colors.navy, fontWeight: '500', textAlign: 'right' },
  tail: { position: 'absolute', bottom: -6, ...insetStart(26), width: 12, height: 12, backgroundColor: colors.background, borderEndWidth: 1, borderBottomWidth: 1, borderColor: colors.border, transform: [{ rotate: '45deg' }] },
  close: { padding: 4 },
  backdrop: { position: 'absolute', top: 0, bottom: 0, start: 0, end: 0, backgroundColor: 'rgba(31,58,107,0.18)' },
  sheet: { position: 'absolute', start: 0, end: 0, bottom: 0, backgroundColor: colors.background, borderTopStartRadius: 24, borderTopEndRadius: 24, padding: 20, paddingBottom: 32, gap: 10, ...shadow },
  popover: { position: 'absolute', width: 360, backgroundColor: colors.background, borderRadius: 20, padding: 18, gap: 10, ...shadow },
  panelHeader: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 4 },
  headerText: { flex: 1 },
  botName: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'right' },
  botRole: { fontSize: 12, color: colors.muted, textAlign: 'right' },
  msg: { maxWidth: '88%', borderRadius: 16, paddingVertical: 10, paddingHorizontal: 14 },
  msgBot: { alignSelf: 'flex-start', backgroundColor: colors.surface, borderTopStartRadius: 4 },
  msgUser: { alignSelf: 'flex-end', backgroundColor: colors.navy, borderTopEndRadius: 4 },
  msgText: { fontSize: 14, lineHeight: 22, color: colors.foreground, textAlign: 'right' },
  msgTextUser: { color: '#FFFFFF' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 2 },
  chip: { borderWidth: 1, borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.12)', borderRadius: 999, paddingVertical: 8, paddingHorizontal: 14 },
  chipPressed: { backgroundColor: 'rgba(75,195,198,0.28)' },
  chipText: { fontSize: 14, fontWeight: '500', color: colors.navy },
  note: { fontSize: 11, color: colors.muted, textAlign: 'right', marginTop: 4 },
});
