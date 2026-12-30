// bana's own two-tone icon set (docs/design/DESIGN.md §Iconography): outline color + one teal detail.
// Never replace these with an icon library.
import type { ReactNode } from 'react';
import type { ColorValue } from 'react-native';
import Svg, { Circle, Ellipse, Path, Rect } from 'react-native-svg';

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

// ── Shelf icons ──────────────────────────────────────────────────────────────

export const ContactLensIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3 9c0 6 4 10 9 10s9-4 9-10c-2.500 1.6-5.500 2.400-9 2.400S5.500 10.600 3 9z" />
    <Path d="M7.500 13.800c1 1.200 2.200 1.900 3.700 2.100" stroke={teal} strokeWidth={2} />
  </Icon>
);

export const BottleIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M9.500 3h5v3h-5z" />
    <Path d="M9.500 6C7.500 7.500 7 9 7 11v8a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-8c0-2-.5-3.500-2.500-5" />
    <Path d="M12 11.500c-1.300 1.700-2 2.700-2 3.600a2 2 0 0 0 4 0c0-.9-.7-1.9-2-3.600z" fill={teal} stroke="none" />
  </Icon>
);

/** The fallback picture and chip icon of a shelf. */
export const KindIcon = ({ kind, ...p }: IconProps & { kind: 'frame' | 'contact' | 'accessory' }) =>
  kind === 'contact' ? <ContactLensIcon {...p} /> : kind === 'accessory' ? <BottleIcon {...p} /> : <FrameIcon {...p} />;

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

export const LensClearIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={12} r={8.5} />
    <Path d="M8 10.5a4.800 4.800 0 0 1 3.500-3" stroke={teal} strokeWidth={2} />
  </Icon>
);

export const LensColorIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={12} r={8.5} />
    <Circle cx={12} cy={12} r={4.5} stroke={teal} strokeWidth={2.6} />
    <Circle cx={12} cy={12} r={1.6} />
  </Icon>
);

export const LensCosmeticIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M2.500 13c2.500-4 5.700-6 9.500-6s7 2 9.500 6c-2.500 4-5.700 6-9.500 6s-7-2-9.500-6z" />
    <Circle cx={12} cy={13} r={3} fill={teal} stroke="none" />
    <Path d="M12 3v1.500M6 4.500l.8 1.300M18 4.500l-.8 1.300" />
  </Icon>
);

export const CaseIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={7} cy={13} r={4.5} />
    <Circle cx={17} cy={13} r={4.5} />
    <Path d="M11.500 13h1" />
    <Path d="M5 13a2 2 0 0 1 2-2M15 13a2 2 0 0 1 2-2" stroke={teal} strokeWidth={2} />
  </Icon>
);

/** Keys match backend Category::ICONS (picked per category in the admin panel); 'all' is the app's own chip. */
const categoryIcons: Record<string, (p: IconProps) => ReactNode> = {
  all: AllCategoriesIcon, men: MenIcon, women: WomenIcon, kids: KidsIcon, optical: OpticalIcon, sun: SunIcon,
  'lens-clear': LensClearIcon, 'lens-color': LensColorIcon, 'lens-cosmetic': LensCosmeticIcon, solution: BottleIcon, case: CaseIcon,
};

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

/** Points back (right in Arabic): navy chevron + teal dot. Mirror it for LTR. */
export const BackIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="m9 5 7 7-7 7" />
    <Circle cx={6} cy={12} r={1.3} fill={teal} stroke="none" />
  </Icon>
);

export const CheckIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={12} r={9} />
    <Path d="m8 12.5 2.7 2.7L16.2 9.6" stroke={teal} strokeWidth={2.2} />
  </Icon>
);

export const CloseIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M6 6l12 12" />
    <Path d="M18 6 6 18" stroke={teal} />
  </Icon>
);

export const PlusIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M12 5v14" />
    <Path d="M5 12h14" stroke={teal} />
  </Icon>
);

export const MinusIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M5 12h14" stroke={teal} />
  </Icon>
);

export const TrashIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13" />
    <Path d="M10.5 11v5M13.5 11v5" stroke={teal} />
  </Icon>
);

export const SortIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M7 4v16M3.5 16.5 7 20l3.5-3.5" />
    <Path d="M14 7h7M14 12h5M14 17h3" stroke={teal} />
  </Icon>
);

export const RulerIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={2.5} y={8} width={19} height={8} rx={1.5} />
    <Path d="M6.5 8v3M10.5 8v4M14.5 8v3M18.5 8v4" stroke={teal} />
  </Icon>
);

