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

/** Points in the reading direction (left in Arabic): navy head + teal shaft. Mirror it for LTR. */
export const ArrowForwardIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M19 12H7" stroke={teal} strokeWidth={2.2} />
    <Path d="M11 6 5 12l6 6" strokeWidth={2.2} />
  </Icon>
);

// ── Category icons (shopping chips) ──────────────────────────────────────────

export const AllCategoriesIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={7} cy={7} r={3} />
    <Circle cx={17} cy={7} r={3} />
    <Circle cx={7} cy={17} r={3} />
    <Circle cx={17} cy={17} r={3.2} fill={teal} stroke="none" />
  </Icon>
);

export const MenIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={8} r={4} />
    <Path d="M4.5 21a7.5 7.5 0 0 1 15 0" />
    <Path d="m10 14.6 2 1.4 2-1.4v2.8L12 16l-2 1.4z" fill={teal} stroke={teal} strokeWidth={1.2} />
  </Icon>
);

export const WomenIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M7.5 13.5C6 10 6.5 4 12 4s6 6 4.5 9.5" />
    <Circle cx={12} cy={9} r={3.4} />
    <Path d="M4.5 21a7.5 7.5 0 0 1 15 0" />
    <Circle cx={15.6} cy={11.6} r={1.1} fill={teal} stroke="none" />
  </Icon>
);

export const KidsIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={10} cy={10} r={3.4} />
    <Path d="M4 21a6 6 0 0 1 12 0" />
    <Path d="m18.5 3 .8 1.7 1.7.8-1.7.8-.8 1.7-.8-1.7-1.7-.8 1.7-.8z" fill={teal} stroke={teal} strokeWidth={1} />
  </Icon>
);

export const OpticalIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={6.5} cy={15} r={3.8} />
    <Circle cx={17.5} cy={15} r={3.8} />
    <Path d="M10.3 14.4a2 2 0 0 1 3.4 0" />
    <Path d="M12 3.5v5M9.5 6h5" stroke={teal} strokeWidth={2} />
  </Icon>
);

export const SunIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M2.5 13h8l-.6 3.4a2.6 2.6 0 0 1-2.6 2.1H5.6A2.6 2.6 0 0 1 3 16.4zM13.5 13h8L21 16.4a2.6 2.6 0 0 1-2.6 2.1h-1.7a2.6 2.6 0 0 1-2.6-2.1z" />
    <Path d="M10.5 13.5h3" />
    <Circle cx={12} cy={6} r={2} stroke={teal} />
    <Path d="M12 1.8v.6M16.2 6h-.6M8.4 6h-.6M14.9 3.1l-.4.4M9.5 3.5l-.4-.4" stroke={teal} />
  </Icon>
);

/** Keys match backend Category::ICONS (picked per category in the admin panel); 'all' is the app's own chip. */
const categoryIcons: Record<string, (p: IconProps) => ReactNode> = { all: AllCategoriesIcon, men: MenIcon, women: WomenIcon, kids: KidsIcon, optical: OpticalIcon, sun: SunIcon };

/** Category icon by key; no icon or an unknown key falls back to glasses. */
export const CategoryIcon = ({ icon, ...p }: IconProps & { icon: string | null }) => (categoryIcons[icon ?? ''] ?? OpticalIcon)(p);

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
