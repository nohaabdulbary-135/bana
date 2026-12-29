import type { PhotoProps } from './Photo';

// react-native-web's Image starts every download at once, even far below the screen.
export default function Photo({ uri, label, onLoad }: PhotoProps) {
  return <img src={uri} alt={label} onLoad={onLoad} loading="lazy" decoding="async" draggable={false} style={{ width: '100%', height: '100%', objectFit: 'contain' }} />;
}
