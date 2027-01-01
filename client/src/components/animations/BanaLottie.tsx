import { useEffect, useRef, useState, type ComponentRef, type ReactNode } from 'react';
import { AccessibilityInfo, View } from 'react-native';

import { HeartIcon } from '@/components/icons';

import LottieView, { usePlayerReady } from './LottiePlayer';

// Our own Lottie JSON (generated, brand colors only). `loopFrom` keeps a one-time intro, then loops the rest.
const animations = {
  glassesLoader: {
    source: require('../../../assets/lottie/glasses-loader.json'),
    loop: true,
    ratio: 2,
  },
  heroGlasses: {
    source: require('../../../assets/lottie/hero-glasses.json'),
    loop: false,
    loopFrom: 40,
    ratio: 2,
  },
  blinkEmpty: {
    source: require('../../../assets/lottie/blink-empty.json'),
    loop: true,
    ratio: 1.5,
  },
  brandMark: {
    source: require('../../../assets/lottie/brand-mark.json'),
    loop: false,
    ratio: 640 / 440,
  },
  heartPop: {
    source: require('../../../assets/lottie/heart-pop.json'),
    loop: false,
    ratio: 1,
  },
  bannerSparkles: {
    source: require('../../../assets/lottie/banner-sparkles.json'),
    loop: true,
    ratio: 1.6,
  },
  scanPrescription: {
    source: require('../../../assets/lottie/scan-prescription.json'),
    loop: true,
    ratio: 1,
  },
  chatTyping: {
    source: require('../../../assets/lottie/chat-typing.json'),
    loop: true,
    ratio: 1,
  },
  truckDrive: {
    source: require('../../../assets/lottie/truck-drive.json'),
    loop: true,
    ratio: 1,
  },
  comingSoon: {
    source: require('../../../assets/lottie/coming-soon.json'),
    loop: true,
    ratio: 1.2,
  },
  tabHome: { source: require('../../../assets/lottie/tab-home.json'), loop: false, ratio: 1 },
  tabStore: { source: require('../../../assets/lottie/tab-store.json'), loop: false, ratio: 1 },
  tabCart: { source: require('../../../assets/lottie/tab-cart.json'), loop: false, ratio: 1 },
  tabOrders: { source: require('../../../assets/lottie/tab-orders.json'), loop: false, ratio: 1 },
  tabAccount: { source: require('../../../assets/lottie/tab-account.json'), loop: false, ratio: 1 },
  cartSuccess: { source: require('../../../assets/lottie/cart-success.json'), loop: false, ratio: 1 },
  eyeRx: { source: require('../../../assets/lottie/eye-rx.json'), loop: true, ratio: 96 / 80 },
  lensLayers: { source: require('../../../assets/lottie/lens-layers.json'), loop: true, ratio: 1.5 },
  bellRing: { source: require('../../../assets/lottie/bell-ring.json'), loop: true, ratio: 1 },
} as const;

type Name = keyof typeof animations;

type Props = {
  source: Name;
  /** Width in px (height follows the animation's ratio), or an explicit box. */
  size?: number | { width: number; height: number };
  loop?: boolean;
  autoPlay?: boolean;
  /** Playback speed; 100 effectively jumps to the last frame. */
  speed?: number;
  accessibilityLabel?: string;
};

export function BanaLottie({ source, size = 120, loop, autoPlay = true, speed = 1, accessibilityLabel }: Props) {
  const animation = animations[source];
  const ref = useRef<ComponentRef<typeof LottieView>>(null);
  const [reduceMotion, setReduceMotion] = useState(false);

  useEffect(() => {
    AccessibilityInfo.isReduceMotionEnabled()
      .then(setReduceMotion)
      .catch(() => {});
    const sub = AccessibilityInfo.addEventListener('reduceMotionChanged', setReduceMotion);
    return () => sub.remove();
  }, []);

  const style = typeof size === 'number' ? { width: size, height: size / animation.ratio } : size;
  const loopFrom = 'loopFrom' in animation ? animation.loopFrom : undefined;
  const totalFrames = animation.source.op as number;

  return (
    <View
      style={style}
      accessible={Boolean(accessibilityLabel)}
      accessibilityLabel={accessibilityLabel}
      accessibilityRole={accessibilityLabel ? 'image' : undefined}
      importantForAccessibility={accessibilityLabel ? 'yes' : 'no-hide-descendants'}>
      <LottieView
        ref={ref}
        source={animation.source}
        style={style}
        autoPlay={autoPlay}
        // Reduced motion: jump straight to the final (fully drawn) frame and stop.
        loop={reduceMotion ? false : (loop ?? animation.loop)}
        speed={reduceMotion ? 100 : speed}
        onAnimationFinish={(cancelled) => {
          if (!cancelled && !reduceMotion && loopFrom !== undefined) {
            ref.current?.play(loopFrom, totalFrames);
          }
        }}
      />
    </View>
  );
}

