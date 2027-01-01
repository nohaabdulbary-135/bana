import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Animated, Easing, Image, ScrollView, StyleSheet, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import AddedToCart from '@/components/AddedToCart';
import { BlinkEmpty, EyeRx, GlassesLoader, LensLayers } from '@/components/animations/BanaLottie';
import BackButton from '@/components/BackButton';
import Button from '@/components/Button';
import ChatHelp from '@/components/ChatHelp';
import Chip from '@/components/Chip';
import ConsentCheck from '@/components/ConsentCheck';
import { BackIcon, CameraIcon, CheckIcon, CloseIcon, FrameIcon, InfoIcon, LensTypeIcon, PencilIcon, PhoneIcon, SavedRxIcon } from '@/components/icons';
import { FadeInUp, PressableScale, Skeleton, stagger, useAnimValue, useReducedMotion } from '@/components/motion';
import Notice from '@/components/Notice';
import Stepper from '@/components/Stepper';
import Text, { FONT_FAMILY } from '@/components/Text';
import { CONTENT_MAX_WIDTH, useBreakpoint } from '@/hooks/useBreakpoint';
import { addonPrice, createPrescription, getLenses, getPrescriptions, getProduct, quoteLens, type Prescription as SavedPrescription, type LensAddon, type LensQuote, type Lenses, type LensType, type ProductDetail } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { cart, type Prescription, MAX_QUANTITY } from '@/lib/cart';
import { estimateLensPrice } from '@/lib/lens';
import { formatPrice } from '@/lib/money';
import { pickPhoto } from '@/lib/pickPhoto';
import { colors } from '@/theme/colors';

type Step = 'type' | 'rx' | 'addons' | 'summary';
type RxMode = 'manual' | 'later' | 'saved';
// AXIS and PD are typed, so they stay strings until validated.
type EyeInput = { sph: number; cyl: number; axis: string; add: number };
type RxInput = { right: EyeInput; left: EyeInput; pd: string };
type QuoteState = { status: 'idle' | 'loading' | 'error' } | { status: 'ready'; quote: LensQuote };

const emptyEye: EyeInput = { sph: 0, cyl: 0, axis: '', add: 0 };
const needsAdd = (type: LensType | undefined) => type?.icon === 'progressive' || type?.icon === 'reading';

/** Field errors for a manually entered prescription (empty object = valid). */
function validateRx(rx: RxInput, withAdd: boolean) {
  const errors: Partial<Record<'rightAxis' | 'leftAxis' | 'rightAdd' | 'leftAdd' | 'pd', 'axis' | 'add' | 'pd'>> = {};
  for (const side of ['right', 'left'] as const) {
    const eye = rx[side];
    const axis = Number(eye.axis);
    if (eye.cyl !== 0 && (eye.axis.trim() === '' || !Number.isInteger(axis) || axis < 0 || axis > 180)) errors[`${side}Axis`] = 'axis';
    if (withAdd && (eye.add < 0.75 || eye.add > 3.5)) errors[`${side}Add`] = 'add';
  }
  const pd = Number(rx.pd);
  if (rx.pd.trim() === '' || Number.isNaN(pd) || pd < 45 || pd > 80) errors.pd = 'pd';
  return errors;
}

/** The prescription as kept in the cart (memory only). */
function toPrescription(rx: RxInput, withAdd: boolean): Prescription {
  const eye = (e: EyeInput) => ({ sph: e.sph, cyl: e.cyl, axis: e.cyl !== 0 ? Number(e.axis) : null, add: withAdd ? e.add : null });
  return { right: eye(rx.right), left: eye(rx.left), pd: Number(rx.pd) };
}

type Data = { product: ProductDetail; lenses: Lenses };

