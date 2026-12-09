import * as ImagePicker from 'expo-image-picker';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ActivityIndicator, Alert, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Field from '@/components/Field';
import Text from '@/components/Text';
import { CONTENT_MAX_WIDTH } from '@/hooks/useBreakpoint';
import { ApiError, createPrescription, deletePrescription, getPrescriptions, type Prescription } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

type Eye = { sph: string; cyl: string; axis: string };
const emptyEye: Eye = { sph: '', cyl: '', axis: '' };
type Form = { label: string; right: Eye; left: Eye; pd: string; image: { uri: string; name: string; type: string } | null };
const emptyForm: Form = { label: '', right: emptyEye, left: emptyEye, pd: '', image: null };

const num = (v: string) => (v.trim() === '' ? null : Number(v.replace(',', '.')));
const hasValues = (f: Form) => f.right.sph.trim() !== '' && f.left.sph.trim() !== '';

/** Prescriptions are medical data: kept only on the server, this screen holds the values in component state while typing. */
export default function PrescriptionsScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const params = useLocalSearchParams<{ new?: string }>();
  const [items, setItems] = useState<Prescription[] | null>(null);
  // Arriving with ?new=1 (home button, lens step) opens the add form straight away, photo first.
  const [form, setForm] = useState<Form | null>(params.new === '1' ? emptyForm : null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    () =>
      getPrescriptions().then(
        (list) => {
          setItems(list);
          setError(null);
        },
        () => setError(t('prescriptions.error')),
      ),
    [t],
  );

  useEffect(() => {
    if (status === 'signedOut') router.replace('/account');
    if (status === 'signedIn') void load();
  }, [status, load]);

  const pick = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 });
    const asset = res.canceled ? null : res.assets[0];
    if (asset) setForm((f) => f && { ...f, image: { uri: asset.uri, name: asset.fileName ?? 'prescription.jpg', type: asset.mimeType ?? 'image/jpeg' } });
  };

  const setEye = (side: 'right' | 'left', key: keyof Eye) => (value: string) => setForm((f) => f && { ...f, [side]: { ...f[side], [key]: value } });

  const save = async () => {
    if (!form) return;
    if (!hasValues(form) && !form.image) return setError(t('prescriptions.needData'));
    setBusy(true);
    setError(null);
    try {
      const eye = (e: Eye) => ({ sph: num(e.sph), cyl: num(e.cyl), axis: num(e.axis) });
      await createPrescription({
        label: form.label.trim() || undefined,
        ...(hasValues(form) ? { right: eye(form.right), left: eye(form.left), ...(num(form.pd) !== null ? { pd: num(form.pd) as number } : {}) } : {}),
        image: form.image ?? undefined,
      });
      setForm(null);
      await load();
    } catch (e) {
      setError(e instanceof ApiError && e.status === 422 ? (e.serverMessage ?? t('prescriptions.invalid')) : t('prescriptions.error'));
    } finally {
      setBusy(false);
    }
  };

  const remove = (id: number) => {
    const run = () => void deletePrescription(id).then(load, () => setError(t('prescriptions.error')));
    if (Platform.OS === 'web') {
      if (globalThis.confirm?.(t('prescriptions.confirmDelete'))) run();
    } else {
      Alert.alert(t('prescriptions.confirmDelete'), undefined, [
        { text: t('addresses.cancel'), style: 'cancel' },
        { text: t('prescriptions.delete'), style: 'destructive', onPress: run },
      ]);
    }
  };

  const eyeFields = (side: 'right' | 'left', eye: Eye) => (
    <View style={styles.gap}>
      <Text style={styles.label}>{t(`prescriptions.${side}`)}</Text>
      <View style={styles.row}>
        {(['sph', 'cyl', 'axis'] as const).map((key) => (
          <View key={key} style={styles.third}>
            <Field label={t(`prescriptions.${key}`)} value={eye[key]} onChangeText={setEye(side, key)} keyboardType="numbers-and-punctuation" />
          </View>
        ))}
      </View>
    </View>
  );

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <View style={[styles.column, styles.gap]}>
          <BackButton fallback="/account" />
          <Text style={styles.title}>{t('prescriptions.title')}</Text>
          <Text style={styles.muted}>{t('prescriptions.hint')}</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          {form ? (
            <View style={styles.gap}>
              <Button label={form.image ? t('prescriptions.removeImage') : t('prescriptions.pickImage')} variant={form.image ? 'secondary' : 'primary'} onPress={form.image ? () => setForm({ ...form, image: null }) : pick} />
              {form.image ? <Text style={styles.muted}>{t('prescriptions.imageChosen')}</Text> : <Text style={styles.muted}>{t('prescriptions.photoOrValues')}</Text>}
              <Field label={t('prescriptions.label')} value={form.label} onChangeText={(v) => setForm({ ...form, label: v })} />
              {eyeFields('right', form.right)}
              {eyeFields('left', form.left)}
              <Field label={t('prescriptions.pd')} value={form.pd} onChangeText={(v) => setForm({ ...form, pd: v })} keyboardType="numbers-and-punctuation" />
              <Text style={styles.muted}>{t('prescriptions.disclaimer')}</Text>
              <Button label={t('prescriptions.save')} onPress={save} disabled={busy} />
              <Button variant="secondary" label={t('addresses.cancel')} onPress={() => { setForm(null); setError(null); }} />
            </View>
          ) : items === null && !error ? (
            <ActivityIndicator color={colors.navy} />
          ) : (
            <View style={styles.gap}>
              {items?.length === 0 ? <Text style={styles.muted}>{t('prescriptions.none')}</Text> : null}
              {items?.map((p) => (
                <View key={p.id} style={styles.card}>
                  <Text style={styles.cardTitle}>{p.label || t('prescriptions.untitled', { id: p.id })}</Text>
                  <Text style={styles.muted}>
                    {p.status_label}
                    {p.has_image ? ` · ${t('prescriptions.hasImage')}` : ''}
                  </Text>
                  {p.review_notes ? <Text style={styles.error}>{p.review_notes}</Text> : null}
                  <Button variant="secondary" label={t('prescriptions.delete')} onPress={() => remove(p.id)} />
                </View>
              ))}
              <Button label={t('prescriptions.add')} onPress={() => setForm(emptyForm)} />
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
  column: { width: '100%', maxWidth: CONTENT_MAX_WIDTH },
  gap: { gap: 14 },
  row: { flexDirection: 'row', gap: 8 },
  third: { flex: 1 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy, textAlign: 'auto' },
  label: { fontSize: 15, fontWeight: '600', color: colors.navy, textAlign: 'auto' },
  muted: { fontSize: 14, color: colors.muted, textAlign: 'auto' },
  error: { fontSize: 14, color: colors.danger, textAlign: 'auto' },
  card: { gap: 8, padding: 16, borderRadius: 12, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  cardTitle: { fontSize: 16, fontWeight: '600', color: colors.navy, textAlign: 'auto' },
});
