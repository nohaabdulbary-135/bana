import { Platform } from 'react-native';

/**
 * Absolute inset from the reading-start edge.
 * Native resolves `start` through forced RTL; react-native-web resolves `start` as left even though the page is dir="rtl".
 * shortcut: assumes RTL on web; derive from the active locale when an LTR language ships.
 */
export const insetStart = (value: number) => (Platform.OS === 'web' ? { right: value } : { start: value });

/** Absolute inset from the reading-end edge (see insetStart). */
export const insetEnd = (value: number) => (Platform.OS === 'web' ? { left: value } : { end: value });

/**
 * Alignment of typed text. On phones an input is not told the app's direction (React Native 0.88), so 'auto' puts Arabic
 * on the left; the web follows dir="rtl".
 * shortcut: assumes an RTL app, like the insets above.
 */
export const inputAlign = { textAlign: Platform.OS === 'web' ? 'auto' : 'right' } as const;
