import { useWindowDimensions } from 'react-native';

export type Breakpoint = 'phone' | 'tablet' | 'desktop';

// Breakpoints from docs/design/DESIGN.md (Responsive Behavior).
export function breakpointFor(width: number): Breakpoint {
  if (width >= 1024) return 'desktop';
  if (width >= 640) return 'tablet';
  return 'phone';
}

export function useBreakpoint(): Breakpoint {
  return breakpointFor(useWindowDimensions().width);
}

/** Max content width on large screens. */
export const CONTENT_MAX_WIDTH = 1200;