export default function LensesScreen() {
  const { t } = useTranslation();
  const { slug, variant: variantParam, qty } = useLocalSearchParams<{ slug: string; variant?: string; qty?: string }>();
  // Chosen on the product screen: that many identical pairs.
  const quantity = Math.min(Math.max(Math.trunc(Number(qty)) || 1, 1), MAX_QUANTITY);
  const desktop = useBreakpoint() === 'desktop';

  const [data, setData] = useState<Data | null>(null);
  const [failed, setFailed] = useState(false);
  const [typeId, setTypeId] = useState<number | null>(null);
  const [rxMode, setRxMode] = useState<RxMode>('manual');
  // The prescription lives in component state only: never persisted, never logged.
  const [rx, setRx] = useState<RxInput>({ right: emptyEye, left: emptyEye, pd: '' });
  const [consent, setConsent] = useState(false);
  const [showErrors, setShowErrors] = useState(false);
  const [savedId, setSavedId] = useState<{ id: number; label: string } | null>(null);
  const [addonIds, setAddonIds] = useState<number[]>([]);
  const [stepIndex, setStepIndex] = useState(0);
  const [dir, setDir] = useState(1);
  const [quote, setQuote] = useState<QuoteState>({ status: 'idle' });
  const [added, setAdded] = useState(false);
  // Optional photo sent along with typed values; kept in memory until the item is added to the cart.
  const [photo, setPhoto] = useState<{ uri: string; name: string; type: string } | null>(null);
  const [uploading, setUploading] = useState(false);
  const [uploadFailed, setUploadFailed] = useState(false);
  const { status: authStatus } = useAuth();

  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let current = true;
    Promise.all([getProduct(slug), getLenses()])
      .then(([product, lenses]) => current && setData({ product, lenses }))
      .catch(() => current && setFailed(true));
    return () => {
      current = false;
    };
  }, [slug, attempt]);

  const load = () => {
    setFailed(false);
    setAttempt((a) => a + 1);
  };

  const type = data?.lenses.types.find((x) => x.id === typeId);
  const withAdd = needsAdd(type);
  // Required groups (the lens origin) are picked with the lens type; the rest are the optional extras step.
  const requiredGroups = data?.lenses.groups.filter((g) => g.required && data.lenses.addons.some((a) => a.group === g.key)) ?? [];
  const extras = data?.lenses.addons.filter((a) => !requiredGroups.some((g) => g.key === a.group)) ?? [];
  const requiredPicked = requiredGroups.every((g) => data?.lenses.addons.some((a) => a.group === g.key && addonIds.includes(a.id)));
  const steps: Step[] = ['type', ...(type?.requires_prescription ? (['rx'] as const) : []), ...(extras.length ? (['addons'] as const) : []), 'summary'];
  const step = steps[Math.min(stepIndex, steps.length - 1)];
  const errors = validateRx(rx, withAdd);
  const manualRx = type?.requires_prescription && rxMode === 'manual';

  // The server confirms the price each time the summary opens (choices can only change on other steps).
  const fetchQuote = () => {
    if (!type) return;
    setQuote({ status: 'loading' });
    quoteLens({
      lens_type_id: type.id,
      addon_ids: addonIds,
      ...(manualRx ? { prescription: { right: { sph: rx.right.sph, cyl: rx.right.cyl }, left: { sph: rx.left.sph, cyl: rx.left.cyl } } } : {}),
    })
      .then((q) => setQuote({ status: 'ready', quote: q }))
      .catch(() => setQuote({ status: 'error' }));
  };

  const goodbye = useCallback(() => {
    setAdded(false);
    router.navigate('/cart');
  }, []);

  if (!data) {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={[styles.inner, styles.topBar]}>
          <BackButton />
        </View>
        <FadeInUp style={styles.status}>
          {failed ? (
            <>
              <BlinkEmpty size={160} />
              <Text style={styles.muted}>{t('common.loadError')}</Text>
              <Button variant="secondary" label={t('common.retry')} onPress={load} />
            </>
          ) : (
            <GlassesLoader size={120} accessibilityLabel={t('animations.loading')} />
          )}
        </FadeInUp>
      </SafeAreaView>
    );
  }

  const { product, lenses } = data;
  const currency = lenses.currency;
  const variant = product.variants.find((v) => String(v.id) === variantParam) ?? product.variants[0];
  const framePrice = variant?.price ?? product.price;
  const selectedAddons = lenses.addons.filter((a) => addonIds.includes(a.id));

  // Live estimate (server quote replaces it on the summary step).
  const estimate = type && manualRx ? estimateLensPrice(type, rx.right, rx.left) : null;
  const outOfRange = Boolean(manualRx && type && estimate === null);
  const ready = quote.status === 'ready' ? quote.quote : null;
  const lensPrice = ready ? (ready.lens_price ?? ready.price_from) : (estimate ?? type?.price_from ?? 0);
  const addonsPrice = ready ? ready.addons_price : selectedAddons.reduce((s, a) => s + addonPrice(a, type?.id), 0);
  const isFrom = type?.requires_prescription ? (ready ? ready.lens_price === null : rxMode === 'later' || rxMode === 'saved' || outOfRange) : false;
  const total = framePrice + (type ? lensPrice : 0) + addonsPrice;

  const canNext = step === 'type' ? Boolean(type) && requiredPicked : step === 'rx' ? rxMode === 'later' || (rxMode === 'saved' ? savedId !== null : Object.keys(errors).length === 0 && consent) : true;
  // Why "next" cannot go on yet, in the order the screen shows it.
  const missingGroup = requiredGroups.find((g) => !lenses.addons.some((a) => a.group === g.key && addonIds.includes(a.id)));
  const problem = canNext
    ? null
    : step === 'type'
      ? !type
        ? t('lenses.need.type')
        : t('lenses.need.group', { group: missingGroup?.label ?? '' })
      : rxMode === 'saved'
        ? t('lenses.need.saved')
        : Object.keys(errors).length > 0
          ? t('lenses.errors.fix')
          : t('lenses.need.consent');
  const go = (delta: number) => {
    setShowErrors(false);
    const target = Math.max(0, Math.min(steps.length - 1, steps.indexOf(step) + delta));
    setDir(delta);
    setStepIndex(target);
    // A quote is only valid for the choices it was made for: dropped when leaving the summary, fetched on arrival.
    if (steps[target] === 'summary') fetchQuote();
    else setQuote({ status: 'idle' });
  };
  const next = () => {
    if (!canNext) {
      setShowErrors(true);
      return;
    }
    go(1);
  };
  const back = () => (steps.indexOf(step) === 0 ? (router.canGoBack() ? router.back() : router.replace({ pathname: '/product/[slug]', params: { slug } })) : go(-1));

  const toggleAddon = (addon: LensAddon) => {
    const group = lenses.groups.find((g) => g.key === addon.group);
    setAddonIds((ids) => {
      if (ids.includes(addon.id)) return ids.filter((id) => id !== addon.id);
      // Single-pick groups (thickness, tint) replace their current pick.
      const others = group?.multiple ? ids : ids.filter((id) => lenses.addons.find((a) => a.id === id)?.group !== addon.group);
      return [...others, addon.id];
    });
  };

  const addToCart = async () => {
    // Typed values cannot reach this step without the agreement (see canNext).
    if (!type || !variant || !ready || (manualRx && !consent)) return;
    // With a photo, the values and the photo are saved as one prescription and the order points to it.
    let uploaded: { id: number } | null = null;
    if (manualRx && photo) {
      setUploading(true);
      setUploadFailed(false);
      try {
        const { right, left, pd } = toPrescription(rx, withAdd);
        uploaded = await createPrescription({ consent: true, right, left, pd, image: photo });
      } catch {
        setUploadFailed(true);
        return;
      } finally {
        setUploading(false);
      }
    }
    cart.add({
      product: { slug: product.slug, name: product.name, brand: product.brand.name },
      variant: { id: variant.id, color_name: variant.color_name, color_hex: variant.color_hex, image_url: variant.thumb_url ?? product.thumb_url },
      lens: {
        typeId: type.id,
        typeName: type.name,
        icon: type.icon,
        addons: selectedAddons.map((a) => ({ id: a.id, name: a.name })),
        rx: !type.requires_prescription ? null : uploaded ? { mode: 'saved', prescriptionId: uploaded.id, label: t('lenses.photoAttached') } : rxMode === 'later' ? { mode: 'later' } : rxMode === 'saved' && savedId ? { mode: 'saved', prescriptionId: savedId.id, label: savedId.label } : { mode: 'manual', prescription: toPrescription(rx, withAdd), consent: true },
      },
      framePrice,
      lensPrice: ready.lens_price ?? ready.price_from,
      addonsPrice: ready.addons_price,
      estimated: ready.lens_price === null,
      currency,
    }, quantity);
    setAdded(true);
  };

  const price = (v: number) => formatPrice(v, currency);
  const totalLabel = isFrom ? t('lenses.from', { price: price(total * quantity) }) : price(total * quantity);

  const summary = (
    <SummaryCard
      product={product}
      imageUrl={variant?.thumb_url ?? product.thumb_url}
      colorName={variant?.color_name}
      type={type}
      rxLine={!type ? null : !type.requires_prescription ? t('lenses.rxNotNeeded') : rxMode === 'later' ? t('lenses.rxLaterShort') : rxMode === 'saved' ? t('lenses.rxSavedShort') : t('lenses.rxEntered')}
      addons={selectedAddons}
      rows={[
        ...(quantity > 1 ? [{ label: t('cart.quantity'), value: `× ${quantity}` }] : []),
        { label: t('lenses.frame'), value: price(framePrice) },
        { label: t('lenses.lens'), value: type ? (isFrom ? t('lenses.from', { price: price(lensPrice) }) : price(lensPrice)) : '—' },
        { label: t('lenses.addons'), value: addonsPrice ? price(addonsPrice) : t('lenses.none') },
      ]}
      total={totalLabel}
      estimate={step !== 'summary' || quote.status !== 'ready'}
    />
  );

  const content = (
    <FadeInUp key={step} axis="start" distance={dir > 0 ? -40 : 40} duration={320}>
      {step === 'type' && (
        <StepHeader anim={<LensLayers size={84} />} title={t('lenses.typeTitle')} hint={t('lenses.typeHint')}>
          <View style={[styles.cards, desktop && styles.cardsRow]}>
            {lenses.types.map((x, i) => (
              <FadeInUp key={x.id} delay={stagger(i, 70)} style={desktop ? styles.cardHalf : undefined}>
                <SelectCard selected={x.id === typeId} onPress={() => setTypeId(x.id)} icon={<LensTypeIcon icon={x.icon} size={32} />}>
                  <Text style={styles.cardTitle}>{x.name}</Text>
                  {x.description ? <Text style={styles.cardText}>{x.description}</Text> : null}
                  <View style={styles.cardMeta}>
                    <Text style={styles.cardPrice}>{x.price_from > 0 ? t('lenses.from', { price: price(x.price_from) }) : t('lenses.included')}</Text>
                    {x.requires_prescription ? <Text style={styles.tag}>{t('lenses.needsRx')}</Text> : null}
                  </View>
                </SelectCard>
              </FadeInUp>
            ))}
          </View>
          {type &&
            requiredGroups.map((g) => (
              <FadeInUp key={g.key} style={styles.group}>
                <Text style={styles.groupTitle}>{g.label}</Text>
                <View style={[styles.cards, desktop && styles.cardsRow]}>
                  {lenses.addons
                    .filter((a) => a.group === g.key)
                    .map((a, i) => (
                      <FadeInUp key={a.id} delay={stagger(i, 60)} style={desktop ? styles.cardHalf : undefined}>
                        <SelectCard compact selected={addonIds.includes(a.id)} onPress={() => toggleAddon(a)}>
                          <View style={styles.addonRow}>
                            <Text style={[styles.cardTitle, styles.flex]}>{a.name}</Text>
                            <Text style={styles.cardPrice}>{addonPrice(a, type?.id) > 0 ? `+${price(addonPrice(a, type?.id))}` : t('lenses.free')}</Text>
                          </View>
                          {a.description ? <Text style={styles.cardText}>{a.description}</Text> : null}
                        </SelectCard>
                      </FadeInUp>
                    ))}
                </View>
              </FadeInUp>
            ))}
        </StepHeader>
      )}

      {step === 'rx' && (
        <StepHeader anim={<EyeRx size={84} />} title={t('lenses.rxTitle')} hint={t('lenses.rxHint')}>
          <View style={[styles.cards, desktop && styles.cardsRow]}>
            {(
              [
                { key: 'manual', Icon: PencilIcon, title: 'rxManual', hint: 'rxManualHint' },
                { key: 'later', Icon: PhoneIcon, title: 'rxLater', hint: 'rxLaterHint' },
                { key: 'saved', Icon: SavedRxIcon, title: 'rxSaved', hint: 'rxSavedHint' },
              ] as const
            ).map(({ key, Icon, title, hint }, i) => (
              <FadeInUp key={key} delay={stagger(i, 70)} style={desktop ? styles.cardThird : undefined}>
                <SelectCard
                  compact
                  selected={rxMode === key}
                  onPress={() => setRxMode(key)}
                  icon={<Icon size={26} color={colors.navy} />}>
                  <Text style={styles.cardTitle}>{t(`lenses.${title}`)}</Text>
                  <Text style={styles.cardText}>{t(`lenses.${hint}`)}</Text>
                </SelectCard>
              </FadeInUp>
            ))}
          </View>
          {rxMode === 'manual' ? (
            <FadeInUp key="manual" delay={120}>
              <RxForm rx={rx} setRx={setRx} withAdd={withAdd} errors={showErrors ? errors : {}} />
              {outOfRange ? <Text style={styles.warn}>{t('lenses.outOfRange')}</Text> : null}
              <PhotoAttach photo={photo} onChange={setPhoto} signedIn={authStatus === 'signedIn'} />
              <View style={styles.consent}>
                <ConsentCheck checked={consent} onChange={setConsent} error={showErrors} />
              </View>
            </FadeInUp>
          ) : rxMode === 'saved' ? (
            <FadeInUp key="saved" style={styles.note}>
              <SavedPrescriptions selected={savedId} onSelect={setSavedId} />
            </FadeInUp>
          ) : (
            <FadeInUp key="later" style={styles.note}>
              <Text style={styles.noteText}>{t('lenses.rxLaterNote')}</Text>
            </FadeInUp>
          )}
          <ChatHelp />
        </StepHeader>
      )}

      {step === 'addons' && (
        <StepHeader anim={<LensLayers size={84} />} title={t('lenses.addonsTitle')} hint={t('lenses.addonsHint')}>
          {lenses.groups.map((g, gi) => {
            const items = extras.filter((a) => a.group === g.key);
            if (items.length === 0) return null;
            return (
              <FadeInUp key={g.key} delay={stagger(gi, 90)} style={styles.group}>
                <View style={styles.groupHead}>
                  <Text style={styles.groupTitle}>{g.label}</Text>
                  <Text style={styles.muted}>{t(g.multiple ? 'lenses.multiple' : 'lenses.optional')}</Text>
                </View>
                <View style={[styles.cards, desktop && styles.cardsRow]}>
                  {items.map((a) => (
                    <View key={a.id} style={desktop ? styles.cardHalf : undefined}>
                      <SelectCard compact selected={addonIds.includes(a.id)} onPress={() => toggleAddon(a)} multiple={g.multiple}>
                        <View style={styles.addonRow}>
                          <Text style={[styles.cardTitle, styles.flex]}>{a.name}</Text>
                          <Text style={styles.cardPrice}>{addonPrice(a, type?.id) > 0 ? `+${price(addonPrice(a, type?.id))}` : t('lenses.free')}</Text>
                        </View>
                        {a.description ? <Text style={styles.cardText}>{a.description}</Text> : null}
                      </SelectCard>
                    </View>
                  ))}
                </View>
              </FadeInUp>
            );
          })}
        </StepHeader>
      )}

      {step === 'summary' && (
        <StepHeader title={t('lenses.summaryTitle')}>
          {!desktop && summary}
          {quote.status === 'loading' && (
            <View style={styles.quoteRow}>
              <GlassesLoader size={56} />
              <Text style={styles.muted}>{t('lenses.confirming')}</Text>
            </View>
          )}
          {quote.status === 'error' && (
            <View style={styles.quoteRow}>
              <Text style={styles.warn}>{t('lenses.quoteError')}</Text>
              <Button variant="secondary" label={t('common.retry')} onPress={fetchQuote} />
            </View>
          )}
          {ready?.lens_price === null && manualRx ? <Text style={styles.warn}>{t('lenses.outOfRange')}</Text> : null}
          {uploading ? (
            <View style={styles.uploading}>
              <GlassesLoader size={72} accessibilityLabel={t('animations.loading')} />
            </View>
          ) : null}
          {uploadFailed ? <Text style={styles.warn}>{t('lenses.uploadError')}</Text> : null}
          <Text style={styles.privacy}>{type?.requires_prescription && rxMode === 'manual' ? t(photo ? 'lenses.rxSavedWithPhoto' : 'lenses.rxPrivacy') : ''}</Text>
        </StepHeader>
      )}
    </FadeInUp>
  );

  const nav = (
    <View style={styles.nav}>
      {step === 'summary' ? (
        <Button label={t('lenses.addToCart')} onPress={() => void addToCart()} disabled={!ready || uploading} style={styles.flex} />
      ) : (
        <Button label={t('lenses.next')} onPress={next} style={styles.flex} />
      )}
      {steps.indexOf(step) > 0 ? <Button variant="secondary" label={t('lenses.prev')} onPress={back} /> : null}
    </View>
  );

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <View style={[styles.inner, styles.header]}>
        <View style={styles.topBar}>
          <PressableBack onPress={back} />
          <Text style={styles.title}>{t('lenses.title')}</Text>
          <View style={styles.topSpacer} />
        </View>
        <Progress steps={steps} index={steps.indexOf(step)} />
      </View>

      <ScrollView contentContainerStyle={[styles.content, !desktop && styles.contentPhone]} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" automaticallyAdjustKeyboardInsets>
        <View style={[styles.inner, desktop && styles.desktopRow]}>
          <View style={styles.flex}>
            {content}
            {desktop && showErrors && problem ? <Notice text={problem} /> : null}
            {desktop && nav}
          </View>
          {desktop && (
            <FadeInUp axis="start" distance={24} delay={120} style={styles.aside}>
              <Text style={styles.asideTitle}>{t('lenses.summary')}</Text>
              {summary}
            </FadeInUp>
          )}
        </View>
      </ScrollView>

      {!desktop && (
        <View style={styles.bottomBar}>
          {showErrors && problem ? <Notice text={problem} /> : null}
          <View style={styles.bottomTotal}>
            <Text style={styles.muted}>{t('lenses.total')}</Text>
            <FadeInUp key={totalLabel} distance={6} duration={220}>
              <Text style={styles.totalValue}>{totalLabel}</Text>
            </FadeInUp>
          </View>
          {nav}
        </View>
      )}

      {added && <AddedToCart label={t('lenses.added')} onDone={goodbye} />}
    </SafeAreaView>
  );
}