export const PencilIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M4 20h4L19 9l-4-4L4 16z" />
    <Path d="m13 7 4 4" stroke={teal} />
  </Icon>
);

export const PhoneIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M5 4h3.5l1.8 4.5-2.3 1.4a11 11 0 0 0 6.1 6.1l1.4-2.3L20 15.5V19a1.5 1.5 0 0 1-1.6 1.5A16 16 0 0 1 3.5 5.6 1.5 1.5 0 0 1 5 4" />
    <Path d="M15 3.5a5.5 5.5 0 0 1 5.5 5.5" stroke={teal} />
  </Icon>
);

export const CameraIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3.5 8.5A1.5 1.5 0 0 1 5 7h2.5L9 4.5h6L16.5 7H19a1.5 1.5 0 0 1 1.5 1.5v9A1.5 1.5 0 0 1 19 19H5a1.5 1.5 0 0 1-1.5-1.5z" />
    <Circle cx={12} cy={13} r={3.3} stroke={teal} />
  </Icon>
);

export const InfoIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={12} r={9} />
    <Path d="M12 11v6" stroke={teal} />
    <Circle cx={12} cy={7.6} r={1.1} fill={teal} stroke="none" />
  </Icon>
);

// ── Chat, notifications and prescriptions ────────────────────────────────────

/** Send: paper plane pointing in the reading direction (left in Arabic), teal fold line. Mirror it for LTR. */
export const ChatSendIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="m3 4 18 7.5-7 2.5-2.5 7z" />
    <Path d="m3 4 11 10" stroke={teal} />
  </Icon>
);

/** Attach a photo: picture frame with a teal sun. */
export const ChatAttachIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={3.5} y={5} width={17} height={14} rx={2} />
    <Path d="m4 17 5-5 4 4 2.5-2.5L20 18" />
    <Circle cx={15.5} cy={9.5} r={1.6} fill={teal} stroke="none" />
  </Icon>
);

/** Optical technician: person with a teal screwdriver. */
export const TechnicianIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={10} cy={8} r={3.6} />
    <Path d="M3.5 20.5a6.5 6.5 0 0 1 11.6-4" />
    <Path d="m15.5 20.5 4.5-4.5M19 14.5l2 2" stroke={teal} strokeWidth={2} />
  </Icon>
);

/** Doctor: person with a teal medical cross. */
export const DoctorIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={10} cy={8} r={3.6} />
    <Path d="M3.5 20.5a6.5 6.5 0 0 1 10-5.5" />
    <Path d="M18 13.5v7M14.5 17h7" stroke={teal} strokeWidth={2.2} />
  </Icon>
);

/** A prescription saved in the account: sheet with a teal bookmark. */
export const SavedRxIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9" />
    <Path d="M9 12h6M9 16h4" />
    <Path d="M15 3h5v7l-2.5-1.8L15 10z" fill={teal} stroke={teal} strokeWidth={1.2} />
  </Icon>
);

/** Waiting for review: clock with teal hands. */
export const ClockIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={12} cy={12} r={9} />
    <Path d="M12 7v5l3.5 2" stroke={teal} strokeWidth={2} />
  </Icon>
);

/** One eye (prescription form sections): almond outline + teal iris. */
export const EyeIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
    <Circle cx={12} cy={12} r={3.2} fill={teal} stroke="none" />
  </Icon>
);

// ── Account, checkout and orders ─────────────────────────────────────────────

/** Saved address: pin with a teal center. */
export const MapPinIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z" />
    <Circle cx={12} cy={10} r={2.4} fill={teal} stroke="none" />
  </Icon>
);

/** Sign out: door with a teal arrow leaving toward the reading end (left in Arabic). */
export const SignOutIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M13 4h5a1.5 1.5 0 0 1 1.5 1.5v13A1.5 1.5 0 0 1 18 20h-5" />
    <Path d="M15 12H4M7.5 8.5 4 12l3.5 3.5" stroke={teal} />
  </Icon>
);

/** Privacy policy: shield with a teal check. */
export const ShieldIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M12 3 5 6v5.5c0 4.2 3 7.8 7 9.5 4-1.7 7-5.3 7-9.5V6z" />
    <Path d="m9 12 2.2 2.2L15.5 10" stroke={teal} />
  </Icon>
);

/** Terms of use: page with teal text lines. */
export const DocumentIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M6 3h8l4 4v14H6z" />
    <Path d="M9 11h6M9 14.5h6M9 18h4" stroke={teal} />
  </Icon>
);

