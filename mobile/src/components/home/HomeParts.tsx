import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import type { Audience, DepartmentSummary } from '../../api/types';
import { fmtNumber } from '../../lib/format';
import { useAuth } from '../../store/auth';
import { useSettings } from '../../store/settings';
import { fonts, useTheme } from '../../theme';
import { IconButton } from '../Button';
import { Icon, IconName } from '../Icon';
import { Skeleton } from '../Screen';
import { Text } from '../Text';
import { IconTile, ProgressBar } from '../ui';

export function useAudienceLabel(a: Audience | null): string {
  const { t } = useTranslation();
  if (a === 'resident') return t('hub.resident', 'Residents & specialists');
  if (a === 'highschool') return t('hub.highschool', 'High school students');
  return t('hub.medical', 'Medical students');
}

/** Greeting by the phone's clock: morning until 12, afternoon until 17, then evening. */
export function useGreeting(): string {
  const { t } = useTranslation();
  const h = new Date().getHours();
  if (h < 12) return t('dash.hello_morning', 'Good morning');
  if (h < 17) return t('dash.hello_afternoon', 'Good afternoon');
  return t('dash.hello_evening', 'Good evening');
}

/**
 * One compact row at the top of every Home: greeting and name, the category switch underneath,
 * then notifications and the profile picture on the right.
 */
export function HomeTopBar({ unread, avatarUrl, initials }: { unread?: boolean; avatarUrl?: string | null; initials?: string }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const user = useAuth((s) => s.user);
  const audience = useSettings((s) => s.audience);
  const label = useAudienceLabel(audience);
  const hello = useGreeting();
  const first = user && !user.is_guest ? (user.name ?? '').trim().split(/\s+/)[0] : '';

  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
      <View style={{ flex: 1, gap: 4 }}>
        <Text style={{ fontFamily: fonts.display, fontSize: 22, lineHeight: 27, letterSpacing: -0.3 }} numberOfLines={1}>
          {first ? `${hello}, ${first}` : hello}
        </Text>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('hub.switch_a11y', 'Category: {name}. Switch category', { name: label })}
          onPress={() => router.push('/hub')}
          hitSlop={8}
          style={({ pressed }) => ({ alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 4, opacity: pressed ? 0.6 : 1 })}
        >
          <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color={c.teal} numberOfLines={1}>
            {label}
          </Text>
          <Icon name="chevronDown" size={14} color={c.teal} strokeWidth={2.2} />
        </Pressable>
      </View>
      <IconButton icon="bell" label={t('home.notifications', 'Notifications')} onPress={() => router.push('/notifications')} badge={!!unread} />
      <Pressable accessibilityRole="button" accessibilityLabel={t('tabs.profile', 'Profile')} onPress={() => router.push('/(tabs)/profile')} hitSlop={4}>
        {avatarUrl ? (
          <Image source={{ uri: avatarUrl }} style={{ width: 42, height: 42, borderRadius: 21 }} />
        ) : (
          <View style={{ width: 42, height: 42, borderRadius: 21, backgroundColor: c.skyBg, alignItems: 'center', justifyContent: 'center' }}>
            <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 14 }} color={c.teal}>
              {initials ?? user?.initials ?? ''}
            </Text>
          </View>
        )}
      </Pressable>
    </View>
  );
}

/** Large tappable shortcut card used on the category homes ("Past questions", "Notes", …). */
export function BigLink({ icon, title, sub, bg, ink, onPress }: { icon: IconName; title: string; sub: string; bg: string; ink: string; onPress: () => void }) {
  const { c } = useTheme();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${title}. ${sub}`}
      onPress={onPress}
      style={({ pressed }) => ({
        backgroundColor: c.card,
        borderRadius: 20,
        borderWidth: 1,
        borderColor: c.line,
        padding: 14,
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        opacity: pressed ? 0.85 : 1,
      })}
    >
      <IconTile icon={icon} bg={bg} ink={ink} size={46} iconSize={22} radius={14} />
      <View style={{ flex: 1, gap: 2 }}>
        <Text variant="bodyStrong">{title}</Text>
        <Text variant="caption" muted>
          {sub}
        </Text>
      </View>
      <Icon name="chevronRight" size={18} color={c.text} strokeWidth={2} />
    </Pressable>
  );
}

const GAP = 10;

/** Two-column grid of department / subject cards with an icon, question count and progress. */
export function DepartmentGrid({ items, loading, onOpen, empty }: { items?: DepartmentSummary[]; loading?: boolean; onOpen: (d: DepartmentSummary) => void; empty?: string }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const [width, setWidth] = useState(0);
  const tile = width ? Math.floor((width - GAP) / 2) : 0;

  if (loading && !items) {
    return (
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: GAP }}>
        {[0, 1, 2, 3].map((i) => (
          <View key={i} style={{ width: '48%' }}>
            <Skeleton height={124} radius={20} />
          </View>
        ))}
      </View>
    );
  }
  if (items && !items.length) {
    return (
      <Text variant="small" muted align="center" style={{ paddingVertical: 24 }}>
        {empty ?? t('home.nothing_yet', 'Nothing here yet. New material is added often.')}
      </Text>
    );
  }

  return (
    <View onLayout={(e) => setWidth(e.nativeEvent.layout.width)} style={{ flexDirection: 'row', flexWrap: 'wrap', gap: GAP, minHeight: 124 }}>
      {(items ?? []).map((d) => (
            <Pressable
              key={d.id}
              accessibilityRole="button"
              accessibilityLabel={`${d.name}, ${t('home.n_questions', '{count} questions', { count: d.questions })}`}
              onPress={() => onOpen(d)}
              style={({ pressed }) => ({
                // Until the row is measured, two tiles per row by percentage.
                width: tile || '48%',
                minHeight: 124,
                backgroundColor: c.card,
                borderRadius: 20,
                borderWidth: 1,
                borderColor: c.line,
                padding: 14,
                gap: 10,
                justifyContent: 'space-between',
                opacity: pressed ? 0.85 : 1,
              })}
            >
              <IconTile icon={d.icon} bg={d.color_bg} ink={d.color_ink} size={44} iconSize={22} radius={14} />
              <View style={{ gap: 6 }}>
                <Text variant="bodyStrong" numberOfLines={2} style={{ fontSize: 15, lineHeight: 19 }}>
                  {d.name}
                </Text>
                <Text variant="caption" muted>
                  {d.questions ? t('home.n_questions', '{count} questions', { count: d.questions }) : t('home.coming_soon', 'Coming soon')}
                </Text>
                {d.questions ? <ProgressBar value={d.done_pct} height={4} /> : null}
              </View>
            </Pressable>
          ))}
    </View>
  );
}
