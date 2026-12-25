import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { StyleSheet, View } from 'react-native';

import { CartSuccess, GlassesLoader } from '@/components/animations/BanaLottie';
import Button from '@/components/Button';
import { PaymentIcon } from '@/components/icons';
import { FadeInUp, stagger } from '@/components/motion';
import SelectCard from '@/components/SelectCard';
import Text from '@/components/Text';
import { checkPayment, getCheckoutOptions, type Order, type PaymentMethod } from '@/lib/api';
import { formatPrice } from '@/lib/money';
import { openPayment, usableHere } from '@/lib/pay';
import { colors } from '@/theme/colors';

type Props = {
  order: Order;
  onOrder: (order: Order) => void;
  /** The customer just came back from the payment page. */
  returned?: boolean;
  /** Open this method's page at once: the customer chose it at checkout. */
  autoPay?: string;
};

type Phase = 'idle' | 'opening' | 'checking' | 'done' | 'waiting' | 'failed' | 'error';

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/** Pays what the order asks for now, by any online method, and says how the last attempt ended. */
export default function PayCard({ order, onOrder, returned, autoPay }: Props) {
  const { t } = useTranslation();
  const [methods, setMethods] = useState<PaymentMethod[]>([]);
  const [picked, setPicked] = useState<string | null>(autoPay ?? null);
  // `pay` stays in the address, so a reload or the browser's back button brings it again: open the page only when the
  // order has no attempt yet, otherwise ask how that attempt ended.
  const [first] = useState<'pay' | 'check' | null>(() => (autoPay && order.online_payment === null ? 'pay' : autoPay || returned ? 'check' : null));
  const [phase, setPhase] = useState<Phase>(first === 'pay' ? 'opening' : first === 'check' ? 'checking' : 'idle');
  // Someone who chose cash is offered the online way, not asked for it.
  const [open, setOpen] = useState(Boolean(autoPay || returned || order.deposit_amount > 0));
  const started = useRef(false);
  const number = order.number;

  const check = useCallback(async () => {
    setPhase('checking');
    try {
      // The bank's answer can take a few seconds to arrive.
      for (let i = 0; i < 4; i++) {
        if (i > 0) await wait(2000);
        const fresh = await checkPayment(number);
        onOrder(fresh);
        if (fresh.online_payment !== 'pending') return setPhase(fresh.online_payment === 'paid' ? 'done' : 'failed');
      }
      setPhase('waiting');
    } catch {
      setPhase('waiting');
    }
  }, [number, onOrder]);

  const pay = useCallback(
    async (method: string) => {
      setPhase('opening');
      try {
        const result = await openPayment(number, method);
        // Leaving the page: keep the loader until the browser goes.
        if (result !== 'leaving') await check();
      } catch {
        setPhase('error');
      }
    },
    [number, check],
  );

  useEffect(() => {
    if (!first || started.current) return;
    started.current = true;
    // Started here, not on render: both talk to the server.
    const timer = setTimeout(() => void (first === 'pay' && autoPay ? pay(autoPay) : check()), 0);
    return () => {
      clearTimeout(timer);
      started.current = false;
    };
  }, [first, autoPay, pay, check]);

  useEffect(() => {
    getCheckoutOptions().then(
      (o) => setMethods(o.payment_methods.filter((m) => m.online && usableHere(m))),
      () => undefined,
    );
  }, []);

  // Back from the payment page with the browser's own button: the page is restored as it was left, loader and all.
  useEffect(() => {
    const restored = (e: PageTransitionEvent) => {
      if (e.persisted) void check();
    };
    globalThis.addEventListener?.('pageshow', restored);
    return () => globalThis.removeEventListener?.('pageshow', restored);
  }, [check]);

  if (phase === 'opening' || phase === 'checking') {
    return (
      <FadeInUp style={[styles.card, styles.center]}>
        <GlassesLoader size={96} />
        <Text style={styles.muted}>{t(phase === 'opening' ? 'pay.opening' : 'pay.checking')}</Text>
      </FadeInUp>
    );
  }

  if (phase === 'done') {
    return (
      <FadeInUp fromScale={0.96} style={[styles.card, styles.done]}>
        <View style={styles.row}>
          <CartSuccess size={72} />
          <View style={styles.flex}>
            <Text style={styles.title}>{t('pay.done')}</Text>
            <Text style={styles.muted}>{order.remaining_amount > 0 ? t('pay.doneRest', { amount: formatPrice(order.remaining_amount, order.currency) }) : t('pay.doneAll')}</Text>
          </View>
        </View>
        {order.due_now > 0 ? <Button variant="secondary" label={t('pay.rest')} onPress={() => setPhase('idle')} /> : null}
      </FadeInUp>
    );
  }

  if (phase === 'waiting') {
    return (
      <FadeInUp style={styles.card}>
        <Text style={styles.title}>{t('pay.waiting')}</Text>
        <Text style={styles.muted}>{t('pay.waitingHint')}</Text>
        <Button label={t('pay.checkAgain')} onPress={() => void check()} />
        {/* Left the page without paying. The server asks about the open attempt again before it opens another. */}
        <Button variant="secondary" label={t('pay.retry')} onPress={() => { setOpen(true); setPhase('idle'); }} />
      </FadeInUp>
    );
  }

  if (order.due_now === 0 || methods.length === 0) return null;

  if (!open) {
    return (
      <FadeInUp>
        <Button variant="secondary" label={t('pay.offer')} onPress={() => setOpen(true)} />
      </FadeInUp>
    );
  }

  const chosen = methods.find((m) => m.key === (picked ?? order.payment_method)) ?? methods[0];
  const problem = phase === 'failed' ? t('pay.failed') : phase === 'error' ? t('pay.error') : null;

  return (
    <FadeInUp style={styles.card}>
      <View style={styles.head}>
        <Text style={styles.title}>{t(order.deposit_amount > order.paid_amount ? 'pay.deposit' : 'pay.title')}</Text>
        <Text style={styles.amount}>{formatPrice(order.due_now, order.currency)}</Text>
      </View>
      {problem ? (
        <FadeInUp distance={4} duration={200}>
          <Text style={styles.error}>{problem}</Text>
        </FadeInUp>
      ) : null}
      <View style={styles.methods}>
        {methods.map((m, i) => (
          <FadeInUp key={m.key} delay={stagger(i, 40)}>
            <SelectCard compact selected={m.key === chosen.key} onPress={() => setPicked(m.key)} icon={<PaymentIcon method={m.key} size={26} />}>
              <Text style={styles.method}>{m.name}</Text>
            </SelectCard>
          </FadeInUp>
        ))}
      </View>
      <Button label={t('pay.go')} onPress={() => void pay(chosen.key)} />
      <Text style={styles.small}>{t('pay.secure')}</Text>
    </FadeInUp>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  card: { gap: 12, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.background },
  center: { alignItems: 'center' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  done: { borderColor: 'transparent', backgroundColor: 'rgba(75,195,198,0.12)' },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { fontSize: 16, fontWeight: '700', color: colors.navy },
  amount: { fontSize: 18, fontWeight: '700', color: colors.navy },
  methods: { gap: 8 },
  method: { fontSize: 15, fontWeight: '600', color: colors.foreground },
  muted: { fontSize: 14, color: colors.muted, lineHeight: 22 },
  small: { fontSize: 12, color: colors.muted, textAlign: 'center' },
  error: { fontSize: 14, color: colors.danger },
});