/** An optional prescription photo beside the typed values. Uploading needs an account. */
function PhotoAttach({ photo, onChange, signedIn }: { photo: { uri: string } | null; onChange: (p: { uri: string; name: string; type: string } | null) => void; signedIn: boolean }) {
  const { t } = useTranslation();
  const pick = async () => {
    // A refused photo permission or a picker failure just leaves the photo out.
    const picked = await pickPhoto().catch(() => null);
    if (picked) onChange(picked);
  };

  if (!signedIn) return <Text style={styles.muted}>{t('lenses.attachLogin')}</Text>;

  return (
    <View style={styles.attachRow}>
      <PressableScale style={styles.attach} onPress={() => void pick()} accessibilityRole="button">
        {photo ? <Image source={{ uri: photo.uri }} style={styles.attachThumb} accessibilityLabel={t('lenses.photoAttached')} /> : <CameraIcon size={24} />}
        <View style={styles.flex}>
          <Text style={styles.cardTitle}>{t(photo ? 'lenses.changePhoto' : 'lenses.attachPhoto')}</Text>
          <Text style={styles.cardText}>{t(photo ? 'lenses.photoAttached' : 'lenses.attachPhotoHint')}</Text>
        </View>
      </PressableScale>
      {photo ? (
        <PressableScale style={styles.iconBtn} onPress={() => onChange(null)} accessibilityRole="button" accessibilityLabel={t('lenses.removePhoto')}>
          <CloseIcon size={18} />
        </PressableScale>
      ) : null}
    </View>
  );
}

