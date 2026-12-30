import { useQueryClient } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import * as Updates from 'expo-updates';
import { useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTranslation } from 'react-i18next';
import { api, ApiError } from '../api/client';
import { useConfig } from '../api/hooks';
import type { AuthResponse, Language } from '../api/types';
import { Brand } from '../components/Brand';
import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { Text } from '../components/Text';
import { applyLanguage, needsDirectionChange } from '../i18n';
import { deviceInfo } from '../lib/device';
import { completeSignIn } from '../lib/session';
import { useAuth } from '../store/auth';
import { useSettings } from '../store/settings';
import { fonts, useTheme } from '../theme';

/**
 * 01 · Welcome — kept minimal: logo, one line about us, then try free / create an account / log in.
 * The app language is picked here too (only live languages from Admin → Languages).
 */
const FACES = [require('../../assets/images/hub-resident.jpg'), require('../../assets/images/hub-medical.jpg'), require('../../assets/images/hub-highschool.jpg')];

export default function Welcome() {
  const { t, i18n } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const config = useConfig();
  const setAppLocale = useSettings((s) => s.setAppLocale);
  const signedIn = useAuth((s) => !!s.token);
  const [picked, setPicked] = useState(i18n.language || 'en');
  const [trying, setTrying] = useState(false);
  const qc = useQueryClient();

  const languages: Language[] = config.data?.languages ?? [{ code: 'en', name: 'English', native_name: 'English', direction: 'ltr', ui_version: '' }];
  const dir = languages.find((l) => l.code === picked)?.direction ?? 'ltr';

  // Show the screen in the language being chosen.
  useEffect(() => {
    const lang = languages.find((l) => l.code === picked);
    void applyLanguage(picked, lang?.ui_version);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [picked]);

  /** Saves the language; false when the app must restart for a right-to-left language first. */
  const keepLanguage = () => {
    setAppLocale(picked);
    const lang = languages.find((l) => l.code === picked);
    if (lang && needsDirectionChange(lang.direction)) {
      Alert.alert(t('welcome.restart_title', 'Restarting'), t('welcome.restart_body', 'MedAlbumin will restart to show this language right to left.'), [
        { text: t('common.ok', 'OK'), onPress: () => Updates.reloadAsync().catch(() => {}) },
      ]);
      return false;
    }
    return true;
  };

  const go = (href: '/sign-in?mode=signup' | '/sign-in' | '/hub') => {
    if (keepLanguage()) router.replace(signedIn ? '/hub' : href);
  };

  /** Straight into the free questions, no account: a guest session on this phone. */
  const tryFree = async () => {
    if (!keepLanguage()) return;
    if (signedIn) return router.replace('/hub');
    setTrying(true);
    try {
      const res = await api<AuthResponse>('/auth/guest', { body: { ...(await deviceInfo()), app_locale: picked } });
      router.replace(await completeSignIn(res, qc));
    } catch (e) {
      Alert.alert(t('common.error_title', 'Something went wrong'), e instanceof ApiError ? e.message : t('common.error_body', 'Please try again.'));
    } finally {
      setTrying(false);
    }
  };
  const freeCount = config.data?.guest_free_questions ?? 10;

  return (
    <View style={{ flex: 1, backgroundColor: c.page }}>
      <ScrollView contentContainerStyle={{ paddingTop: insets.top + 20, paddingHorizontal: 24, paddingBottom: insets.bottom + 20, gap: 20, flexGrow: 1 }} showsVerticalScrollIndicator={false}>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <Brand size={42} onDark={false} tagline={false} />
          {languages.length > 1 ? (
            <View style={{ flexDirection: 'row', backgroundColor: c.chip, borderRadius: 99, padding: 3 }} accessibilityRole="radiogroup" accessibilityLabel={t('welcome.app_language', 'App language')}>
              {languages.map((l) => {
                const on = l.code === picked;
                return (
                  <Pressable
                    key={l.code}
                    accessibilityRole="radio"
                    accessibilityState={{ checked: on }}
                    accessibilityLabel={`${l.native_name} (${l.name})`}
                    onPress={() => setPicked(l.code)}
                    style={{ paddingHorizontal: 12, height: 32, borderRadius: 99, justifyContent: 'center', backgroundColor: on ? c.card : 'transparent' }}
                  >
                    <Text style={{ fontFamily: on ? fonts.bodySemibold : fonts.bodyMedium, fontSize: 13 }} color={on ? c.text : c.textSoft}>
                      {l.native_name}
                    </Text>
                  </Pressable>
                );
              })}
            </View>
          ) : null}
        </View>

        <View style={{ flex: 1, minHeight: 24 }} />

        {/* Three faces, one per category: residents, medical students, high school. */}
        <View style={{ flexDirection: 'row' }} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
          {FACES.map((src, i) => (
            <Image key={i} source={src} style={{ width: 58, height: 58, borderRadius: 29, borderWidth: 3, borderColor: c.page, marginLeft: i ? -14 : 0 }} contentFit="cover" contentPosition="top" />
          ))}
        </View>

        <View style={{ gap: 10 }}>
          <Text style={{ fontFamily: fonts.display, fontSize: 32, lineHeight: 36, letterSpacing: -0.8, writingDirection: dir }}>
            {t('welcome.title_1', 'Study with focus.')}
            {'\n'}
            <Text style={{ fontFamily: fonts.display, fontSize: 32, lineHeight: 36, letterSpacing: -0.8 }} color={c.teal}>
              {t('welcome.title_2', 'Pass with confidence.')}
            </Text>
          </Text>
          <Text style={{ fontSize: 15, lineHeight: 22, writingDirection: dir }} color={c.textSoft}>
            {t('welcome.subtitle_v2', 'Questions, notes and past exams for residents, medical students and high school students in Ethiopia.')}
          </Text>
        </View>

        <View style={{ flex: 1, minHeight: 12 }} />

        <View style={{ gap: 12 }}>
          <Button
            title={t('welcome.try_free', 'Try {count} free questions', { count: freeCount })}
            onPress={tryFree}
            loading={trying}
            trailing={<Icon name="arrowRight" size={18} color={c.onNavy} strokeWidth={2} />}
          />
          <Text variant="small" align="center" color={c.textSoft}>
            {t('welcome.try_hint', 'No account needed. Your answers are kept if you sign up later.')}
          </Text>
          <Button variant="light" title={t('welcome.create', 'Create a free account')} onPress={() => go('/sign-in?mode=signup')} />
          <Pressable accessibilityRole="button" onPress={() => go('/sign-in')} style={{ alignItems: 'center', paddingVertical: 8 }} hitSlop={6}>
            <Text style={{ fontSize: 15 }} color={c.textSoft}>
              {t('welcome.have_account', 'I already have an account')} ·{' '}
              <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 15 }} color={c.teal}>
                {t('welcome.log_in', 'Log in')}
              </Text>
            </Text>
          </Pressable>
        </View>
      </ScrollView>
    </View>
  );
}
