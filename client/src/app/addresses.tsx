import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, Alert, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Field from '@/components/Field';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { ApiError, createAddress, deleteAddress, getAddresses, updateAddress, type Address, type AddressInput } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

const emptyForm: AddressInput = { label: '', city: '', district: '', street: '', notes: '' };

export default function AddressesScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const [items, setItems] = useState<Address[] | null>(null);
  const [editing, setEditing] = useState<{ id: number | null; form: AddressInput } | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [failed, setFailed] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = useCallback(
    () =>
      getAddresses().then(
        (list) => {
          setItems(list);
          setFailed(false);
        },
        () => setFailed(true),
      ),
    [],
  );

  useEffect(() => {
    if (status === 'signedOut') router.replace('/account');
    if (status === 'signedIn') void load();
  }, [status, load]);

  const save = async () => {
    if (!editing) return;
    setBusy(true);
    setErrors({});
    try {
      const input = { ...editing.form, is_default: editing.form.is_default || undefined };
      if (editing.id === null) await createAddress(input);
      else await updateAddress(editing.id, input);
      setEditing(null);
      await load();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors(e.errors);
      else setFailed(true);
    } finally {
      setBusy(false);
    }
  };

  const remove = (id: number) => {
    const run = async () => {
      await deleteAddress(id).catch(() => setFailed(true));
      await load();
    };
    if (Platform.OS === 'web') {
      if (globalThis.confirm?.(t('addresses.confirmDelete'))) void run();
    } else {
      Alert.alert(t('addresses.confirmDelete'), undefined, [
        { text: t('addresses.cancel'), style: 'cancel' },
        { text: t('addresses.delete'), style: 'destructive', onPress: () => void run() },
      ]);
    }
  };

  const set = (key: keyof AddressInput) => (value: string) => setEditing((cur) => cur && { ...cur, form: { ...cur.form, [key]: value } });
  const err = (key: string) => errors[key]?.[0] ?? null;

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <View style={styles.column}>
          <BackButton />
          <Text style={styles.title}>{t('addresses.title')}</Text>
          {failed ? <Text style={styles.error}>{t('account.error')}</Text> : null}
          {editing ? (
            <View style={styles.gap}>
              <Field label={t('addresses.label')} value={editing.form.label ?? ''} onChangeText={set('label')} error={err('label')} />
              <Field label={t('addresses.city')} value={editing.form.city} onChangeText={set('city')} error={err('city')} />
              <Field label={t('addresses.district')} value={editing.form.district ?? ''} onChangeText={set('district')} error={err('district')} />
              <Field label={t('addresses.street')} value={editing.form.street} onChangeText={set('street')} error={err('street')} />
              <Field label={t('addresses.notes')} value={editing.form.notes ?? ''} onChangeText={set('notes')} error={err('notes')} multiline />
              <Button label={t('addresses.save')} onPress={save} disabled={busy || !editing.form.city.trim() || !editing.form.street.trim()} />
              <Button variant="secondary" label={t('addresses.cancel')} onPress={() => { setEditing(null); setErrors({}); }} />
            </View>
          ) : items === null && !failed ? (
            <ActivityIndicator color={colors.navy} />
          ) : (
            <View style={styles.gap}>
              {items?.length === 0 ? <Text style={styles.muted}>{t('addresses.empty')}</Text> : null}
              {items?.map((a) => (
                <View key={a.id} style={styles.card}>
                  <Text style={styles.cardTitle}>{[a.label, a.is_default ? `(${t('addresses.default')})` : null].filter(Boolean).join(' ') || a.city}</Text>
                  <Text style={styles.muted}>{[a.city, a.district, a.street].filter(Boolean).join('، ')}</Text>
                  {a.notes ? <Text style={styles.muted}>{a.notes}</Text> : null}
                  <View style={styles.row}>
                    <Button variant="secondary" label={t('addresses.edit')} style={styles.flex} onPress={() => setEditing({ id: a.id, form: { label: a.label ?? '', city: a.city, district: a.district ?? '', street: a.street, notes: a.notes ?? '', is_default: a.is_default } })} />
                    {!a.is_default ? (
                      <Button variant="secondary" label={t('addresses.makeDefault')} style={styles.flex} onPress={() => void updateAddress(a.id, { city: a.city, street: a.street, district: a.district ?? undefined, label: a.label ?? undefined, notes: a.notes ?? undefined, is_default: true }).then(load).catch(() => setFailed(true))} />
                    ) : null}
                    <Button variant="secondary" label={t('addresses.delete')} style={styles.flex} onPress={() => remove(a.id)} />
                  </View>
                </View>
              ))}
              <Button label={t('addresses.add')} onPress={() => setEditing({ id: null, form: emptyForm })} />
            </View>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { padding: 20, alignItems: 'center' },
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, gap: 16 },
  gap: { gap: 16 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 15, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger },
  card: { gap: 8, padding: 16, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  cardTitle: { fontSize: 16, fontWeight: '600', color: colors.navy, textAlign: 'auto' },
  row: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
  flex: { flexGrow: 1, flexBasis: 90, paddingHorizontal: 8 },
});
