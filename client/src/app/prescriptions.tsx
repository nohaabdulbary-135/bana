import * as ImagePicker from 'expo-image-picker';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Alert, Image, Platform, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { BlinkEmpty, CartSuccess, ScanPrescription } from '@/components/animations/BanaLottie';
import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import Field from '@/components/Field';
import { CameraIcon, CheckIcon, ClockIcon, CloseIcon, EyeIcon, InfoIcon, PencilIcon, PlusIcon, PrescriptionIcon, RulerIcon, TrashIcon } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger } from '@/components/motion';
import Stepper from '@/components/Stepper';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { ApiError, createPrescription, deletePrescription, getPrescriptions, type Prescription } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { colors } from '@/theme/colors';

// Powers are stepped (always valid numbers); AXIS and PD are typed, so they stay strings until validated.
type Eye = { sph: number; cyl: number; axis: string; add: number };
type Side = 'right' | 'left';
type Picked = { uri: string; name: string; type: string };
type Form = { label: string; right: Eye; left: Eye; pd: string; image: Picked | null; withValues: boolean };
type Errors = Partial<Record<'rightAxis' | 'leftAxis' | 'pd', true>>;

const emptyEye: Eye = { sph: 0, cyl: 0, axis: '', add: 0 };
const emptyForm: Form = { label: '', right: emptyEye, left: emptyEye, pd: '', image: null, withValues: false };
const LIST_MAX = 960;
const FORM_MAX = 640;

/** Field errors for typed values (empty = valid). Steppers keep SPH −20..+20, CYL −10..+10 and ADD 0..4 in 0.25 steps. */
function validate(f: Form): Errors {
  const errors: Errors = {};
  if (!f.withValues) return errors;
  for (const side of ['right', 'left'] as const) {
    const eye = f[side];
    const axis = Number(eye.axis);
    if (eye.cyl !== 0 && (eye.axis.trim() === '' || !Number.isInteger(axis) || axis < 0 || axis > 180)) errors[`${side}Axis`] = true;
  }
  const pd = Number(f.pd.replace(',', '.'));
  if (f.pd.trim() !== '' && (Number.isNaN(pd) || pd < 45 || pd > 80)) errors.pd = true;
  return errors;
}

if (__DEV__) {
  const eye = (p: Partial<Eye>) => ({ ...emptyEye, ...p });
  const f = (p: Partial<Form>) => ({ ...emptyForm, withValues: true, ...p });
  console.assert(Object.keys(validate(f({}))).length === 0, 'rx: plano is valid');
  console.assert(validate(f({ right: eye({ cyl: -1 }) })).rightAxis, 'rx: CYL needs AXIS');
  console.assert(validate(f({ left: eye({ cyl: 1, axis: '181' }) })).leftAxis, 'rx: AXIS max 180');
  console.assert(!validate(f({ left: eye({ cyl: 1, axis: '90' }) })).leftAxis, 'rx: AXIS ok');
  console.assert(validate(f({ pd: 'abc' })).pd && validate(f({ pd: '30' })).pd && !validate(f({ pd: '62' })).pd, 'rx: PD range');
}

/** Server validation → our own copy; never shows raw server text. */
function serverError(e: unknown): string {
  if (!(e instanceof ApiError)) return 'prescriptions.error';
  if (e.status !== 422) return 'prescriptions.error';
  const fields = Object.keys(e.errors);
  if (fields.some((k) => k === 'image')) return 'prescriptions.errors.image';
  if (fields.some((k) => k === 'label')) return 'prescriptions.errors.label';
  if (fields.some((k) => k === 'pd')) return 'prescriptions.errors.pd';
  if (fields.some((k) => k.startsWith('right') || k.startsWith('left'))) return 'prescriptions.errors.values';
  return 'prescriptions.invalid';
}