/** Same look as BackButton, but step-aware: steps back, and leaves the flow from step 1. */
function PressableBack({ onPress }: { onPress: () => void }) {
  const { t } = useTranslation();
  return (
    <PressableScale style={styles.iconBtn} onPress={onPress} accessibilityRole="button" accessibilityLabel={t('product.back')}>
      <BackIcon size={20} />
    </PressableScale>
  );
}

/** Step labels with a teal bar that grows to the current step. */
function Progress({ steps, index }: { steps: Step[]; index: number }) {
  const { t } = useTranslation();
  const reduced = useReducedMotion();
  const progress = useAnimValue((index + 1) / steps.length);
  useEffect(() => {
    // Width can't run on the native driver.
    Animated.timing(progress, { toValue: (index + 1) / steps.length, duration: reduced ? 0 : 420, easing: Easing.out(Easing.cubic), useNativeDriver: false }).start();
  }, [index, steps.length, reduced, progress]);

  return (
    <View accessibilityRole="progressbar" accessibilityLabel={t('lenses.stepOf', { step: index + 1, total: steps.length })}>
      <View style={styles.progressLabels}>
        {steps.map((s, i) => (
          <Text key={s} style={[styles.progressLabel, i <= index && styles.progressLabelOn]}>
            {t(`lenses.steps.${s}`)}
          </Text>
        ))}
      </View>
      <View style={styles.track}>
        <Animated.View style={[styles.bar, { width: progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }) }]} />
      </View>
    </View>
  );
}

