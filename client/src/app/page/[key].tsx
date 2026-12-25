import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { GlassesLoader } from '@/components/animations/BanaLottie';
import { DocumentIcon, InfoIcon, ReturnIcon, ShieldIcon, type IconProps } from '@/components/icons';
import { FadeInUp, stagger } from '@/components/motion';
import ScreenHeader from '@/components/ScreenHeader';
import StateView from '@/components/StateView';
import Text from '@/components/Text';
import { useBreakpoint } from '@/hooks/useBreakpoint';
import { getPage, type PageKey, type PolicyPage } from '@/lib/api';
import { formatDate } from '@/lib/date';
import { colors } from '@/theme/colors';

const ICONS: Record<PageKey, (p: IconProps) => React.JSX.Element> = { about: InfoIcon, privacy: ShieldIcon, terms: DocumentIcon, returns: ReturnIcon };
const isPageKey = (key?: string): key is PageKey => key !== undefined && Object.hasOwn(ICONS, key);

type State = { status: 'loading' } | { status: 'error' } | { status: 'ready'; page: PolicyPage };

/** About us, or a policy page (privacy, terms, returns). The text is written by staff in the dashboard. */
export default function PolicyPageScreen() {
  const { t } = useTranslation();
  const desktop = useBreakpoint() === 'desktop';
  const { key } = useLocalSearchParams<{ key: string }>();
  const [state, setState] = useState<State>({ status: 'loading' });

  const fetchPage = useCallback(
    () =>
      getPage(key).then(
        (page) => setState({ status: 'ready', page }),
        () => setState({ status: 'error' }),
      ),
    [key],
  );

  useEffect(() => {
    void fetchPage();
  }, [fetchPage]);

  const load = () => {
    setState({ status: 'loading' });
    void fetchPage();
  };

  const fallbackTitle = isPageKey(key) ? t(`account.pages.${key}`) : '';
  const title = state.status === 'ready' ? state.page.title : fallbackTitle;
  const Icon = isPageKey(key) ? ICONS[key] : DocumentIcon;
  const back = () => (router.canGoBack() ? router.back() : router.replace('/account'));

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={[styles.content, desktop && styles.contentDesktop]}>
        <View style={[styles.inner, desktop && styles.card]}>
          <ScreenHeader title={title} back="/account" />

          {state.status === 'loading' ? (
            <View style={styles.loader} accessibilityLabel={t('page.loading')}>
              <GlassesLoader size={120} />
            </View>
          ) : state.status === 'error' ? (
            <StateView title={t('page.error')} hint={t('common.loadError')} action={{ label: t('common.retry'), onPress: load }} />
          ) : state.page.blocks.length === 0 ? (
            <StateView title={t('page.empty')} hint={t('page.emptyHint')} action={{ label: t('page.back'), onPress: back }} />
          ) : (
            <>
              <FadeInUp delay={60} style={styles.meta}>
                <View style={styles.tile}>
                  <Icon size={26} />
                </View>
                {state.page.updated_at ? <Text style={styles.muted}>{t('page.updated', { date: formatDate(state.page.updated_at) })}</Text> : null}
              </FadeInUp>
              {state.page.blocks.map((block, i) => (
                <FadeInUp key={i} delay={120 + stagger(Math.min(i, 10), 40)} distance={10}>
                  <Text style={block.type === 'heading' ? styles.heading : styles.paragraph}>{block.text}</Text>
                </FadeInUp>
              ))}
            </>
          )}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.background },
  content: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 48 },
  contentDesktop: { paddingHorizontal: 24, paddingTop: 32, paddingBottom: 64 },
  inner: { width: '100%', gap: 12 },
  // Desktop: a reading card at a comfortable line length, not the phone column stretched.
  card: { maxWidth: 760, alignSelf: 'center', padding: 40, borderRadius: 24, borderWidth: 1, borderColor: colors.border },
  loader: { alignItems: 'center', paddingVertical: 80 },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 8 },
  tile: { width: 48, height: 48, borderRadius: 14, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  muted: { fontSize: 13, color: colors.muted },
  heading: { fontSize: 17, fontWeight: '700', color: colors.navy, marginTop: 12 },
  paragraph: { fontSize: 15, lineHeight: 27, color: colors.foreground },
});
