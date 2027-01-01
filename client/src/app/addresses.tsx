import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert, Animated, Easing, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import Button from '@/components/Button';
import Chip from '@/components/Chip';
import Field from '@/components/Field';
import { CheckIcon, MapPinIcon, PencilIcon, PlusIcon, TrashIcon } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import ScreenHeader from '@/components/ScreenHeader';
import StateView from '@/components/StateView';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, createAddress, deleteAddress, getAddresses, getCheckoutOptions, updateAddress, type Address, type AddressInput } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

const useNative = Platform.OS !== 'web';
const emptyForm: AddressInput = { label: '', city: '', district: '', street: '', notes: '', is_default: false };
const toInput = (a: Address): AddressInput => ({ label: a.label ?? '', city: a.city, district: a.district ?? '', street: a.street, notes: a.notes ?? '', is_default: a.is_default });

/** Confirms a destructive action the platform's way (browser confirm on web, alert sheet on devices). */
function confirmDelete(message: string, cancel: string, ok: string): Promise<boolean> {
  if (Platform.OS === 'web') return Promise.resolve(Boolean(globalThis.confirm?.(message)));
  return new Promise((resolve) =>
    Alert.alert(message, undefined, [
      { text: cancel, style: 'cancel', onPress: () => resolve(false) },
      { text: ok, style: 'destructive', onPress: () => resolve(true) },
    ]),
  );
}