function StepHeader({ anim, title, hint, children }: { anim?: ReactNode; title: string; hint?: string; children: ReactNode }) {
  return (
    <View style={styles.step}>
      <View style={styles.stepHead}>
        {anim}
        <View style={styles.flex}>
          <Text style={styles.stepTitle}>{title}</Text>
          {hint ? <Text style={styles.muted}>{hint}</Text> : null}
        </View>
      </View>
      {children}
    </View>
  );
}

/** Selectable card: teal border + check when selected; a single press area (nothing pressable inside). */
function SelectCard({
  selected,
  onPress,
  icon,
  children,
  compact,
  disabled,
  multiple,
}: {
  selected: boolean;
  onPress?: () => void;
  icon?: ReactNode;
  children: ReactNode;
  compact?: boolean;
  disabled?: boolean;
  multiple?: boolean;
}) {
  const reduced = useReducedMotion();
  const on = useAnimValue(selected ? 1 : 0);
  useEffect(() => {
    Animated.timing(on, { toValue: selected ? 1 : 0, duration: reduced ? 0 : 220, easing: Easing.out(Easing.quad), useNativeDriver: false }).start();
  }, [selected, reduced, on]);

  return (
    <PressableScale
      onPress={onPress}
      disabled={disabled}
      accessibilityRole={multiple ? 'checkbox' : 'radio'}
      accessibilityState={{ selected, checked: selected, disabled }}
      style={disabled && styles.disabled}>
      <Animated.View
        style={[
          styles.card,
          compact && styles.cardCompact,
          {
            borderColor: on.interpolate({ inputRange: [0, 1], outputRange: [colors.border, colors.teal] }),
            backgroundColor: on.interpolate({ inputRange: [0, 1], outputRange: ['rgba(75,195,198,0)', 'rgba(75,195,198,0.08)'] }),
          },
        ]}>
        {icon ? <View style={styles.cardIcon}>{icon}</View> : null}
        <View style={styles.flex}>{children}</View>
        <Animated.View style={{ opacity: on, transform: [{ scale: on.interpolate({ inputRange: [0, 1], outputRange: [0.4, 1] }) }] }}>
          <CheckIcon size={22} />
        </Animated.View>
      </Animated.View>
    </PressableScale>
  );
}

