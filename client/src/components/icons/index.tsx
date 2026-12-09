// bana's own two-tone icon set (docs/design/DESIGN.md §Iconography): outline color + one teal detail.
// Never replace these with an icon library.
import type { ReactNode } from 'react';
import type { ColorValue } from 'react-native';
import Svg, { Circle, Path, Rect } from 'react-native-svg';

import { colors } from '@/theme/colors';

export type IconProps = { size?: number; color?: ColorValue };

const teal = colors.teal;

function Icon({ size = 24, color = colors.navy, children }: IconProps & { children: ReactNode }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round">
      {children}
    </Svg>
  );
}

export const BellIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
    <Path d="M10 21a2 2 0 0 0 4 0" stroke={teal} />
  </Icon>
);

export const CartIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6" />
    <Circle cx={10} cy={20} r={1.7} fill={teal} stroke="none" />
    <Circle cx={18} cy={20} r={1.7} fill={teal} stroke="none" />
  </Icon>
);

export const SearchIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={11} cy={11} r={7} />
    <Path d="m20 20-3.5-3.5" stroke={teal} />
  </Icon>
);

export const PrescriptionIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={5} y={3} width={14} height={18} rx={2} />
    <Path d="M9 8h6M9 12h6M9 16h3" stroke={teal} />
  </Icon>
);

export const ChatIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" />
    <Circle cx={9} cy={12} r={1.2} fill={teal} stroke="none" />
    <Circle cx={12.5} cy={12} r={1.2} fill={teal} stroke="none" />
    <Circle cx={16} cy={12} r={1.2} fill={teal} stroke="none" />
  </Icon>
);

export const TruckIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3 7h11v9H3zM14 10h4l3 3v3h-7" />
    <Circle cx={7} cy={18} r={2} stroke={teal} />
    <Circle cx={17} cy={18} r={2} stroke={teal} />
  </Icon>
);

export const HeartIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" />
    <Path d="M8.5 8.6a2.2 2.2 0 0 1 2.2-1.3" stroke={teal} />
  </Icon>
);

export const HomeIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3 11 12 4l9 7v9H3z" />
    <Path d="M10 20v-5h4v5" stroke={teal} />
  </Icon>
);

export const StoreIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={4} y={4} width={7} height={7} rx={1.5} />
    <Rect x={13} y={4} width={7} height={7} rx={1.5} fill={teal} stroke="none" />
    <Rect x={4} y={13} width={7} height={7} rx={1.5} />
    <Rect x={13} y={13} width={7} height={7} rx={1.5} />
  </Icon>
);

export const OrdersIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={5} y={3} width={14} height={18} rx={2} />
    <Path d="M9 8h6M9 12h6" stroke={teal} />
  </Icon>
);

export const AccountIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={8} r={4} stroke={teal} />
    <Path d="M4 21a8 8 0 0 1 16 0" />
  </Icon>
);

/** Placeholder frame shown when a product has no image yet. */
export const FrameIcon = ({ size = 96, color = colors.navy }: IconProps) => (
  <Svg width={size} height={size * 0.42} viewBox="0 0 120 50" fill="none" stroke={color} strokeWidth={4}>
    <Rect x={8} y={12} width={44} height={30} rx={12} />
    <Rect x={68} y={12} width={44} height={30} rx={12} />
    <Path d="M52 22 Q60 16 68 22" stroke={teal} />
  </Svg>
);