export default function AddressesScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const [items, setItems] = useState<Address[] | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [editing, setEditing] = useState<{ id: number | null; form: AddressInput } | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  // Save/delete/default failures; a reload never clears it, so the message stays until the next action.
  const [actionError, setActionError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // The cities the shop delivers to; empty means the customer types any city.
  const [cities, setCities] = useState<string[]>([]);

  const load = useCallback(
    () =>
      getAddresses().then(
        (list) => {
          setItems(list);
          setLoadFailed(false);
        },
        () => setLoadFailed(true),
      ),
    [],
  );

  useEffect(() => {
    if (status === 'signedOut') router.replace({ pathname: '/account', params: { next: '/addresses' } });
    if (status === 'signedIn') {
      void load();
      // Without the list the city is typed, and the order itself still checks it.
      getCheckoutOptions().then((options) => setCities(options.delivery?.cities ?? []), () => {});
    }
  }, [status, load]);

  const save = async () => {
    if (!editing) return;
    setBusy(true);
    setErrors({});
    setActionError(null);
    try {
      const input = { ...editing.form, is_default: editing.form.is_default || undefined };
      if (editing.id === null) await createAddress(input);
      else await updateAddress(editing.id, input);
      setEditing(null);
      await load();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors(e.errors);
      else setActionError(t('addresses.saveFailed'));
    } finally {
      setBusy(false);
    }
  };

  /** Resolves true once the server deleted it; the card then animates out before the list reloads. */
  const remove = async (id: number): Promise<boolean> => {
    if (!(await confirmDelete(t('addresses.confirmDelete'), t('addresses.cancel'), t('addresses.delete')))) return false;
    setActionError(null);
    try {
      await deleteAddress(id);
      return true;
    } catch {
      setActionError(t('addresses.deleteFailed'));
      return false;
    }
  };

  const makeDefault = (a: Address) => {
    setActionError(null);
    void updateAddress(a.id, { ...toInput(a), is_default: true }).then(load, () => setActionError(t('addresses.saveFailed')));
  };

  const set = (key: keyof AddressInput) => (value: string) => setEditing((cur) => cur && { ...cur, form: { ...cur.form, [key]: value } });
  const err = (key: string) => errors[key]?.[0] ?? null;
  const startAdd = () => {
    setErrors({});
    setActionError(null);
    setEditing({ id: null, form: emptyForm });
  };

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentWide]} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
          <View style={[styles.inner, desktop && styles.innerWide]}>
            <ScreenHeader title={t('addresses.title')} back="/account" />
            {actionError ? (
              <FadeInUp distance={4} duration={200}>
                <Text style={styles.error}>{actionError}</Text>
              </FadeInUp>
            ) : null}

            {editing ? (
              <FadeInUp key={editing.id ?? 'new'} distance={12} style={[styles.formCard, desktop && styles.formCardWide]}>
                <View style={styles.formHead}>
                  <View style={styles.tile}>
                    <MapPinIcon size={26} />
                  </View>
                  <Text style={styles.formTitle}>{t(editing.id === null ? 'addresses.addTitle' : 'addresses.editTitle')}</Text>
                </View>
                <Field label={t('addresses.label')} value={editing.form.label ?? ''} onChangeText={set('label')} error={err('label')} />
                {cities.length > 0 ? (
                  <View style={styles.cityBlock}>
                    <Text style={styles.cityLabel}>{t('addresses.city')}</Text>
                    <View style={styles.cityChips}>
                      {cities.map((city) => (
                        <Chip key={city} label={city} selected={editing.form.city === city} onPress={() => set('city')(city)} />
                      ))}
                    </View>
                    {err('city') ? <Text style={styles.error}>{err('city')}</Text> : <Text style={styles.small}>{t('addresses.cityHint')}</Text>}
                  </View>
                ) : null}
                <View style={[styles.gap, desktop && styles.fieldsRow]}>
                  {cities.length === 0 ? <View style={desktop ? styles.flex : undefined}>
                    <Field label={t('addresses.city')} value={editing.form.city} onChangeText={set('city')} error={err('city')} autoComplete="postal-address-locality" />
                  </View> : null}
                  <View style={desktop ? styles.flex : undefined}>
                    <Field label={t('addresses.district')} value={editing.form.district ?? ''} onChangeText={set('district')} error={err('district')} />
                  </View>
                </View>
                <Field label={t('addresses.street')} value={editing.form.street} onChangeText={set('street')} error={err('street')} autoComplete="street-address" />
                <Field label={t('addresses.notes')} value={editing.form.notes ?? ''} onChangeText={set('notes')} error={err('notes')} multiline style={styles.notes} />
                <View style={styles.chipRow}>
                  <Chip
                    label={t('addresses.makeDefault')}
                    selected={Boolean(editing.form.is_default)}
                    icon={(color) => <CheckIcon size={16} color={color} />}
                    onPress={() => setEditing((cur) => cur && { ...cur, form: { ...cur.form, is_default: !cur.form.is_default } })}
                  />
                </View>
                <View style={styles.actions}>
                  <Button label={t('addresses.save')} onPress={save} disabled={busy || !(cities.length > 0 ? cities.includes(editing.form.city) : editing.form.city.trim()) || !editing.form.street.trim()} style={styles.flex} />
                  <Button variant="secondary" label={t('addresses.cancel')} onPress={() => { setEditing(null); setErrors({}); }} />
                </View>
              </FadeInUp>
            ) : loadFailed && items === null ? (
              <StateView title={t('common.loadError')} action={{ label: t('common.retry'), onPress: () => void load() }} />
            ) : items === null ? (
              <View style={[styles.list, desktop && styles.grid]}>
                {[0, 1].map((i) => (
                  <Skeleton key={i} style={[styles.skeleton, desktop && styles.cell]} />
                ))}
              </View>
            ) : items.length === 0 ? (
              <StateView title={t('addresses.empty')} hint={t('addresses.emptyHint')} action={{ label: t('addresses.add'), onPress: startAdd }} />
            ) : (
              <>
                <View style={[styles.list, desktop && styles.grid]}>
                  {items.map((a, i) => (
                    <FadeInUp key={a.id} delay={stagger(i, 60)} style={desktop ? styles.cell : undefined}>
                      <AddressCard
                        address={a}
                        onEdit={() => { setErrors({}); setActionError(null); setEditing({ id: a.id, form: toInput(a) }); }}
                        onMakeDefault={() => makeDefault(a)}
                        onDelete={() => remove(a.id)}
                        onGone={() => void load()}
                      />
                    </FadeInUp>
                  ))}
                </View>
                <FadeInUp delay={stagger(items.length, 60)}>
                  <Button label={t('addresses.add')} icon={<PlusIcon size={18} color={colors.background} />} onPress={startAdd} style={styles.addBtn} />
                </FadeInUp>
              </>
            )}
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