/** OD/OS prescription entry: SPH/CYL/ADD steppers in 0.25 steps, AXIS and PD typed. */
function RxForm({
  rx,
  setRx,
  withAdd,
  errors,
}: {
  rx: RxInput;
  setRx: (f: (r: RxInput) => RxInput) => void;
  withAdd: boolean;
  errors: ReturnType<typeof validateRx>;
}) {
  const { t } = useTranslation();
  const [help, setHelp] = useState(false);
  const setEye = (side: 'right' | 'left', patch: Partial<EyeInput>) => setRx((r) => ({ ...r, [side]: { ...r[side], ...patch } }));

  return (
    <View style={styles.rx}>
      {(['right', 'left'] as const).map((side) => {
        const eye = rx[side];
        const axisError = errors[`${side}Axis`];
        const addError = errors[`${side}Add`];
        return (
          <View key={side} style={styles.eye}>
            <Text style={styles.eyeTitle}>{t(side === 'right' ? 'lenses.rightEye' : 'lenses.leftEye')}</Text>
            <View style={styles.fields}>
              <Field label={t('lenses.sph')}>
                <Stepper value={eye.sph} min={-20} max={20} label={t('lenses.sph')} onChange={(sph) => setEye(side, { sph })} />
              </Field>
              <Field label={t('lenses.cyl')}>
                <Stepper value={eye.cyl} min={-6} max={6} label={t('lenses.cyl')} onChange={(cyl) => setEye(side, { cyl })} />
              </Field>
              <Field label={t('lenses.axis')} error={axisError ? t('lenses.errors.axis') : undefined}>
                <TextInput
                  value={eye.cyl === 0 ? '' : eye.axis}
                  editable={eye.cyl !== 0}
                  onChangeText={(axis) => setEye(side, { axis: axis.replace(/[^0-9]/g, '') })}
                  keyboardType="number-pad"
                  maxLength={3}
                  placeholder={eye.cyl === 0 ? '—' : '0–180'}
                  placeholderTextColor={colors.muted}
                  accessibilityLabel={`${t('lenses.axis')} ${t(`lenses.${side}`)}`}
                  style={[styles.input, eye.cyl === 0 && styles.inputOff, axisError && styles.inputError]}
                />
              </Field>
              {withAdd && (
                <Field label={t('lenses.add')} error={addError ? t('lenses.errors.add') : undefined}>
                  <Stepper value={eye.add} min={0} max={3.5} label={t('lenses.add')} onChange={(add) => setEye(side, { add })} />
                </Field>
              )}
            </View>
          </View>
        );
      })}
      <Field label={t('lenses.pd')} error={errors.pd ? t('lenses.errors.pd') : undefined}>
        <TextInput
          value={rx.pd}
          onChangeText={(pd) => setRx((r) => ({ ...r, pd: pd.replace(/[^0-9.]/g, '') }))}
          keyboardType="decimal-pad"
          maxLength={4}
          placeholder="—"
          placeholderTextColor={colors.muted}
          accessibilityLabel={t('lenses.pd')}
          style={[styles.input, styles.pdInput, errors.pd && styles.inputError]}
        />
      </Field>
      {Object.keys(errors).length > 0 ? <Text style={styles.warn}>{t('lenses.errors.fix')}</Text> : null}

      <PressableScale style={styles.helpBtn} onPress={() => setHelp((h) => !h)} accessibilityRole="button" accessibilityState={{ expanded: help }}>
        <InfoIcon size={20} />
        <Text style={styles.link}>{t('lenses.howToRead')}</Text>
      </PressableScale>
      {help && (
        <FadeInUp style={styles.note} distance={8}>
          {(t('lenses.howToReadBody', { returnObjects: true }) as string[]).map((line) => (
            <Text key={line} style={styles.noteText}>
              {line}
            </Text>
          ))}
        </FadeInUp>
      )}
    </View>
  );
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
  return (
    <View style={styles.field}>
      <Text style={styles.fieldLabel}>{label}</Text>
      {children}
      {error ? (
        <FadeInUp distance={4} duration={200}>
          <Text style={styles.fieldError}>{error}</Text>
        </FadeInUp>
      ) : null}
    </View>
  );
}

