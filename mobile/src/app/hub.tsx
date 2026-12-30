import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Image, ImageSource } from 'expo-image';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { api } from '../api/client';
import { qk } from '../api/hooks';
import type { Audience, SessionPayload, User } from '../api/types';
import { Brand } from '../components/Brand';
import { Icon } from '../components/Icon';
import { Screen } from '../components/Screen';
import { Text } from '../components/Text';
import { useAuth } from '../store/auth';
import { useSettings } from '../store/settings';
import { fonts, useTheme } from '../theme';

type Category = { key: Audience; title: string; sub: string; bg: string; ink: string; soft: string; photo: ImageSource };

/**
 * Main category selection — shown right after sign-in, and whenever the student taps
 * "Switch category". Each category has its own colour and a cut-out photo of students.
 */
export default function Hub() {
  const { t } = useTranslation();
  const { c, dark } = useTheme();
  const router = useRouter();
  const user = useAuth((s) => s.user);
  const current = useSettings((s) => s.audience);
  const setAudience = useSettings((s) => s.setAudience);
  const qc = useQueryClient();

  const categories: Category[] = [
    {
      key: 'resident',
      title: t('hub.resident', 'Residents & specialists'),
      sub: t('hub.resident_sub', 'Departments from Internal Medicine to Radiology, with notes and questions for each.'),
      bg: '#062A5E',
      ink: '#F3F6FA',
      soft: '#A9BBD8',
      photo: require('../../assets/images/hub-resident.png'),
    },
    {
      key: 'medical',
      title: t('hub.medical', 'Medical students'),
      sub: t('hub.medical_sub', 'Exams and topics, past questions 2018–2025 and organised notes.'),
      bg: '#017F8E',
      ink: '#FFFFFF',
      soft: '#C8ECEF',
      photo: require('../../assets/images/hub-medical.png'),
    },
    {
      key: 'highschool',
      title: t('hub.highschool', 'High school students'),
      sub: t('hub.highschool_sub', 'Grade 9–12 notes and exam questions, by subject.'),
      bg: '#FFF3D6',
      ink: '#062A5E',
      soft: '#7A5A12',
      photo: require('../../assets/images/hub-highschool.png'),
    },
  ];

  const pick = async (key: Audience) => {
    setAudience(key);
    if (!user?.is_guest) {
      // Remembered on the account too, so the web app opens in the same category.
      if (user) void api('/me', { method: 'PATCH', body: { audience: key } }).catch(() => {});
      return router.replace('/(tabs)');
    }
    // Guests can try all three categories: each has its own free questions (the server
    // picks the set from the category saved on the account). The first visit to a
    // category goes straight into them; coming back opens that Home with its card.
    try {
      const me = await api<User>('/me', { method: 'PATCH', body: { audience: key } });
      useAuth.getState().setUser(me);
      qc.setQueryData(qk.me, me);
      const left = me.access?.free_left ?? 0;
      if (left > 0 && left === me.access?.free_total) {
        const s = await api<SessionPayload>('/quiz-sessions', {
          body: { source: 'builder', mode: 'practice', size: Math.max(5, left), pools: ['unused'], title: t('access.free_title', 'Free questions') },
        });
        qc.setQueryData(qk.session(s.session.id), s);
        router.replace('/(tabs)');
        return router.push(`/quiz/${s.session.id}`);
      }
    } catch {
      // Offline or no questions yet: Home shows the free questions card.
    }
    router.replace('/(tabs)');
  };

  return (
    <Screen contentStyle={{ gap: 14 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <Brand size={40} onDark={dark} />
        {current ? (
          <Pressable accessibilityRole="button" accessibilityLabel={t('common.close', 'Close')} onPress={() => router.replace('/(tabs)')} hitSlop={10}>
            <Icon name="close" size={22} color={c.text} />
          </Pressable>
        ) : null}
      </View>

      <View style={{ gap: 4 }}>
        <Text variant="h1" style={{ fontSize: 26 }}>
          {user?.name ? t('hub.title_name', 'What are you studying for, {name}?', { name: user.name.split(' ')[0] }) : t('hub.title', 'What are you studying for?')}
        </Text>
        <Text variant="small" muted>
          {t('hub.subtitle', 'Pick your category. You can switch anytime from Home or Profile.')}
        </Text>
      </View>

      {categories.map((cat) => {
        const on = cat.key === current;
        return (
          <Pressable
            key={cat.key}
            accessibilityRole="button"
            accessibilityLabel={`${cat.title}. ${cat.sub}`}
            accessibilityState={{ selected: on }}
            onPress={() => pick(cat.key)}
            style={({ pressed }) => ({
              backgroundColor: cat.bg,
              borderRadius: 26,
              minHeight: 144,
              flexDirection: 'row',
              alignItems: 'center',
              overflow: 'hidden',
              borderWidth: on ? 3 : 0,
              borderColor: c.accent,
              transform: [{ scale: pressed ? 0.98 : 1 }],
              shadowColor: '#062A5E',
              shadowOpacity: 0.18,
              shadowRadius: 14,
              shadowOffset: { width: 0, height: 6 },
              elevation: 4,
            })}
          >
            <View style={{ flex: 1, paddingVertical: 18, paddingLeft: 18, paddingRight: 2, gap: 6 }}>
              <Text style={{ fontFamily: fonts.display, fontSize: 20, lineHeight: 24, letterSpacing: -0.4 }} color={cat.ink}>
                {cat.title}
              </Text>
              <Text style={{ fontSize: 13, lineHeight: 18 }} color={cat.soft}>
                {cat.sub}
              </Text>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 4 }}>
                <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color={cat.ink}>
                  {on ? t('hub.continue', 'Continue') : t('hub.open', 'Open')}
                </Text>
                <Icon name="arrowRight" size={16} color={cat.ink} strokeWidth={2.2} />
              </View>
            </View>
            {/* Cut-out group with books and props, sitting on the bottom edge like the old illustrations. */}
            <Image source={cat.photo} style={{ width: '50%', aspectRatio: 720 / 460, alignSelf: 'flex-end', marginRight: -4 }} contentFit="contain" accessible={false} />
          </Pressable>
        );
      })}
    </Screen>
  );
}