/** Returns and exchange: box with a teal return arrow. */
export const ReturnIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M4 8.5 12 4l8 4.5v7L12 20l-8-4.5z" />
    <Path d="M15.5 12H9m2.5-2.5L9 12l2.5 2.5" stroke={teal} />
  </Icon>
);

/** Delete account: person with a teal minus. */
export const UserRemoveIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={10} cy={8} r={3.5} />
    <Path d="M3.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5" />
    <Path d="M16.5 9h5" stroke={teal} />
  </Icon>
);

/** Sign in with an existing account: key with a teal bow. */
export const KeyIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={8} cy={12} r={4} />
    <Path d="M12 12h9M18 12v3M21 12v2" />
    <Circle cx={8} cy={12} r={1.3} fill={teal} stroke="none" />
  </Icon>
);

/** New account: person with a teal plus. */
export const UserPlusIcon = (p: IconProps) => (
  <Icon {...p}>
    <Circle cx={10} cy={8} r={4} />
    <Path d="M3 21a7 7 0 0 1 14 0" />
    <Path d="M19 6v6M16 9h6" stroke={teal} />
  </Icon>
);

/** Pickup from a branch: shop front with a teal door. */
export const ShopFrontIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M4 10v10h16V10M3 10l2-6h14l2 6z" />
    <Path d="M10 20v-5h4v5" stroke={teal} />
  </Icon>
);

/** Payment method: wallet with a teal clasp. */
export const WalletIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3M4 7.5v10A2.5 2.5 0 0 0 6.5 20H20V8H6.5A2.5 2.5 0 0 1 4 7.5" />
    <Circle cx={16} cy={14} r={1.4} fill={teal} stroke="none" />
  </Icon>
);

export const CardIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={3} y={5.500} width={18} height={13} rx={2.500} />
    <Path d="M3 9.800h18" />
    <Path d="M6.500 14.800h4" stroke={teal} strokeWidth={2.2} />
  </Icon>
);

/** Pay in parts: a circle cut in quarters, the first one teal. */
export const InstallmentsIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M12 12V4a8 8 0 0 1 8 8z" fill={teal} stroke="none" />
    <Circle cx={12} cy={12} r={8.500} />
    <Path d="M12 3.500v17M3.500 12h17" />
  </Icon>
);

export const PaymentIcon = ({ method, ...p }: IconProps & { method: string }) =>
  method === 'mada' || method === 'card' ? <CardIcon {...p} /> : method === 'tamara' || method === 'tabby' ? <InstallmentsIcon {...p} /> : <WalletIcon {...p} />;

/** Order date: calendar with a teal day. */
export const CalendarIcon = (p: IconProps) => (
  <Icon {...p}>
    <Rect x={3.5} y={5} width={17} height={15} rx={2} />
    <Path d="M3.5 10h17M8 3v4M16 3v4" />
    <Circle cx={15.5} cy={15} r={1.4} fill={teal} stroke="none" />
  </Icon>
);

/** Row affordance pointing forward (left in Arabic): navy chevron + teal dot. Mirror it for LTR. */
export const ChevronForwardIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="m15 5-7 7 7 7" />
    <Circle cx={18} cy={12} r={1.3} fill={teal} stroke="none" />
  </Icon>
);

// ── Frame shapes (filter chips + product page). Keys match the backend's shape keys. ─────────────────

const Bridge = () => <Path d="M10.3 11.6a2.2 2.2 0 0 1 3.4 0" stroke={teal} />;

