import type { AnimationItem, LottiePlayer as Player } from 'lottie-web';
import { useEffect, useImperativeHandle, useRef, useState, type Ref } from 'react';
import { StyleSheet, type StyleProp, type ViewStyle } from 'react-native';

type Handle = { play: (from: number, to: number) => void };
type Props = {
  ref?: Ref<Handle>;
  source: object;
  style?: StyleProp<ViewStyle>;
  autoPlay?: boolean;
  loop?: boolean;
  speed?: number;
  onAnimationFinish?: (cancelled: boolean) => void;
};

// lottie-react-native's own web player downloads a 1.9 MB engine from another site before anything moves. This
// small one is ours, and loads in its own file after the page shows.
let player: Player | null = null;
let loading: Promise<Player> | null = null;
const load = () =>
  (loading ??= import('lottie-web/build/player/lottie_light').then(
    (m) => (player = m.default as Player),
    (e: unknown) => {
      loading = null;
      throw e;
    },
  ));

/** False until the player arrives: show a still icon meanwhile. */
export function usePlayerReady(): boolean {
  const [ready, setReady] = useState(player !== null);
  useEffect(() => {
    if (ready) return;
    let mounted = true;
    // Animations are decoration: without the player the page still works.
    load().then(() => mounted && setReady(true), () => undefined);
    return () => {
      mounted = false;
    };
  }, [ready]);
  return ready;
}

export default function LottieView({ ref, source, style, autoPlay = true, loop = true, speed = 1, onAnimationFinish }: Props) {
  const ready = usePlayerReady();
  const box = useRef<HTMLDivElement>(null);
  const item = useRef<AnimationItem | null>(null);
  const finish = useRef(onAnimationFinish);
  useEffect(() => {
    finish.current = onAnimationFinish;
  });

  useEffect(() => {
    if (!ready || !player || !box.current) return;
    // The player writes into the animation it is given, and one animation is on screen many times.
    const animation = player.loadAnimation({ container: box.current, renderer: 'svg', loop, autoplay: false, animationData: structuredClone(source) });
    item.current = animation;
    animation.setSpeed(speed);
    animation.addEventListener('complete', () => finish.current?.(false));
    if (autoPlay) animation.play();
    else animation.goToAndStop(0, true);
    return () => {
      item.current = null;
      animation.destroy();
    };
  }, [ready, source, loop, speed, autoPlay]);

  useImperativeHandle(ref, () => ({ play: (from, to) => item.current?.playSegments([from, to], true) }), []);

  return <div ref={box} style={{ display: 'flex', ...(StyleSheet.flatten(style) as object) }} />;
}
