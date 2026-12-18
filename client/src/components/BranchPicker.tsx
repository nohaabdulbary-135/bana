import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { ShopFrontIcon } from '@/components/icons';
import { FadeInUp, stagger } from '@/components/motion';
import SelectCard from '@/components/SelectCard';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import type { CheckoutBranch } from '@/lib/api';
import { colors } from '@/theme/colors';

/** The customer chooses the branch; one short of something in the cart says what, so they can pick another. */
export default function BranchPicker({ branches, selected, onSelect, nameOf }: {
  branches: CheckoutBranch[];
  selected: number | null;
  onSelect: (id: number) => void;
  /** The cart's name for a variant id, to say what a branch is short of. */
  nameOf: (variantId: number) => string;
}) {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';
  const missingNames = (b: CheckoutBranch) => [...new Set(b.missing.map(nameOf))].join('، ');
  const chosen = branches.find((b) => b.id === selected);

  return (
    <View style={styles.wrap}>
      <View style={[styles.cards, desktop && styles.cardsRow]}>
        {branches.map((b, i) => (
          <FadeInUp key={b.id} delay={stagger(i, 50)} style={desktop ? styles.half : undefined}>
            <SelectCard compact selected={b.id === selected} onPress={() => onSelect(b.id)} icon={<ShopFrontIcon size={26} />}>
              <Text style={styles.title}>{b.name}</Text>
              {[b.city, b.address].some(Boolean) ? <Text style={styles.small}>{[b.city, b.address].filter(Boolean).join('، ')}</Text> : null}
              {b.working_hours ? <Text style={styles.small}>{b.working_hours}</Text> : null}
              {b.missing.length > 0 ? <Text style={styles.warn}>{t('checkout.missing', { names: missingNames(b) })}</Text> : null}
            </SelectCard>
          </FadeInUp>
        ))}
      </View>
      {chosen && chosen.missing.length > 0 ? (
        <FadeInUp key={chosen.id} distance={4} duration={200}>
          <Text style={styles.warn}>{t('checkout.chooseOther', { names: missingNames(chosen) })}</Text>
        </FadeInUp>
      ) : null}
      {!chosen ? <Text style={styles.small}>{t('checkout.chooseBranch')}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 10 },
  cards: { gap: 10 },
  cardsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  half: { width: '48.8%' },
  title: { fontSize: 15, fontWeight: '700', color: colors.foreground },
  small: { fontSize: 13, color: colors.muted },
  warn: { fontSize: 13, color: colors.danger },
});
