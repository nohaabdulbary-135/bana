import LottieView from 'lottie-react-native';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, View } from 'react-native';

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
} as const;

type Name = keyof typeof animations;

type Props = {
  source: Name;
  /** Width in px (height follows the animation's ratio), or an explicit box. */
  size?: number | { width: number; height: number };
  loop?: boolean;
  autoPlay?: boolean;
  accessibilityLabel?: string;
};

export function BanaLottie({ source, size = 120, loop, autoPlay = true, accessibilityLabel }: Props) {
  const animation = animations[source];
  const ref = useRef<LottieView>(null);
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
        speed={reduceMotion ? 100 : 1}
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