const shapeIcons: Record<string, (p: IconProps) => ReactNode> = {
  rectangle: (p) => (
    <Icon {...p}>
      <Rect x={1.8} y={8.5} width={8.5} height={6} rx={1.2} />
      <Rect x={13.7} y={8.5} width={8.5} height={6} rx={1.2} />
      <Bridge />
    </Icon>
  ),
  square: (p) => (
    <Icon {...p}>
      <Rect x={2} y={7.5} width={8} height={8} rx={1.8} />
      <Rect x={14} y={7.5} width={8} height={8} rx={1.8} />
      <Bridge />
    </Icon>
  ),
  round: (p) => (
    <Icon {...p}>
      <Circle cx={6.2} cy={12} r={4.2} />
      <Circle cx={17.8} cy={12} r={4.2} />
      <Bridge />
    </Icon>
  ),
  oval: (p) => (
    <Icon {...p}>
      <Ellipse cx={6.1} cy={12} rx={4.4} ry={3.3} />
      <Ellipse cx={17.9} cy={12} rx={4.4} ry={3.3} />
      <Bridge />
    </Icon>
  ),
  'cat-eye': (p) => (
    <Icon {...p}>
      <Path d="M1.5 8.5 10 10c.6 3-1.2 5.5-4 5.5S1.6 13 1.5 8.5Z" />
      <Path d="M22.5 8.5 14 10c-.6 3 1.2 5.5 4 5.5s4.4-2.5 4.5-7Z" />
      <Bridge />
    </Icon>
  ),
  browline: (p) => (
    <Icon {...p}>
      <Path d="M2 12.2c.3 2.4 1.9 3.8 4.1 3.8s3.8-1.4 4.1-3.8M13.8 12.2c.3 2.4 1.9 3.8 4.1 3.8s3.8-1.4 4.1-3.8" />
      <Path d="M1.8 9h8.6M13.6 9h8.6" stroke={teal} strokeWidth={2.6} />
    </Icon>
  ),
  aviator: (p) => (
    <Icon {...p}>
      <Path d="M2 8.5h8c.5 4-1.3 7.5-4 7.5S1.6 12 2 8.5Z" />
      <Path d="M22 8.5h-8c-.5 4 1.3 7.5 4 7.5s4.4-4 4-7.5Z" />
      <Path d="M10 8.6h4" stroke={teal} />
    </Icon>
  ),
  geometric: (p) => (
    <Icon {...p}>
      <Path d="M3.8 8.3h4.6l2.2 3.7-2.2 3.7H3.8L1.6 12Z" />
      <Path d="M15.6 8.3h4.6l2.2 3.7-2.2 3.7h-4.6L13.4 12Z" />
      <Bridge />
    </Icon>
  ),
};

/** Frame shape icon by key; unknown keys fall back to the round pair. */
export const ShapeIcon = ({ shape, ...p }: IconProps & { shape: string | null }) => (shapeIcons[shape ?? ''] ?? shapeIcons.round)(p);

// ── Lens types (lens configurator). Keys match the backend's lens type `icon`. ──────────────────────

const lensIcons: Record<string, (p: IconProps) => ReactNode> = {
  // Frame only / plain lenses: clear lens with a teal glint.
  none: (p) => (
    <Icon {...p}>
      <Circle cx={12} cy={12} r={8.5} />
      <Path d="M8 9.5a4.5 4.5 0 0 1 3-2.6" stroke={teal} />
    </Icon>
  ),
  // Single vision: one focal line across the lens.
  single: (p) => (
    <Icon {...p}>
      <Circle cx={12} cy={12} r={8.5} />
      <Path d="M6 12h12" stroke={teal} strokeWidth={2.2} />
    </Icon>
  ),
  // Progressive: far / mid / near zones stacked.
  progressive: (p) => (
    <Icon {...p}>
      <Circle cx={12} cy={12} r={8.5} />
      <Path d="M5.5 9.5h13" />
      <Path d="M9 13.5c1.8 1.3 4.2 1.3 6 0M10.4 17c1 .5 2.2.5 3.2 0" stroke={teal} />
    </Icon>
  ),
  // Reading: magnified near zone at the bottom.
  reading: (p) => (
    <Icon {...p}>
      <Circle cx={12} cy={12} r={8.5} />
      <Path d="M4.5 13.5h15" />
      <Path d="M8.5 16.5h7" stroke={teal} strokeWidth={2.2} />
    </Icon>
  ),
  // Blue light filter: screen ray bouncing off the lens.
  blue: (p) => (
    <Icon {...p}>
      <Circle cx={12} cy={12} r={8.5} />
      <Path d="M3 6.5 9 11l-3.5 6" stroke={teal} />
      <Circle cx={15} cy={9.5} r={1.2} fill={teal} stroke="none" />
    </Icon>
  ),
};

export const LensTypeIcon = ({ icon, ...p }: IconProps & { icon: string | null }) => (lensIcons[icon ?? ''] ?? lensIcons.single)(p);

/** Login code by SMS: a message with lines of text. */
export const MessageIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M5.5 4.5h13a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H11l-4.5 3.5v-3.5h-1a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2Z" />
    <Path d="M8 9h8M8 12.3h5" stroke={teal} strokeWidth={2} />
  </Icon>
);

/** Login code on WhatsApp: our own round bubble with a handset, not the company's logo. */
export const WhatsAppIcon = (p: IconProps) => (
  <Icon {...p}>
    <Path d="M3.8 20.2 5 16.1a8.5 8.5 0 1 1 3.1 3Z" />
    <Path d="M9.2 8.6c-.5 3.4 2.8 6.7 6.2 6.2l.4-1.7-1.9-.9-1 .9a5 5 0 0 1-2.2-2.2l.9-1-.9-1.9Z" stroke={teal} strokeWidth={1.7} />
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