/** One saved address; after a confirmed delete it slides out, then the list reloads. */
function AddressCard({
  address: a,
  onEdit,
  onMakeDefault,
  onDelete,
  onGone,
}: {
  address: Address;
  onEdit: () => void;
  onMakeDefault: () => void;
  onDelete: () => Promise<boolean>;
  onGone: () => void;
}) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const out = useAnimValue(0);
  const [leaving, setLeaving] = useState(false);

  const remove = async () => {
    setLeaving(true);
    if (!(await onDelete())) return setLeaving(false);
    if (reduced) return onGone();
    Animated.timing(out, { toValue: 1, duration: 260, easing: Easing.in(Easing.cubic), useNativeDriver: useNative }).start(onGone);
  };

  return (
    <Animated.View
      style={[
        styles.card,
        a.is_default && styles.cardDefault,
        {
          opacity: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0] }),
          // Leaves towards the reading end (left in Arabic).
          transform: [{ translateX: out.interpolate({ inputRange: [0, 1], outputRange: [0, -60] }) }, { scale: out.interpolate({ inputRange: [0, 1], outputRange: [1, 0.96] }) }],
        },
      ]}>
      <View style={styles.cardHead}>
        <View style={[styles.tile, a.is_default && styles.tileOnTint]}>
          <MapPinIcon size={24} />
        </View>
        <View style={styles.flex}>
          <View style={styles.titleRow}>
            <Text style={styles.cardTitle}>{a.label || a.city}</Text>
            {a.is_default ? <Text style={styles.defaultChip}>{t('addresses.default')}</Text> : null}
          </View>
          <Text style={styles.muted}>{[a.city, a.district, a.street].filter(Boolean).join('، ')}</Text>
          {a.notes ? <Text style={styles.small}>{a.notes}</Text> : null}
        </View>
      </View>
      <View style={styles.cardActions}>
        <PressableScale style={styles.action} onPress={onEdit} disabled={leaving} accessibilityRole="button">
          <PencilIcon size={18} />
          <Text style={styles.actionText}>{t('addresses.edit')}</Text>
        </PressableScale>
        {!a.is_default ? (
          <PressableScale style={styles.action} onPress={onMakeDefault} disabled={leaving} accessibilityRole="button">
            <CheckIcon size={18} />
            <Text style={styles.actionText}>{t('addresses.makeDefault')}</Text>
          </PressableScale>
        ) : null}
        <View style={styles.flex} />
        <PressableScale style={styles.action} onPress={() => void remove()} disabled={leaving} accessibilityRole="button" accessibilityLabel={t('addresses.delete')}>
          <TrashIcon size={18} />
        </PressableScale>
      </View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 40 },
  contentWide: { paddingHorizontal: 24, paddingTop: 24 },
  inner: { width: '100%', maxWidth: 640, alignSelf: 'center', gap: 14 },
  innerWide: { maxWidth: 960 },
  gap: { gap: 14 },
  muted: { fontSize: 14, color: colors.muted, lineHeight: 22 },
  small: { fontSize: 13, color: colors.muted },
  error: { fontSize: 14, color: colors.danger, backgroundColor: 'rgba(220,38,38,0.06)', borderRadius: 12, padding: 12, overflow: 'hidden' },
  tile: { width: 48, height: 48, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  tileOnTint: { backgroundColor: colors.background },
  list: { gap: 12 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 16 },
  cell: { width: '48.8%' },
  skeleton: { height: 132, borderRadius: 16 },
  card: { gap: 12, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  cardDefault: { borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.06)' },
  cardHead: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 2 },
  cardTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  defaultChip: { fontSize: 12, color: colors.navy, backgroundColor: 'rgba(75,195,198,0.18)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 2, overflow: 'hidden' },
  cardActions: { flexDirection: 'row', alignItems: 'center', gap: 4, borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8 },
  action: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 10, borderRadius: 10 },
  actionText: { fontSize: 14, fontWeight: '500', color: colors.navy },
  addBtn: { alignSelf: 'center', minWidth: 240, maxWidth: 360 },
  formCard: { gap: 14 },
  formCardWide: { width: '100%', maxWidth: 600, alignSelf: 'center', padding: 28, borderRadius: 20, borderWidth: 1, borderColor: colors.border },
  formHead: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 4 },
  formTitle: { fontSize: 18, fontWeight: '700', color: colors.navy },
  fieldsRow: { flexDirection: 'row' },
  notes: { minHeight: 80, paddingTop: 12, textAlignVertical: 'top' },
  cityBlock: { gap: 8 },
  cityLabel: { fontSize: 14, color: colors.navy, fontWeight: '500' },
  cityChips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chipRow: { flexDirection: 'row' },
  actions: { flexDirection: 'row', gap: 10 },
});