/** Prescriptions are medical data: kept only on the server, this screen holds the values in component state while typing. */
export default function PrescriptionsScreen() {
  const { t } = useTranslation();
  const { status } = useAuth();
  const desktop = useBreakpoint() === 'desktop';
  const params = useLocalSearchParams<{ new?: string }>();
  const [items, setItems] = useState<Prescription[] | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  // Arriving with ?new=1 (home button, lens step) opens the add form straight away, photo first.
  const [form, setForm] = useState<Form | null>(params.new === '1' ? emptyForm : null);
  const [saved, setSaved] = useState(false);
  const [busy, setBusy] = useState(false);
  const [showErrors, setShowErrors] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    getPrescriptions().then(setItems, () => setLoadFailed(true));
  }, []);
  const retry = () => {
    setLoadFailed(false);
    setItems(null);
    load();
  };

  useEffect(() => {
    if (status === 'signedOut') router.replace('/account');
    if (status === 'signedIn') load();
  }, [status, load]);

  const openForm = () => {
    setForm(emptyForm);
    setSaved(false);
    setShowErrors(false);
    setError(null);
  };
  const closeForm = () => {
    setForm(null);
    setSaved(false);
    setError(null);
  };

  // shortcut: picked photos stay in the picker's cache dir on native (expo-file-system isn't installed to delete them); the OS clears that cache.
  const pick = async () => {
    const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 });
    const asset = res.canceled ? null : res.assets[0];
    if (asset) setForm((f) => f && { ...f, image: { uri: asset.uri, name: asset.fileName ?? 'prescription.jpg', type: asset.mimeType ?? 'image/jpeg' } });
  };

  const save = async () => {
    if (!form) return;
    if (!form.withValues && !form.image) return setError('prescriptions.needData');
    if (Object.keys(validate(form)).length > 0) {
      setShowErrors(true);
      return setError('prescriptions.errors.fix');
    }
    setBusy(true);
    setError(null);
    try {
      const eye = (e: Eye) => ({ sph: e.sph, cyl: e.cyl, axis: e.cyl !== 0 ? Number(e.axis) : null, add: e.add !== 0 ? e.add : null });
      const pd = form.pd.trim() === '' ? undefined : Number(form.pd.replace(',', '.'));
      await createPrescription({
        label: form.label.trim() || undefined,
        ...(form.withValues ? { right: eye(form.right), left: eye(form.left), ...(pd !== undefined ? { pd } : {}) } : {}),
        image: form.image ?? undefined,
      });
      setSaved(true);
      load();
    } catch (e) {
      setError(serverError(e));
    } finally {
      setBusy(false);
    }
  };

  const remove = (p: Prescription) => {
    const run = () => {
      setItems((list) => list?.filter((x) => x.id !== p.id) ?? null);
      void deletePrescription(p.id).catch(load);
    };
    if (Platform.OS === 'web') {
      if (globalThis.confirm?.(t('prescriptions.confirmDelete'))) run();
    } else {
      Alert.alert(t('prescriptions.confirmDelete'), undefined, [
        { text: t('prescriptions.cancel'), style: 'cancel' },
        { text: t('prescriptions.delete'), style: 'destructive', onPress: run },
      ]);
    }
  };

  const header = (title: string, action?: ReactNode) => (
    <FadeInUp style={styles.header}>
      <BackButton fallback="/account" />
      <Text style={[styles.title, styles.flex]}>{title}</Text>
      {action}
    </FadeInUp>
  );

  if (form) {
    return (
      <SafeAreaView style={styles.safe}>
        <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentDesktop]} keyboardShouldPersistTaps="handled">
          <View style={[styles.column, { maxWidth: FORM_MAX }]}>
            {header(t(saved ? 'prescriptions.title' : 'prescriptions.formTitle'))}
            {saved ? (
              <FadeInUp style={[styles.card, desktop && styles.cardDesktop, styles.center]}>
                <CartSuccess size={140} />
                <Text style={styles.stateTitle} accessibilityLiveRegion="polite">
                  {t('prescriptions.saved')}
                </Text>
                <Text style={styles.stateText}>{t('prescriptions.savedHint')}</Text>
                <Button label={t('prescriptions.backToList')} onPress={closeForm} style={styles.cappedBtn} />
              </FadeInUp>
            ) : (
              <FormCard
                form={form}
                setForm={setForm}
                errors={showErrors ? validate(form) : {}}
                desktop={desktop}
                pick={pick}
                busy={busy}
                // The 'fix the red fields' hint goes away once they are fixed.
                error={error === 'prescriptions.errors.fix' && Object.keys(validate(form)).length === 0 ? null : error}
                onSave={save}
                onCancel={closeForm}
              />
            )}
          </View>
        </ScrollView>
      </SafeAreaView>
    );
  }

  const addButton = <Button label={t('prescriptions.add')} icon={<PlusIcon size={18} color={colors.background} />} onPress={openForm} style={desktop ? styles.headerBtn : styles.bottomBtn} />;

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentDesktop]}>
        <View style={[styles.column, { maxWidth: LIST_MAX }]}>
          {header(t('prescriptions.title'), desktop && items && items.length > 0 ? addButton : undefined)}
          <FadeInUp delay={60}>
            <Text style={styles.hint}>{t('prescriptions.hint')}</Text>
          </FadeInUp>

          {loadFailed ? (
            <FadeInUp style={styles.center}>
              <BlinkEmpty size={140} />
              <Text style={styles.stateText}>{t('prescriptions.loadError')}</Text>
              <Button variant="secondary" label={t('common.retry')} onPress={retry} style={styles.cappedBtn} />
            </FadeInUp>
          ) : items === null ? (
            <View style={[styles.grid, desktop && styles.gridDesktop]} accessible accessibilityLabel={t('animations.loading')}>
              {[0, 1, 2].map((i) => (
                <FadeInUp key={i} delay={stagger(i, 70)} style={[styles.rxCard, desktop && styles.half]}>
                  <Skeleton style={styles.thumb} />
                  <View style={[styles.flex, styles.skLines]}>
                    <Skeleton style={styles.skTitle} />
                    <Skeleton style={styles.skChip} />
                  </View>
                </FadeInUp>
              ))}
            </View>
          ) : items.length === 0 ? (
            <FadeInUp style={styles.center}>
              <ScanPrescription size={120} />
              <Text style={styles.stateTitle}>{t('prescriptions.emptyTitle')}</Text>
              <Text style={styles.stateText}>{t('prescriptions.emptyHint')}</Text>
              <Button label={t('prescriptions.add')} icon={<PlusIcon size={18} color={colors.background} />} onPress={openForm} style={styles.cappedBtn} />
            </FadeInUp>
          ) : (
            <>
              <View style={[styles.grid, desktop && styles.gridDesktop]}>
                {items.map((p, i) => (
                  <FadeInUp key={p.id} delay={stagger(i, 60)} style={desktop ? styles.half : undefined}>
                    <PrescriptionCard p={p} onDelete={() => remove(p)} />
                  </FadeInUp>
                ))}
              </View>
              {!desktop && <FadeInUp delay={stagger(items.length, 60)}>{addButton}</FadeInUp>}
            </>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const statusStyle = {
  pending: { Icon: ClockIcon, color: colors.warn, bg: 'rgba(217,119,6,0.1)' },
  approved: { Icon: CheckIcon, color: colors.navy, bg: 'rgba(75,195,198,0.15)' },
  rejected: { Icon: InfoIcon, color: colors.danger, bg: 'rgba(220,38,38,0.08)' },
} as const;

/** One saved prescription: never shows the values themselves, only what it holds and where the review is. */
function PrescriptionCard({ p, onDelete }: { p: Prescription; onDelete: () => void }) {
  const { t } = useTranslation();
  const s = statusStyle[p.status] ?? statusStyle.pending;
  const name = p.label || t('prescriptions.untitled', { id: p.id });
  const date = new Date(p.created_at).toLocaleDateString('ar-u-nu-latn', { day: 'numeric', month: 'long', year: 'numeric' });
  return (
    <View style={styles.rxCard}>
      <View style={styles.thumb}>{p.has_image ? <CameraIcon size={26} /> : <PrescriptionIcon size={26} />}</View>
      <View style={[styles.flex, styles.rxBody]}>
        <Text style={styles.rxTitle}>{name}</Text>
        <View style={styles.metaRow}>
          <View style={[styles.chip, { backgroundColor: s.bg }]}>
            <s.Icon size={14} color={s.color} />
            <Text style={[styles.chipText, { color: s.color }]}>{t(`prescriptions.status.${p.status}`)}</Text>
          </View>
          <Text style={styles.meta}>{[p.has_image && t('prescriptions.hasImage'), p.values && t('prescriptions.withValues')].filter(Boolean).join(' · ')}</Text>
        </View>
        <Text style={styles.meta}>{t('prescriptions.addedOn', { date })}</Text>
        {p.review_notes ? (
          <View style={[styles.note, p.status === 'rejected' && styles.noteRejected]}>
            <Text style={styles.noteLabel}>{t('prescriptions.reviewNote')}</Text>
            <Text style={styles.noteText}>{p.review_notes}</Text>
          </View>
        ) : null}
      </View>
      <PressableScale style={styles.iconBtn} onPress={onDelete} accessibilityRole="button" accessibilityLabel={t('prescriptions.deleteA11y', { name })}>
        <TrashIcon size={18} />
      </PressableScale>
    </View>
  );
}

function FormCard({
  form,
  setForm,
  errors,
  desktop,
  pick,
  busy,
  error,
  onSave,
  onCancel,
}: {
  form: Form;
  setForm: (f: (cur: Form | null) => Form | null) => void;
  errors: Errors;
  desktop: boolean;
  pick: () => void;
  busy: boolean;
  error: string | null;
  onSave: () => void;
  onCancel: () => void;
}) {
  const { t } = useTranslation();
  const patch = (p: Partial<Form>) => setForm((f) => f && { ...f, ...p });
  const setEye = (side: Side, p: Partial<Eye>) => setForm((f) => f && { ...f, [side]: { ...f[side], ...p } });

  return (
    <View style={[styles.card, desktop && styles.cardDesktop]}>
      {/* 1. The photo: the easiest path, so it comes first and big. */}
      <FadeInUp delay={60}>
        {form.image ? (
          <View style={styles.picked}>
            <Image source={{ uri: form.image.uri }} style={styles.pickedImage} resizeMode="cover" accessibilityLabel={t('prescriptions.imageChosen')} />
            <View style={[styles.flex, styles.pickedBody]}>
              <View style={styles.rowCenter}>
                <CheckIcon size={18} />
                <Text style={styles.sectionTitle}>{t('prescriptions.imageChosen')}</Text>
              </View>
              <View style={styles.rowCenter}>
                <PressableScale style={styles.smallBtn} onPress={pick} accessibilityRole="button">
                  <CameraIcon size={16} />
                  <Text style={styles.smallBtnText}>{t('prescriptions.changeImage')}</Text>
                </PressableScale>
                <PressableScale style={styles.smallBtn} onPress={() => patch({ image: null })} accessibilityRole="button">
                  <CloseIcon size={16} />
                  <Text style={styles.smallBtnText}>{t('prescriptions.removeImage')}</Text>
                </PressableScale>
              </View>
            </View>
          </View>
        ) : (
          <PressableScale style={styles.upload} onPress={pick} accessibilityRole="button" accessibilityLabel={t('prescriptions.uploadTitle')} accessibilityHint={t('prescriptions.uploadHint')}>
            <View style={styles.uploadIcon}>
              <CameraIcon size={32} />
            </View>
            <Text style={styles.uploadTitle}>{t('prescriptions.uploadTitle')}</Text>
            <Text style={styles.uploadHint}>{t('prescriptions.uploadHint')}</Text>
          </PressableScale>
        )}
      </FadeInUp>

      {/* 2. Or the values, folded until asked for. */}
      <FadeInUp delay={120}>
        <PressableScale
          style={[styles.toggle, form.withValues && styles.toggleOn]}
          onPress={() => patch({ withValues: !form.withValues })}
          accessibilityRole="checkbox"
          accessibilityState={{ checked: form.withValues }}>
          <PencilIcon size={22} />
          <View style={styles.flex}>
            <Text style={styles.sectionTitle}>{t('prescriptions.valuesTitle')}</Text>
            <Text style={styles.meta}>{t('prescriptions.valuesHint')}</Text>
          </View>
          <View style={[styles.checkBox, form.withValues && styles.checkBoxOn]}>{form.withValues ? <CheckIcon size={18} /> : <PlusIcon size={16} />}</View>
        </PressableScale>
      </FadeInUp>

      {form.withValues && (
        <>
          {(['right', 'left'] as const).map((side, i) => {
            const eye = form[side];
            const axisError = errors[`${side}Axis`];
            return (
              <FadeInUp key={side} delay={stagger(i, 80)} style={styles.section}>
                <View style={styles.rowCenter}>
                  <EyeIcon size={20} />
                  <Text style={styles.sectionTitle}>{t(`prescriptions.${side}`)}</Text>
                </View>
                <View style={styles.fields}>
                  <Cell label={t('prescriptions.sph')} desktop={desktop}>
                    <Stepper value={eye.sph} min={-20} max={20} label={`${t('prescriptions.sph')} ${t(`prescriptions.${side}`)}`} onChange={(sph) => setEye(side, { sph })} />
                  </Cell>
                  <Cell label={t('prescriptions.cyl')} desktop={desktop}>
                    <Stepper value={eye.cyl} min={-10} max={10} label={`${t('prescriptions.cyl')} ${t(`prescriptions.${side}`)}`} onChange={(cyl) => setEye(side, { cyl })} />
                  </Cell>
                  <View style={desktop ? styles.cellDesktop : styles.cell}>
                    <Field
                      label={t('prescriptions.axis')}
                      value={eye.cyl === 0 ? '' : eye.axis}
                      editable={eye.cyl !== 0}
                      onChangeText={(axis) => setEye(side, { axis: axis.replace(/[^0-9]/g, '') })}
                      keyboardType="number-pad"
                      maxLength={3}
                      placeholder={eye.cyl === 0 ? '—' : '0–180'}
                      accessibilityLabel={`${t('prescriptions.axis')} ${t(`prescriptions.${side}`)}`}
                      error={axisError ? t('prescriptions.errors.axis') : null}
                      style={[styles.numInput, eye.cyl === 0 && styles.inputOff]}
                    />
                  </View>
                  <Cell label={t('prescriptions.addPower')} desktop={desktop}>
                    <Stepper value={eye.add} min={0} max={4} label={`${t('prescriptions.addPower')} ${t(`prescriptions.${side}`)}`} onChange={(add) => setEye(side, { add })} />
                  </Cell>
                </View>
              </FadeInUp>
            );
          })}
          <FadeInUp delay={200} style={styles.section}>
            <View style={styles.rowCenter}>
              <RulerIcon size={20} />
              <Text style={styles.sectionTitle}>{t('prescriptions.pdTitle')}</Text>
            </View>
            <View style={desktop ? styles.pdDesktop : undefined}>
              <Field
                label={t('prescriptions.pd')}
                value={form.pd}
                onChangeText={(pd) => patch({ pd: pd.replace(/[^0-9.,]/g, '') })}
                keyboardType="decimal-pad"
                maxLength={4}
                placeholder="62"
                error={errors.pd ? t('prescriptions.errors.pd') : null}
                style={styles.numInput}
              />
            </View>
            <Text style={styles.meta}>{t('prescriptions.pdHint')}</Text>
          </FadeInUp>
        </>
      )}

      <FadeInUp delay={160}>
        <Field label={t('prescriptions.label')} placeholder={t('prescriptions.labelPlaceholder')} value={form.label} onChangeText={(label) => patch({ label })} maxLength={100} />
      </FadeInUp>

      {error ? (
        <FadeInUp distance={6} style={styles.errorBox}>
          <InfoIcon size={18} color={colors.danger} />
          <Text style={styles.errorText} accessibilityLiveRegion="polite" role="alert">
            {t(error)}
          </Text>
        </FadeInUp>
      ) : null}

      <Text style={styles.disclaimer}>{t('prescriptions.disclaimer')}</Text>

      <View style={[styles.actions, desktop && styles.actionsDesktop]}>
        <Button label={t(busy ? 'prescriptions.saving' : 'prescriptions.save')} onPress={onSave} disabled={busy} style={desktop ? styles.actionBtn : undefined} />
        <Button variant="secondary" label={t('prescriptions.cancel')} onPress={onCancel} style={desktop ? styles.actionBtn : undefined} />
      </View>
    </View>
  );
}

function Cell({ label, desktop, children }: { label: string; desktop: boolean; children: ReactNode }) {
  return (
    <View style={[desktop ? styles.cellDesktop : styles.cell, styles.cellGap]}>
      <Text style={styles.cellLabel}>{label}</Text>
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  content: { padding: 16, paddingBottom: 40, alignItems: 'center' },
  contentDesktop: { paddingTop: 24 },
  column: { width: '100%', gap: 14 },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  title: { fontSize: 22, fontWeight: '700', color: colors.navy },
  hint: { fontSize: 14, lineHeight: 24, color: colors.muted },
  headerBtn: { minWidth: 180 },
  bottomBtn: { marginTop: 6 },
  center: { alignItems: 'center', gap: 10, paddingVertical: 36, paddingHorizontal: 16 },
  stateTitle: { fontSize: 18, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  stateText: { fontSize: 14, lineHeight: 24, color: colors.muted, textAlign: 'center', maxWidth: 380 },
  cappedBtn: { alignSelf: 'center', minWidth: 200, maxWidth: 360, marginTop: 6 },
  // List
  grid: { gap: 12 },
  gridDesktop: { flexDirection: 'row', flexWrap: 'wrap' },
  half: { width: '49%' },
  rxCard: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  thumb: { width: 56, height: 56, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  rxBody: { gap: 6 },
  rxTitle: { fontSize: 16, fontWeight: '600', color: colors.navy },
  metaRow: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 8 },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: 3, paddingHorizontal: 10, borderRadius: 999 },
  chipText: { fontSize: 12, fontWeight: '500' },
  meta: { fontSize: 12, lineHeight: 20, color: colors.muted },
  note: { marginTop: 4, padding: 10, borderRadius: 12, backgroundColor: colors.surface, gap: 2 },
  noteRejected: { backgroundColor: 'rgba(220,38,38,0.06)' },
  noteLabel: { fontSize: 12, fontWeight: '500', color: colors.navy },
  noteText: { fontSize: 14, lineHeight: 22, color: colors.foreground },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  skLines: { gap: 8, paddingTop: 6 },
  skTitle: { height: 14, width: '50%', borderRadius: 7 },
  skChip: { height: 20, width: 96, borderRadius: 10 },
  // Form
  card: { gap: 16 },
  cardDesktop: { padding: 28, borderRadius: 20, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  upload: { alignItems: 'center', gap: 8, paddingVertical: 28, paddingHorizontal: 20, borderRadius: 18, borderWidth: 2, borderStyle: 'dashed', borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.06)' },
  uploadIcon: { width: 64, height: 64, borderRadius: 32, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
  uploadTitle: { fontSize: 17, fontWeight: '700', color: colors.navy, textAlign: 'center' },
  uploadHint: { fontSize: 13, lineHeight: 22, color: colors.muted, textAlign: 'center', maxWidth: 360 },
  picked: { flexDirection: 'row', gap: 14, padding: 12, borderRadius: 18, borderWidth: 1, borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.06)' },
  pickedImage: { width: 88, height: 88, borderRadius: 12, backgroundColor: colors.border },
  pickedBody: { gap: 10, justifyContent: 'center' },
  rowCenter: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
  smallBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 12, borderRadius: 10, backgroundColor: colors.background, borderWidth: 1, borderColor: colors.border },
  smallBtnText: { fontSize: 13, fontWeight: '500', color: colors.navy },
  toggle: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 16, borderWidth: 1, borderColor: colors.border },
  toggleOn: { borderColor: colors.teal, backgroundColor: 'rgba(75,195,198,0.06)' },
  checkBox: { width: 32, height: 32, borderRadius: 10, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  checkBoxOn: { backgroundColor: colors.background },
  section: { gap: 10, padding: 14, borderRadius: 16, backgroundColor: colors.surface },
  sectionTitle: { fontSize: 15, fontWeight: '600', color: colors.navy },
  fields: { flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -5 },
  cell: { width: '50%', paddingHorizontal: 5, marginBottom: 10 },
  cellDesktop: { width: '25%', paddingHorizontal: 5 },
  cellGap: { gap: 6 },
  cellLabel: { fontSize: 14, color: colors.navy, fontWeight: '500' },
  numInput: { minHeight: 44, textAlign: 'center', writingDirection: 'ltr' },
  inputOff: { opacity: 0.5 },
  pdDesktop: { maxWidth: 200 },
  errorBox: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 12, borderRadius: 12, backgroundColor: 'rgba(220,38,38,0.06)' },
  errorText: { flex: 1, fontSize: 14, color: colors.danger },
  disclaimer: { fontSize: 12, lineHeight: 20, color: colors.muted },
  actions: { gap: 10 },
  actionsDesktop: { flexDirection: 'row' },
  actionBtn: { minWidth: 180 },
});
