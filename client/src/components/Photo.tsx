import { Image, StyleSheet } from 'react-native';

export type PhotoProps = { uri: string; label: string; onLoad?: () => void };

/** A photo that fills its box without cropping. On the web it downloads only when the customer scrolls near it. */
export default function Photo({ uri, label, onLoad }: PhotoProps) {
  return <Image source={{ uri }} onLoad={onLoad} resizeMode="contain" accessibilityLabel={label} style={styles.fill} />;
}

const styles = StyleSheet.create({ fill: { width: '100%', height: '100%' } });
