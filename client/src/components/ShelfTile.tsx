import type { ReactNode } from 'react';
import { StyleSheet, View } from 'react-native';

import { PressableScale } from '@/components/motion';
import Text from '@/components/Text';
import { colors } from '@/theme/colors';

/** A large door into a part of the store: icon over its name, tinted so it stands out from plain cards. */
export default function ShelfTile({ icon, label, selected, onPress }: { icon: ReactNode; label: string; selected?: boolean; onPress: () => void }) {
  return (
    <PressableScale style={[styles.tile, selected && styles.selected]} onPress={onPress} accessibilityRole="button" accessibilityState={{ selected: Boolean(selected) }}>
      <View style={styles.icon}>{icon}</View>
      <Text style={styles.label} numberOfLines={2}>
        {label}
      </Text>
    </PressableScale>
  );
}

const styles = StyleSheet.create({
  tile: {
    flex: 1,
    minHeight: 112,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 14,
    paddingHorizontal: 8,
    borderRadius: 18,
    borderWidth: 1.5,
    borderColor: colors.teal,
    backgroundColor: colors.surface,
  },
  selected: { borderColor: colors.navy, borderWidth: 2, backgroundColor: colors.background },
  icon: { width: 56, height: 56, borderRadius: 28, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background },
  label: { fontSize: 13, fontWeight: '700', color: colors.navy, textAlign: 'center' },
});
