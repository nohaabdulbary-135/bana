import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import Button from '@/components/Button';
import { ShopFrontIcon } from '@/components/icons';
import { FadeInUp, stagger } from '@/components/motion';
import SelectCard from '@/components/SelectCard';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import type { CheckoutBranch } from '@/lib/api';
import { currentPoint, distanceKm, type Point } from '@/lib/location';
import { colors } from '@/theme/colors';

const away = (branch: CheckoutBranch, from: Point | null) =>
  from && branch.latitude !== null && branch.longitude !== null ? distanceKm(from, { latitude: branch.latitude, longitude: branch.longitude }) : null;

/** Nearest first once the customer's position is known; branches without coordinates keep the store's order, last. */
export const sortByDistance = (branches: CheckoutBranch[], from: Point | null) => [...branches].sort((a, b) => (away(a, from) ?? Infinity) - (away(b, from) ?? Infinity) || 0);

/** Choose the branch: nearest first, and the ones short of something in the cart cannot be picked. */
export default function BranchPicker({ branches, selected, onSelect, from, onLocate, nameOf }: {
  branches: CheckoutBranch[];
  selected: number | null;
  onSelect: (id: number) => void;
  from: Point | null;
  onLocate: (point: Point) => void;
  /** The cart's name for a variant id, to say what a branch is short of. */
  nameOf: (variantId: number) => string;
}) {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';
  const [locating, setLocating] = useState(false);
  const [denied, setDenied] = useState(false);
  const locatable = branches.some((b) => b.latitude !== null && b.longitude !== null);

  const locate = async () => {
    setLocating(true);
    setDenied(false);
    const point = await currentPoint();
    setLocating(false);
    if (point) onLocate(point);
    else setDenied(true);
  };

  return (
    <View style={styles.wrap}>
      {locatable && !from ? (
        <Button variant="secondary" label={t(locating ? 'checkout.locating' : 'checkout.nearMe')} onPress={locate} disabled={locating} style={desktop && styles.capped} />
      ) : null}
      {denied ? <Text style={styles.note}>{t('checkout.locationDenied')}</Text> : null}
      {branches.every((b) => b.missing.length > 0) ? <Text style={styles.warn}>{t('checkout.noBranch')}</Text> : null}
      <View style={[styles.cards, desktop && styles.cardsRow]}>
        {sortByDistance(branches, from).map((b, i) => {
          const km = away(b, from);
          const short = b.missing.length > 0;

          return (
            <FadeInUp key={b.id} delay={stagger(i, 50)} style={desktop ? styles.half : undefined}>
              <SelectCard compact disabled={short} selected={b.id === selected} onPress={() => onSelect(b.id)} icon={<ShopFrontIcon size={26} />}>
                <Text style={styles.title}>{b.name}</Text>
                {[b.city, b.address].some(Boolean) ? <Text style={styles.small}>{[b.city, b.address].filter(Boolean).join('، ')}</Text> : null}
                {b.working_hours ? <Text style={styles.small}>{b.working_hours}</Text> : null}
                {km !== null ? <Text style={styles.small}>{t('checkout.distance', { km: km < 10 ? km.toFixed(1) : Math.round(km) })}</Text> : null}
                <Text style={short ? styles.warn : styles.ok}>
                  {short ? t('checkout.missing', { names: [...new Set(b.missing.map(nameOf))].join('، ') }) : t('checkout.available')}
                </Text>
              </SelectCard>
            </FadeInUp>
          );
        })}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 10 },
  cards: { gap: 10 },
  cardsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  half: { width: '48.8%' },
  capped: { width: '100%', maxWidth: 360, alignSelf: 'flex-start' },
  title: { fontSize: 15, fontWeight: '700', color: colors.foreground },
  small: { fontSize: 13, color: colors.muted },
  note: { fontSize: 13, color: colors.muted },
  ok: { fontSize: 13, fontWeight: '600', color: colors.navy },
  warn: { fontSize: 13, color: colors.danger },
});
