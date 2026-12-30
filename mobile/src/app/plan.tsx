import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useSubscription } from '../api/hooks';
import { Button } from '../components/Button';
import { Header, Screen, Skeleton } from '../components/Screen';
import { Text } from '../components/Text';
import { Card } from '../components/ui';
import { refreshAccess } from '../hooks/useAccessSync';
import { fmtDate } from '../lib/format';
import { useAuth } from '../store/auth';
import { fonts, useTheme } from '../theme';

/**
 * 09 · Your access — status only.
 * Store rules (App Store 3.1.1 / 3.1.3, Google Play Payments): no prices, no payment
 * details or history, no buy/upgrade buttons, no links or hints to pay elsewhere.
 */
export default function Plan() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const sub = useSubscription();
  const user = useAuth((s) => s.user);
  const s = sub.data;
  const access = user?.access;
  const full = s?.active || access?.tier === 'full';

  return (
    <Screen onRefresh={() => Promise.all([sub.refetch(), refreshAccess(qc, true)])}>
      <Header title={t('plan.title_access', 'Your access')} />
      {!s && !access ? (
        <Skeleton height={160} radius={24} />
      ) : (
        <View style={{ backgroundColor: '#062A5E', borderRadius: 24, padding: 20, gap: 10 }}>
          <Text variant="label" color={full ? c.accent : '#A9BBD8'}>
            {full ? t('plan.active', 'Active') : access?.tier === 'guest' ? t('plan.no_account', 'No account yet') : t('plan.free_account', 'Free account')}
          </Text>
          <Text style={{ fontFamily: fonts.display, fontSize: 28, lineHeight: 32 }} color="#F3F6FA">
            {full ? t('access.active', 'Your full access is active') : t('plan.free_title', 'Studying free')}
          </Text>
          <Text variant="small" color="#A9BBD8">
            {full
              ? s?.until
                ? t('plan.full_until', 'Every question, past paper and note is open until {date}.', { date: fmtDate(s.until) })
                : t('access.active_body', 'Every question, past paper and note is now open.')
              : t('access.left', '{left} of {total} free questions left', { left: access?.free_left ?? 0, total: access?.free_total ?? 0 })}
          </Text>
        </View>
      )}

      {access?.tier === 'guest' ? (
        <Card style={{ padding: 16, gap: 10 }}>
          <Text variant="small">{t('access.guest_save', 'Create a free account to save your progress.')}</Text>
          <Button title={t('access.create', 'Create a free account')} onPress={() => router.push('/sign-in?mode=signup')} />
        </Card>
      ) : null}

      <Text variant="caption" muted>
        {t('plan.linked', 'Your access is linked to your MedAlbumin account: one phone and one computer.')}
      </Text>
    </Screen>
  );
}