type ShortcutProps = Omit<Props, 'source'>;

export const GlassesLoader = (props: ShortcutProps) => <BanaLottie source="glassesLoader" {...props} />;
export const HeroGlasses = (props: ShortcutProps) => <BanaLottie source="heroGlasses" {...props} />;
export const BlinkEmpty = (props: ShortcutProps) => <BanaLottie source="blinkEmpty" {...props} />;
export const BrandMarkIntro = (props: ShortcutProps) => <BanaLottie source="brandMark" {...props} />;

/**
 * Favorite toggle. Remounts per state because the web player can't seek without playing:
 * off = the outline icon, toggled on = play once and hold, already on at mount = jump to the filled frame.
 */
export function HeartPop({ active, size = 28 }: { active: boolean; size?: number }) {
  const ready = usePlayerReady();
  const mounted = useRef(false);
  const [mode, setMode] = useState<'off' | 'play' | 'on'>(active ? 'on' : 'off');

  useEffect(() => {
    if (!mounted.current) {
      mounted.current = true;
      return;
    }
    setMode(active ? 'play' : 'off');
  }, [active]);

  // Off is our own icon: on phones a player that is not playing can keep showing the filled heart.
  if (!ready || mode === 'off') return <HeartIcon size={size} />;
  return (
    <BanaLottie key={mode} source="heartPop" size={size} autoPlay speed={mode === 'on' ? 100 : 1} />
  );
}

const tabAnimations: Record<string, Name> = { index: 'tabHome', store: 'tabStore', cart: 'tabCart', orders: 'tabOrders', account: 'tabAccount' };

/**
 * Tab bar icon: plays its activation animation once each time the tab becomes active.
 * First and last frames are the resting icon, so idle = frame 0 (dimmed when inactive).
 * Remounts per activation because the web player can't seek without playing.
 * Playback starts a beat after activation: the tab switch itself can block the main thread, and the
 * time-based player would otherwise skip straight to the end (seen as "only animates the 2nd time").
 */
export function TabLottie({ route, focused, size = 28, fallback }: { route: string; focused: boolean; size?: number; fallback: ReactNode }) {
  const [plays, setPlays] = useState(0);
  const ready = usePlayerReady();

  useEffect(() => {
    if (!focused) return;
    const timer = setTimeout(() => setPlays((n) => n + 1), 120);
    return () => clearTimeout(timer);
  }, [focused]);

  const source = tabAnimations[route];
  if (!source || !ready) return fallback;
  return (
    <View style={{ opacity: focused ? 1 : 0.55 }}>
      <BanaLottie key={plays} source={source} size={size} autoPlay={plays > 0 && focused} />
    </View>
  );
}

export function BannerSparkles({ width, height }: { width: number; height: number }) {
  return (
    <View pointerEvents="none" style={{ width, height }}>
      <BanaLottie source="bannerSparkles" size={{ width, height }} />
    </View>
  );
}

type IconAnimationProps = { size?: number };

export const ScanPrescription = ({ size = 28 }: IconAnimationProps) => <BanaLottie source="scanPrescription" size={size} />;
export const ChatTyping = ({ size = 28 }: IconAnimationProps) => <BanaLottie source="chatTyping" size={size} />;
export const TruckDrive = ({ size = 28 }: IconAnimationProps) => <BanaLottie source="truckDrive" size={size} />;
export const ComingSoonAnim = ({ size = 200 }: IconAnimationProps) => <BanaLottie source="comingSoon" size={size} />;
export const CartSuccess = ({ size = 140 }: IconAnimationProps) => <BanaLottie source="cartSuccess" size={size} />;
export const EyeRx = ({ size = 72 }: IconAnimationProps) => <BanaLottie source="eyeRx" size={size} />;
export const LensLayers = ({ size = 72 }: IconAnimationProps) => <BanaLottie source="lensLayers" size={size} />;
export const BellRing = ({ size = 120 }: IconAnimationProps) => <BanaLottie source="bellRing" size={size} />;
