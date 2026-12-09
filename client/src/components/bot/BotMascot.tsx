import { useEffect } from 'react';
import { Animated, Easing, Platform, StyleSheet, View } from 'react-native';
import Svg, { Circle, Path, Rect } from 'react-native-svg';

import { useAnimValue, useReducedMotion } from '@/components/motion';
import { colors } from '@/theme/colors';

export type BotAction = 'idle' | 'wave' | 'talk';

type Props = {
  size?: number;
  action?: BotAction;
};

// All layers share one 100x110 grid so parts line up; pivots below are % of that grid.
const VIEW = '0 0 100 110';
const RATIO = 1.1;
const useNative = Platform.OS !== 'web';
const SW = 3; // outline stroke width in grid units

/**
 * bana's assistant: a friendly robot drawn in separate SVG layers (body, arms, head, eyes,
 * mouth, antenna glow) so each part moves on its own pivot. Company colors only.
 */
export default function BotMascot({ size = 64, action = 'idle' }: Props) {
  const reduced = useReducedMotion();
  const bob = useAnimValue(0);
  const headTilt = useAnimValue(0);
  const blink = useAnimValue(1);
  const glow = useAnimValue(1);
  const mouth = useAnimValue(1);
  const wave = useAnimValue(0);

  // Idle life: float, look around, antenna glow, random blinks.
  useEffect(() => {
    if (reduced) return;
    const loops = [
      Animated.loop(
        Animated.sequence([
          Animated.timing(bob, { toValue: 1, duration: 1200, easing: Easing.inOut(Easing.sin), useNativeDriver: useNative }),
          Animated.timing(bob, { toValue: 0, duration: 1200, easing: Easing.inOut(Easing.sin), useNativeDriver: useNative }),
        ]),
      ),
      Animated.loop(
        Animated.sequence([
          Animated.delay(2600),
          Animated.timing(headTilt, { toValue: 1, duration: 420, easing: Easing.out(Easing.quad), useNativeDriver: useNative }),
          Animated.delay(900),
          Animated.timing(headTilt, { toValue: -1, duration: 520, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative }),
          Animated.delay(700),
          Animated.timing(headTilt, { toValue: 0, duration: 380, easing: Easing.out(Easing.quad), useNativeDriver: useNative }),
        ]),
      ),
      Animated.loop(
        Animated.sequence([
          Animated.timing(glow, { toValue: 0.35, duration: 700, useNativeDriver: useNative }),
          Animated.timing(glow, { toValue: 1, duration: 700, useNativeDriver: useNative }),
        ]),
      ),
    ];
    loops.forEach((loop) => loop.start());

    let timer: ReturnType<typeof setTimeout>;
    const scheduleBlink = () => {
      timer = setTimeout(() => {
        Animated.sequence([
          Animated.timing(blink, { toValue: 0.1, duration: 90, useNativeDriver: useNative }),
          Animated.timing(blink, { toValue: 1, duration: 120, useNativeDriver: useNative }),
        ]).start(scheduleBlink);
      }, 3000 + Math.random() * 2000);
    };
    scheduleBlink();

    return () => {
      loops.forEach((loop) => loop.stop());
      clearTimeout(timer);
    };
  }, [reduced, bob, headTilt, glow, blink]);

  // Wave: the outer arm swings up and waves three times.
  useEffect(() => {
    if (reduced || action !== 'wave') return;
    const swing = (to: number, duration: number) =>
      Animated.timing(wave, { toValue: to, duration, easing: Easing.inOut(Easing.quad), useNativeDriver: useNative });
    const anim = Animated.sequence([
      swing(1, 260),
      ...[0, 1, 2].flatMap(() => [swing(0.7, 180), swing(1, 180)]),
      swing(0, 300),
    ]);
    anim.start();
    return () => anim.stop();
  }, [action, reduced, wave]);

  // Talking: the mouth bounces while a message is shown.
  useEffect(() => {
    if (reduced || action === 'idle') {
      mouth.setValue(1);
      return;
    }
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(mouth, { toValue: 0.35, duration: 160, useNativeDriver: useNative }),
        Animated.timing(mouth, { toValue: 1, duration: 160, useNativeDriver: useNative }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [action, reduced, mouth]);

  const height = size * RATIO;
  const layer = (children: React.ReactNode) => (
    <Svg width={size} height={height} viewBox={VIEW}>
      {children}
    </Svg>
  );

  return (
    <Animated.View
      style={{ width: size, height, transform: [{ translateY: bob.interpolate({ inputRange: [0, 1], outputRange: [0, -size * 0.05] }) }] }}>
      {/* Body + neck */}
      <View style={StyleSheet.absoluteFill}>
        {layer(
          <>
            <Rect x={44} y={60} width={12} height={8} rx={2} fill={colors.navy} />
            <Rect x={28} y={66} width={44} height={34} rx={12} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
            <Circle cx={50} cy={82} r={5} fill={colors.teal} />
            <Path d="M38 93 H62" stroke={colors.navy} strokeWidth={2} strokeLinecap="round" />
          </>,
        )}
      </View>

      {/* Inner arm (static besides the body bob) */}
      <View style={StyleSheet.absoluteFill}>
        {layer(
          <>
            <Path d="M30 72 Q20 80 18 91" stroke={colors.navy} strokeWidth={4} strokeLinecap="round" fill="none" />
            <Circle cx={17} cy={94} r={5} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
          </>,
        )}
      </View>

      {/* Head, pivots at the neck */}
      <Animated.View
        style={[
          StyleSheet.absoluteFill,
          {
            transformOrigin: '50% 56%',
            transform: [{ rotate: headTilt.interpolate({ inputRange: [-1, 1], outputRange: ['-6deg', '6deg'] }) }],
          },
        ]}>
        <View style={StyleSheet.absoluteFill}>
          {layer(
            <>
              <Path d="M50 21 V10" stroke={colors.navy} strokeWidth={SW} strokeLinecap="round" />
              <Rect x={11} y={34} width={8} height={14} rx={3} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
              <Rect x={81} y={34} width={8} height={14} rx={3} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
              <Rect x={18} y={20} width={64} height={42} rx={14} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
              <Rect x={25} y={27} width={50} height={28} rx={9} fill={colors.navy} />
              <Circle cx={31} cy={49} r={3} fill={colors.teal} opacity={0.4} />
              <Circle cx={69} cy={49} r={3} fill={colors.teal} opacity={0.4} />
            </>,
          )}
        </View>

        {/* Antenna light */}
        <Animated.View style={[StyleSheet.absoluteFill, { opacity: glow }]}>
          {layer(<Circle cx={50} cy={7} r={4.5} fill={colors.teal} />)}
        </Animated.View>

        {/* Eyes blink on their own line */}
        <Animated.View style={[StyleSheet.absoluteFill, { transformOrigin: '50% 35.5%', transform: [{ scaleY: blink }] }]}>
          {layer(
            <>
              <Circle cx={39} cy={39} r={4.5} fill={colors.teal} />
              <Circle cx={61} cy={39} r={4.5} fill={colors.teal} />
              <Circle cx={40.5} cy={37.5} r={1.3} fill="#FFFFFF" />
              <Circle cx={62.5} cy={37.5} r={1.3} fill="#FFFFFF" />
            </>,
          )}
        </Animated.View>

        {/* Mouth talks */}
        <Animated.View style={[StyleSheet.absoluteFill, { transformOrigin: '50% 43.6%', transform: [{ scaleY: mouth }] }]}>
          {layer(<Path d="M43 46 Q50 52 57 46" stroke={colors.teal} strokeWidth={2.5} strokeLinecap="round" fill="none" />)}
        </Animated.View>
      </Animated.View>

      {/* Waving arm, pivots at the shoulder; drawn above the head so the raised hand shows beside it */}
      <Animated.View
        style={[
          StyleSheet.absoluteFill,
          {
            transformOrigin: '70% 65.5%',
            transform: [{ rotate: wave.interpolate({ inputRange: [0, 1], outputRange: ['0deg', '-105deg'] }) }],
          },
        ]}>
        {layer(
          <>
            <Path d="M70 72 Q80 80 82 91" stroke={colors.navy} strokeWidth={4} strokeLinecap="round" fill="none" />
            <Circle cx={83} cy={94} r={5} fill="#FFFFFF" stroke={colors.navy} strokeWidth={SW} />
          </>,
        )}
      </Animated.View>
    </Animated.View>
  );
}