function SummaryCard({
  product,
  imageUrl,
  colorName,
  type,
  rxLine,
  addons,
  rows,
  total,
  estimate,
}: {
  product: ProductDetail;
  imageUrl: string | null;
  colorName?: string;
  type?: LensType;
  rxLine: string | null;
  addons: LensAddon[];
  rows: { label: string; value: string }[];
  total: string;
  estimate: boolean;
}) {
  const { t } = useTranslation();
  return (
    <View style={styles.summary}>
      <View style={styles.summaryHead}>
        <View style={styles.thumb}>{imageUrl ? <Image source={{ uri: imageUrl }} style={styles.thumbImage} resizeMode="contain" /> : <FrameIcon size={56} />}</View>
        <View style={styles.flex}>
          <Text style={styles.summaryBrand}>{product.brand.name}</Text>
          <Text style={styles.cardTitle}>{product.name}</Text>
          {colorName ? <Text style={styles.muted}>{t('product.color', { name: colorName })}</Text> : null}
        </View>
      </View>
      {type ? (
        <View style={styles.summaryLine}>
          <LensTypeIcon icon={type.icon} size={20} />
          <Text style={styles.summaryText}>{type.name}</Text>
        </View>
      ) : null}
      {rxLine ? (
        <View style={styles.summaryLine}>
          <CheckIcon size={20} />
          <Text style={styles.summaryText}>{rxLine}</Text>
        </View>
      ) : null}
      {addons.length > 0 ? <Text style={styles.muted}>{addons.map((a) => a.name).join('، ')}</Text> : null}
      <View style={styles.divider} />
      {rows.map((r) => (
        <View key={r.label} style={styles.priceLine}>
          <Text style={styles.summaryText}>{r.label}</Text>
          <Text style={styles.priceValue}>{r.value}</Text>
        </View>
      ))}
      <View style={styles.divider} />
      <View style={styles.priceLine}>
        <Text style={styles.totalLabel}>
          {t('lenses.total')}
          {estimate ? ` (${t('lenses.estimate')})` : ''}
        </Text>
        <Text style={styles.totalValue}>{total}</Text>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  uploading: { alignItems: 'center' },
  attachRow: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 10 },
  attach: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 14, borderWidth: 1, borderStyle: 'dashed', borderColor: colors.teal },
  attachThumb: { width: 44, height: 44, borderRadius: 10 },
  safe: { flex: 1, backgroundColor: colors.background },
  inner: { width: '100%', maxWidth: CONTENT_MAX_WIDTH, alignSelf: 'center' },
  header: { paddingHorizontal: 16, paddingBottom: 8, gap: 4 },
  topBar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 10 },
  topSpacer: { width: 40 },
  title: { fontSize: 16, fontWeight: '700', color: colors.navy },
  iconBtn: { width: 40, height: 40, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  progressLabels: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 },
  progressLabel: { fontSize: 12, color: colors.muted },
  progressLabelOn: { color: colors.navy, fontWeight: '500' },
  track: { height: 4, borderRadius: 2, backgroundColor: colors.surface, overflow: 'hidden', flexDirection: 'row' },
  bar: { height: 4, borderRadius: 2, backgroundColor: colors.teal },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 32 },
  contentPhone: { paddingBottom: 170 },
  desktopRow: { flexDirection: 'row', gap: 32, alignItems: 'flex-start' },
  aside: { width: 360, gap: 10 },
  asideTitle: { fontSize: 14, fontWeight: '700', color: colors.navy },
  flex: { flex: 1 },
  step: { gap: 16 },
  stepHead: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  stepTitle: { fontSize: 22, fontWeight: '700', color: colors.navy },
  muted: { fontSize: 13, color: colors.muted },
  cards: { gap: 12 },
  cardsRow: { flexDirection: 'row', flexWrap: 'wrap' },
  cardHalf: { width: '48.5%' },
  cardThird: { flex: 1 },
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1.5, borderRadius: 16, padding: 16 },
  cardCompact: { padding: 12 },
  cardIcon: { width: 52, height: 52, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  cardTitle: { fontSize: 15, fontWeight: '700', color: colors.foreground },
  cardText: { fontSize: 13, color: colors.muted, marginTop: 2 },
  cardMeta: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 6, flexWrap: 'wrap' },
  cardPrice: { fontSize: 13, fontWeight: '700', color: colors.navy },
  tag: { fontSize: 11, color: colors.navy, backgroundColor: colors.surface, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2, overflow: 'hidden' },
  disabled: { opacity: 0.5 },
  addonRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  group: { gap: 10, marginBottom: 8 },
  groupHead: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between' },
  groupTitle: { fontSize: 16, fontWeight: '700', color: colors.navy },
  rx: { gap: 16, marginTop: 8 },
  eye: { borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 14, gap: 10 },
  eyeTitle: { fontSize: 14, fontWeight: '700', color: colors.navy },
  fields: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  field: { gap: 4, minWidth: 140, flexGrow: 1, flexBasis: 140 },
  fieldLabel: { fontSize: 12, fontWeight: '500', color: colors.muted },
  fieldError: { fontSize: 12, color: colors.danger },
  input: {
    height: 44,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: 12,
    fontSize: 15,
    color: colors.foreground,
    fontFamily: FONT_FAMILY.medium,
    textAlign: 'center',
    writingDirection: 'ltr',
  },
  inputOff: { opacity: 0.5 },
  inputError: { borderColor: colors.danger },
  pdInput: { maxWidth: 160 },
  helpBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-start', paddingVertical: 4 },
  link: { fontSize: 14, fontWeight: '500', color: colors.navy, textDecorationLine: 'underline' },
  note: { backgroundColor: colors.surface, borderRadius: 12, padding: 14, gap: 6 },
  noteText: { fontSize: 13, lineHeight: 22, color: colors.foreground },
  warn: { fontSize: 13, color: colors.warn },
  privacy: { fontSize: 12, color: colors.muted },
  consent: { marginTop: 14 },
  quoteRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  summary: { borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 16, gap: 10 },
  summaryHead: { flexDirection: 'row', gap: 12, alignItems: 'center' },
  thumb: { width: 76, height: 56, borderRadius: 12, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  thumbImage: { width: 68, height: 44 },
  summaryBrand: { fontSize: 11, fontWeight: '600', color: colors.muted, writingDirection: 'rtl' },
  summaryLine: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  summaryText: { fontSize: 14, color: colors.foreground },
  divider: { height: 1, backgroundColor: colors.border },
  priceLine: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  priceValue: { fontSize: 14, fontWeight: '500', color: colors.foreground },
  totalLabel: { fontSize: 15, fontWeight: '700', color: colors.navy },
  totalValue: { fontSize: 18, fontWeight: '700', color: colors.navy },
  nav: { flexDirection: 'row', gap: 10, marginTop: 20 },
  bottomBar: {
    position: 'absolute',
    bottom: 0,
    left: 0,
    right: 0,
    backgroundColor: colors.background,
    paddingHorizontal: 16,
    paddingTop: 10,
    paddingBottom: 14,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    shadowColor: colors.navy,
    shadowOpacity: 0.08,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: -4 },
    elevation: 8,
  },
  bottomTotal: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  status: { alignItems: 'center', paddingVertical: 48, gap: 12 },
});

