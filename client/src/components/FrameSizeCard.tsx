import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';
import Svg, { Path, Rect, Text as SvgText } from 'react-native-svg';

import { RulerIcon } from '@/components/icons';
import Text, { FONT_FAMILY } from '@/components/Text';
import type { ProductDetail } from '@/lib/api';
import { colors } from '@/theme/colors';

/** Dimension line with end ticks. */
const dim = (x1: number, x2: number, y: number) => `M${x1} ${y}h${x2 - x1}M${x1} ${y - 5}v10M${x2} ${y - 5}v10`;

/** Total frame width (2 lenses + bridge, mm) → size band. Temple length doesn't change the face fit. */
function fitKey(lens: number, bridge: number) {
  const total = lens * 2 + bridge;
  if (total < 128) return 'fitSmall';
  return total <= 140 ? 'fitMedium' : 'fitLarge';
}

/**
 * Frame measurements as on the temple's inner side: a front view with lens width and bridge, a side view with
 * the temple, and a friendly fit hint. Hidden when the frame has no measurements yet.
 */
export default function FrameSizeCard({ size }: { size: ProductDetail['size'] }) {
  const { t } = useTranslation();
  const { lens_width: lens, bridge_width: bridge, temple_length: temple } = size;
  if (!lens && !bridge && !temple) return null;

  const label = (x: number, y: number, value: number | null) =>
    value ? (
      <SvgText x={x} y={y} fill={colors.navy} fontSize={13} fontFamily={FONT_FAMILY.semibold} textAnchor="middle">
        {String(value)}
      </SvgText>
    ) : null;

  const rows = [
    { key: 'lensWidth', value: lens },
    { key: 'bridge', value: bridge },
    { key: 'temple', value: temple },
  ] as const;

  return (
    <View style={styles.card}>
      <View style={styles.head}>
        <RulerIcon size={20} />
        <Text style={styles.title}>{t('product.size')}</Text>
      </View>
      {/* Drawn with the viewer's right lens on the right; numbers are LTR mm values. */}
      {/* The rows below carry the values for screen readers; the drawing is decorative. */}
      <View accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <Svg width="100%" height={160} viewBox="0 0 240 160">
        <Rect x={22} y={34} width={84} height={52} rx={18} stroke={colors.navy} strokeWidth={3} fill={colors.surface} />
        <Rect x={134} y={34} width={84} height={52} rx={18} stroke={colors.navy} strokeWidth={3} fill={colors.surface} />
        <Path d="M106 50q14-10 28 0" stroke={colors.navy} strokeWidth={3} fill="none" />
        <Path d={dim(22, 106, 20)} stroke={colors.teal} strokeWidth={2} />
        {label(64, 14, lens)}
        <Path d={dim(106, 134, 100)} stroke={colors.teal} strokeWidth={2} />
        {label(120, 116, bridge)}
        <Path d="M22 124h176q14 0 20 10" stroke={colors.navy} strokeWidth={3} fill="none" strokeLinecap="round" />
        <Path d={dim(22, 218, 140)} stroke={colors.teal} strokeWidth={2} />
        {label(120, 156, temple)}
      </Svg>
      </View>
      <View style={styles.rows}>
        {rows.map(({ key, value }) =>
          value ? (
            <View key={key} style={styles.row}>
              <Text style={styles.value}>{t('product.mm', { value })}</Text>
              <Text style={styles.label}>{t(`product.${key}`)}</Text>
            </View>
          ) : null,
        )}
      </View>
      {lens && bridge ? <Text style={styles.fit}>{t(`product.${fitKey(lens, bridge)}`)}</Text> : null}
      <Text style={styles.hint}>{t('product.fitHint')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 16, gap: 8 },
  head: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  title: { fontSize: 16, fontWeight: '700', color: colors.navy },
  rows: { flexDirection: 'row', justifyContent: 'space-around' },
  row: { alignItems: 'center', gap: 2 },
  value: { fontSize: 16, fontWeight: '700', color: colors.navy },
  label: { fontSize: 12, color: colors.muted },
  fit: { fontSize: 14, fontWeight: '500', color: colors.foreground, backgroundColor: colors.surface, borderRadius: 12, padding: 12, overflow: 'hidden' },
  hint: { fontSize: 12, color: colors.muted },
});
