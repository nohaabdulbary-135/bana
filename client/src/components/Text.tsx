import { StyleSheet, Text as RNText, type TextProps } from 'react-native';

/** IBM Plex Sans Arabic (docs/design/DESIGN.md) covers Arabic and Latin, so one family gives the whole app one voice. */
export const FONT_FAMILY = {
  regular: 'IBMPlexSansArabic_400Regular',
  medium: 'IBMPlexSansArabic_500Medium',
  semibold: 'IBMPlexSansArabic_600SemiBold',
  bold: 'IBMPlexSansArabic_700Bold',
} as const;

function familyFor(weight: unknown) {
  const w = weight === 'bold' ? 700 : Number(weight ?? 400) || 400;
  if (w >= 700) {
    return FONT_FAMILY.bold;
  }
  if (w >= 600) {
    return FONT_FAMILY.semibold;
  }
  return w >= 500 ? FONT_FAMILY.medium : FONT_FAMILY.regular;
}

/**
 * Use this instead of react-native's Text everywhere.
 * Custom fonts ship one file per weight, so the weight is expressed through the family and fontWeight is reset
 * (otherwise Android ignores the family and web synthesises a fake bold).
 */
export default function Text({ style, ...props }: TextProps) {
  const fontFamily = familyFor(StyleSheet.flatten(style)?.fontWeight);
  return <RNText {...props} style={[style, { fontFamily, fontWeight: 'normal' }]} />;
}