/** Picks one of the signed-in customer's saved prescriptions (rejected ones are hidden). Values stay on the server. */
function SavedPrescriptions({ selected, onSelect }: { selected: { id: number; label: string } | null; onSelect: (value: { id: number; label: string }) => void }) {
  const { t } = useTranslation();
  const { status } = useAuth();
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const [items, setItems] = useState<SavedPrescription[] | null>(null);
  const [failed, setFailed] = useState(false);

  const load = useCallback(() => {
    if (status !== 'signedIn') return;
    setFailed(false);
    void getPrescriptions().then(
      (list) => setItems(list.filter((p) => p.status !== 'rejected')),
      () => setFailed(true),
    );
  }, [status]);
  // Reload on return, so a photo uploaded from the add screen shows up here at once.
  useFocusEffect(load);

  if (status !== 'signedIn') {
    return (
      <View style={{ gap: 10 }}>
        <Text style={styles.noteText}>{t('prescriptions.loginNeeded')}</Text>
        <Button variant="secondary" label={t('checkout.login')} onPress={() => router.push({ pathname: '/account', params: { next: `/product/${slug}/lenses`, back: '1' } })} />
      </View>
    );
  }

  return (
    <View style={{ gap: 10 }}>
      {failed ? (
        <>
          <Text style={styles.warn}>{t('common.loadError')}</Text>
          <Button variant="secondary" label={t('common.retry')} onPress={load} />
        </>
      ) : items === null ? (
        <Skeleton style={{ height: 44, borderRadius: 12 }} />
      ) : items.length === 0 ? (
        <Text style={styles.noteText}>{t('prescriptions.none')}</Text>
      ) : null}
      {items?.map((p) => {
        const label = p.label || t('prescriptions.untitled', { id: p.id });
        return <Chip key={p.id} label={`${label} (${p.status_label})`} selected={selected?.id === p.id} onPress={() => onSelect({ id: p.id, label })} />;
      })}
      <Button label={t('lenses.uploadPhoto')} onPress={() => router.push({ pathname: '/prescriptions', params: { new: '1' } })} />
    </View>
  );
}
