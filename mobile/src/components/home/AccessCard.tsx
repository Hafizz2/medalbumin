import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useConfig } from '../../api/hooks';
import { useQuizLauncher } from '../../hooks/useQuizLauncher';
import { useAuth } from '../../store/auth';
import { useSettings } from '../../store/settings';
import { fonts, useTheme } from '../../theme';
import { Button } from '../Button';
import { Icon } from '../Icon';
import { Text } from '../Text';
import { Card, IconTile } from '../ui';

/**
 * Home card about what the student can open.
 *  - guest: free questions left, start them, and "create a free account" for more
 *  - free account: free questions left and a start button
 *  - just approved: "Your full access is active", until closed
 * Store rules: no prices, no buying, no links or hints to pay anywhere (App Store 3.1.1 / 3.1.3, Play Payments).
 */
export function AccessCard() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const user = useAuth((s) => s.user);
  const config = useConfig();
  const notice = useSettings((s) => s.fullAccessNotice);
  const closeNotice = useSettings((s) => s.setFullAccessNotice);
  const quiz = useQuizLauncher();

  const access = user?.access;
  if (!user || !access) return null;

  if (access.tier === 'full') {
    if (!notice) return null;
    return (
      <Card tone="teal" style={{ padding: 16, flexDirection: 'row', alignItems: 'center', gap: 12 }} accessibilityLabel={t('access.active', 'Your full access is active')}>
        <IconTile icon="check" bg={c.card} ink={c.teal} />
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="bodyStrong" color={c.tealInk}>
            {t('access.active', 'Your full access is active')}
          </Text>
          <Text variant="caption" color={c.tealInk}>
            {t('access.active_body', 'Every question, past paper and note is now open.')}
          </Text>
        </View>
        <Pressable accessibilityRole="button" accessibilityLabel={t('common.close', 'Close')} onPress={() => closeNotice(false)} hitSlop={10}>
          <Icon name="close" size={18} color={c.tealInk} />
        </Pressable>
      </Card>
    );
  }

  const left = access.free_left ?? 0;
  const total = access.free_total ?? 0;
  const more = Math.max(0, (config.data?.free_account_questions ?? 0) - (config.data?.guest_free_questions ?? 0));
  const guest = access.tier === 'guest';
  if (!guest && total === 0) return null;

  const start = () =>
    quiz.launch({ source: 'builder', mode: 'practice', size: Math.max(5, Math.min(200, left || total)), pools: left > 0 ? ['unused'] : ['all'], title: t('access.free_title', 'Free questions') });

  return (
    <Card style={{ padding: 16, gap: 12 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <IconTile icon="sparkle" bg={c.tealSoft} ink={c.teal} />
        <View style={{ flex: 1, gap: 2 }}>
          <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 12, letterSpacing: 0.6, textTransform: 'uppercase' }} color={c.teal}>
            {guest ? t('access.guest_label', 'No account needed') : t('access.free_label', 'Free account')}
          </Text>
          <Text variant="bodyStrong">
            {left > 0
              ? t('access.left', '{left} of {total} free questions left', { left, total })
              : t('access.done', 'You answered all {total} free questions', { total })}
          </Text>
          {guest ? (
            <Text variant="caption" muted>
              {more > 0
                ? t('access.guest_more', 'Create a free account to save your progress and get {count} more free questions.', { count: more })
                : t('access.guest_save', 'Create a free account to save your progress.')}
            </Text>
          ) : null}
        </View>
      </View>
      <View style={{ flexDirection: 'row', gap: 8 }}>
        {left > 0 || !guest ? (
          <Button size="md" style={{ flex: 1 }} title={left > 0 ? t('access.start', 'Start free questions') : t('access.practise_again', 'Practise them again')} loading={quiz.starting} onPress={start} variant={guest && left === 0 ? 'light' : 'primary'} />
        ) : null}
        {guest ? <Button size="md" style={{ flex: 1 }} variant={left > 0 ? 'light' : 'primary'} title={t('access.create', 'Create a free account')} onPress={() => router.push('/sign-in?mode=signup')} /> : null}
      </View>
    </Card>
  );
}
