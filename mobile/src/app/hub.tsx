import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Image, ImageSource } from 'expo-image';
import { Pressable, StyleSheet, View } from 'react-native';
import Svg, { Defs, LinearGradient, Rect, Stop } from 'react-native-svg';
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
 * "Switch category". Each category has its own colour and photo.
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
      photo: require('../../assets/images/hub-resident.jpg'),
    },
    {
      key: 'medical',
      title: t('hub.medical', 'Medical students'),
      sub: t('hub.medical_sub', 'Exams and topics, past questions 2018–2025 and organised notes.'),
      bg: '#017F8E',
      ink: '#FFFFFF',
      soft: '#C8ECEF',
      photo: require('../../assets/images/hub-medical.jpg'),
    },
    {
      key: 'highschool',
      title: t('hub.highschool', 'High school students'),
      sub: t('hub.highschool_sub', 'Grade 9–12 notes and exam questions, by subject.'),
      bg: '#FFF3D6',
      ink: '#062A5E',
      soft: '#7A5A12',
      photo: require('../../assets/images/hub-highschool.jpg'),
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
            <Photo source={cat.photo} bg={cat.bg} />
            <View style={{ width: '62%', paddingVertical: 18, paddingLeft: 18, gap: 6 }}>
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
          </Pressable>
        );
      })}
    </Screen>
  );
}

/** The category photo on the right of the card, fading into the card colour so the text stays readable. */
function Photo({ source, bg }: { source: ImageSource; bg: string }) {
  const id = 'fade' + bg.replace('#', '');
  return (
    <View style={{ position: 'absolute', top: 0, right: 0, bottom: 0, width: '52%' }} pointerEvents="none">
      <Image source={source} style={{ width: '100%', height: '100%' }} contentFit="cover" contentPosition="top" accessible={false} />
      <Svg style={StyleSheet.absoluteFill} viewBox="0 0 100 100" preserveAspectRatio="none">
        <Defs>
          <LinearGradient id={id} x1="0" y1="0" x2="1" y2="0">
            <Stop offset="0" stopColor={bg} stopOpacity={1} />
            <Stop offset="0.45" stopColor={bg} stopOpacity={0.35} />
            <Stop offset="1" stopColor={bg} stopOpacity={0} />
          </LinearGradient>
        </Defs>
        <Rect x="0" y="0" width="100" height="100" fill={`url(#${id})`} />
      </Svg>
    </View>
  );
}
