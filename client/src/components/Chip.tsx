import { useEffect, type ReactNode } from 'react';
import { Animated, Easing, StyleSheet } from 'react-native';

import { PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

type Props = {
  label: string;
  selected: boolean;
  onPress?: () => void;
  /** Renders the leading icon in the state color (navy selected, muted otherwise). */
  icon?: (color: string) => ReactNode;
};

/** Filter chip whose fill and border cross-fade on selection (DESIGN.md: selected = teal 15% + teal border). */
export default function Chip({ label, selected, onPress, icon }: Props) {
  const reduced = useReducedMotion();
  const on = useAnimValue(selected ? 1 : 0);

  useEffect(() => {
    // Colors can't run on the native driver.
    Animated.timing(on, { toValue: selected ? 1 : 0, duration: reduced ? 0 : 250, easing: Easing.out(Easing.quad), useNativeDriver: false }).start();
  }, [selected, reduced, on]);

  const content = (
    <Animated.View
      style={[
        styles.chip,
        {
          backgroundColor: on.interpolate({ inputRange: [0, 1], outputRange: ['rgba(75,195,198,0)', 'rgba(75,195,198,0.15)'] }),
          borderColor: on.interpolate({ inputRange: [0, 1], outputRange: [colors.border, colors.teal] }),
        },
      ]}>
      {icon?.(selected ? colors.navy : colors.muted)}
      <Text style={[styles.text, selected && styles.textOn]}>{label}</Text>
    </Animated.View>
  );

  // Display-only chips (product page specs) are not buttons.
  if (!onPress) return content;
  return (
    <PressableScale onPress={onPress} accessibilityRole="button" accessibilityState={{ selected }}>
      {content}
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 36, borderWidth: 1, borderRadius: 999, paddingVertical: 6, paddingHorizontal: 12 },
  text: { fontSize: 13, color: colors.foreground },
  textOn: { color: colors.navy, fontWeight: '500' },
});
