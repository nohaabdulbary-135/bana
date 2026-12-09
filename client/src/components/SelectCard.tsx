import { useEffect, type ReactNode } from 'react';
import { Animated, Easing, StyleSheet, View } from 'react-native';

import { CheckIcon } from '@/components/icons';
import { PressableScale, useAnimValue, useReducedMotion } from '@/components/motion';
import { colors } from '@/theme/colors';

type Props = {
  selected: boolean;
  onPress?: () => void;
  icon?: ReactNode;
  children: ReactNode;
  compact?: boolean;
  disabled?: boolean;
  multiple?: boolean;
};

/** Selectable card: border and fill cross-fade to teal and a check springs in; a single press area (nothing pressable inside). */
export default function SelectCard({ selected, onPress, icon, children, compact, disabled, multiple }: Props) {
  const reduced = useReducedMotion();
  const on = useAnimValue(selected ? 1 : 0);
  useEffect(() => {
    // Colors can't run on the native driver.
    Animated.timing(on, { toValue: selected ? 1 : 0, duration: reduced ? 0 : 220, easing: Easing.out(Easing.quad), useNativeDriver: false }).start();
  }, [selected, reduced, on]);

  return (
    <PressableScale
      onPress={onPress}
      disabled={disabled}
      accessibilityRole={multiple ? 'checkbox' : 'radio'}
      accessibilityState={{ selected, checked: selected, disabled }}
      style={disabled && styles.disabled}>
      <Animated.View
        style={[
          styles.card,
          compact && styles.cardCompact,
          {
            borderColor: on.interpolate({ inputRange: [0, 1], outputRange: [colors.border, colors.teal] }),
            backgroundColor: on.interpolate({ inputRange: [0, 1], outputRange: ['rgba(75,195,198,0)', 'rgba(75,195,198,0.08)'] }),
          },
        ]}>
        {icon ? <View style={styles.icon}>{icon}</View> : null}
        <View style={styles.flex}>{children}</View>
        <Animated.View style={{ opacity: on, transform: [{ scale: on.interpolate({ inputRange: [0, 1], outputRange: [0.4, 1] }) }] }}>
          <CheckIcon size={22} />
        </Animated.View>
      </Animated.View>
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1.5, borderRadius: 16, padding: 16 },
  cardCompact: { padding: 12 },
  icon: { width: 52, height: 52, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  flex: { flex: 1 },
  disabled: { opacity: 0.5 },
});
