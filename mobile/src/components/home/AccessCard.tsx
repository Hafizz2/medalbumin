import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useConfig } from '../../api/hooks';
import { useQuizLauncher } from '../../hooks/useQuizLauncher';
import { useAuth } from '../../store/auth';
import { useSettings } from '../../store/settings';
import { fonts, useTheme } from '../../theme';
import { Icon } from '../Icon';
import { Text } from '../Text';
import { Card, IconTile, Ring } from '../ui';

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

  const pct = total ? Math.round(((total - left) / total) * 100) : 0;
  const canStart = left > 0 || !guest;

  // One slim row: progress ring, how many are left, and a small Start pill. Guests get a one-line sign-up link.
  return (
    <View style={{ backgroundColor: c.card, borderRadius: 18, borderWidth: 1, borderColor: c.line, paddingVertical: 10, paddingLeft: 10, paddingRight: 10, gap: 8 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        <Ring value={pct} size={38} stroke={4.5} color={c.teal} track={c.tealSoft} label={String(left)} labelColor={c.text} />
        <View style={{ flex: 1, gap: 1 }}>
          <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 14, lineHeight: 18 }} numberOfLines={1}>
            {left > 0 ? t('access.left_short', '{left} free questions left', { left }) : t('access.done_short', 'Free questions done')}
          </Text>
          <Text variant="caption" muted numberOfLines={1}>
            {guest ? t('access.guest_label', 'No account needed') : t('access.of_total', '{used} of {total} answered', { used: total - left, total })}
          </Text>
        </View>
        {canStart ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={left > 0 ? t('access.start', 'Start free questions') : t('access.practise_again', 'Practise them again')}
            onPress={start}
            disabled={quiz.starting}
            style={({ pressed }) => ({ height: 34, paddingHorizontal: 14, borderRadius: 99, backgroundColor: c.navy, flexDirection: 'row', alignItems: 'center', gap: 4, opacity: pressed || quiz.starting ? 0.75 : 1 })}
          >
            <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color={c.onNavy}>
              {left > 0 ? t('access.start_short', 'Start') : t('access.again_short', 'Again')}
            </Text>
            <Icon name="arrowRight" size={14} color={c.onNavy} strokeWidth={2.2} />
          </Pressable>
        ) : null}
      </View>
      {guest ? (
        <Pressable accessibilityRole="button" onPress={() => router.push('/sign-in?mode=signup')} hitSlop={6} style={{ flexDirection: 'row', alignItems: 'center', gap: 6, paddingLeft: 4 }}>
          <Icon name="sparkle" size={13} color={c.teal} />
          <Text variant="caption" color={c.teal} style={{ fontFamily: fonts.bodySemibold, flex: 1 }} numberOfLines={1}>
            {more > 0 ? t('access.guest_more_short', 'Create a free account for {count} more', { count: more }) : t('access.guest_save_short', 'Create a free account to save progress')}
          </Text>
        </Pressable>
      ) : null}
    </View>
  );
}
