import { useQueryClient } from '@tanstack/react-query';
import Constants from 'expo-constants';
import { useRouter } from 'expo-router';
import * as Updates from 'expo-updates';
import * as WebBrowser from 'expo-web-browser';
import { ReactNode, useState } from 'react';
import { Alert, Image, Linking, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { api, setContentLocaleHeader } from '../../api/client';
import { qk, useConfig, useDevices, useFeatures, useHome, useMe, useStudyPlan, useUpdateMe } from '../../api/hooks';
import { Button } from '../../components/Button';
import { Icon, IconName } from '../../components/Icon';
import { PickerSheet } from '../../components/PickerSheet';
import { Screen } from '../../components/Screen';
import { Text } from '../../components/Text';
import { useAudienceLabel } from '../../components/home/HomeParts';
import { Card, IconTile, Row, Switch } from '../../components/ui';
import { applyLanguage, needsDirectionChange } from '../../i18n';
import { fmtDate, fmtNumber } from '../../lib/format';
import { permissionState, requestPermission } from '../../lib/notifications';
import { useAuth } from '../../store/auth';
import { useSettings } from '../../store/settings';
import { fonts, TAB_BAR_SPACE, useTheme } from '../../theme';

/** 10 · Profile & settings */
export default function Profile() {
  const { t } = useTranslation();
  const features = useFeatures();
  const audience = useSettings((s) => s.audience);
  const audienceLabel = useAudienceLabel(audience);
  const { c } = useTheme();
  const router = useRouter();
  const qc = useQueryClient();
  const me = useMe();
  const home = useHome();
  const config = useConfig();
  const devices = useDevices();
  const plan = useStudyPlan();
  const update = useUpdateMe();
  const themeMode = useSettings((s) => s.themeMode);
  const setThemeMode = useSettings((s) => s.setThemeMode);
  const setAppLocale = useSettings((s) => s.setAppLocale);
  const reminders = useSettings((s) => s.reminders);
  const setReminders = useSettings((s) => s.setReminders);
  const reminderAt = (() => {
    const [h, m] = reminders.time.split(':').map(Number);
    const d = new Date();
    d.setHours(h || 19, m || 0, 0, 0);
    return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  })();
  const toggleGuestReminder = async (on: boolean) => {
    if (on && (await permissionState()) !== 'granted' && (await requestPermission()) !== 'granted') return;
    setReminders({ enabled: on });
  };
  const signOut = useAuth((s) => s.signOut);
  const [picker, setPicker] = useState<'app' | 'content' | 'time' | null>(null);

  const user = me.data ?? useAuth.getState().user;
  const languages = config.data?.languages ?? [];
  // Admin → Languages can turn the choice off while only English is ready.
  const showLanguages = config.data?.language_picker !== false && languages.length > 1;
  const langName = (code?: string) => languages.find((l) => l.code === code)?.native_name ?? code ?? '';

  const setAppLanguage = async (code: string) => {
    const lang = languages.find((l) => l.code === code);
    setAppLocale(code);
    update.mutate({ app_locale: code });
    await applyLanguage(code, lang?.ui_version);
    if (lang && needsDirectionChange(lang.direction)) {
      Alert.alert(t('welcome.restart_title', 'Restarting'), t('welcome.restart_body', 'MedAlbumin will restart to show this language right to left.'), [
        { text: t('common.ok', 'OK'), onPress: () => Updates.reloadAsync().catch(() => {}) },
      ]);
    }
  };

  const setContentLanguage = (code: string) => {
    update.mutate(
      { content_locale: code },
      {
        onSuccess: () => {
          setContentLocaleHeader(code);
          // Questions and notes reload in the new language.
          qc.invalidateQueries();
        },
      },
    );
  };

  const toggleDark = (on: boolean) => {
    setThemeMode(on ? 'dark' : 'light');
    update.mutate({ dark_mode: on });
  };

  const logOut = () =>
    Alert.alert(t('profile.logout_title', 'Sign out?'), t('profile.logout_body_email', 'You can sign back in any time with your email, Telegram or Apple account.'), [
      { text: t('common.cancel', 'Cancel'), style: 'cancel' },
      {
        text: t('profile.logout', 'Log out'),
        style: 'destructive',
        onPress: async () => {
          await api('/auth/logout', { method: 'POST' }).catch(() => {});
          await signOut();
          qc.clear();
          router.replace('/sign-in');
        },
      },
    ]);

  const deleteAccount = () =>
    Alert.alert(t('profile.delete_title', 'Delete your account?'), t('profile.delete_body', 'Your profile, progress, notes and devices are permanently deleted. This cannot be undone.'), [
      { text: t('common.cancel', 'Cancel'), style: 'cancel' },
      {
        text: t('profile.delete_confirm', 'Delete forever'),
        style: 'destructive',
        onPress: async () => {
          try {
            await api('/me', { method: 'DELETE' });
            await signOut();
            qc.clear();
            router.replace('/sign-in');
          } catch (e) {
            Alert.alert(t('common.error_title', 'Something went wrong'), e instanceof Error ? e.message : '');
          }
        },
      },
    ]);

  if (!user) return null;

  const target = { exit: t('profile.target_exit', 'Exit exam'), qualification: t('profile.target_qualification', 'Qualification exam'), licensing: t('profile.target_licensing', 'Licensing exam'), residency: t('profile.target_residency', 'Residency exam') };
  const subtitle = [user.program, user.study_year, user.target_exam ? t('profile.target', 'Target: {exam}', { exam: target[user.target_exam] }) : null].filter(Boolean).join(' · ');
  const deviceCount = devices.data ? `${devices.data.devices.length} / ${devices.data.limit}` : '';
  const hours = Array.from({ length: 17 }, (_, i) => `${String(i + 6).padStart(2, '0')}:00`);

  const stats = home.data?.stats;
  const tile = (icon: IconName, bg: string, ink: string) => <IconTile icon={icon} bg={bg} ink={ink} size={34} iconSize={16} radius={10} />;

  return (
    <Screen onRefresh={() => Promise.all([me.refetch(), devices.refetch(), home.refetch()])} bottomInset={TAB_BAR_SPACE} contentStyle={{ gap: 16 }}>
      {/* Header card: photo, name, category and three small stats. */}
      <View style={{ backgroundColor: '#062A5E', borderRadius: 26, padding: 18, gap: 16, overflow: 'hidden' }}>
        <View style={{ position: 'absolute', right: -40, top: -50, width: 170, height: 170, borderRadius: 85, backgroundColor: 'rgba(20,188,196,0.18)' }} />
        <View style={{ position: 'absolute', right: 40, bottom: -70, width: 120, height: 120, borderRadius: 60, backgroundColor: 'rgba(251,191,119,0.12)' }} />
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
          <View style={{ padding: 3, borderRadius: 40, borderWidth: 2, borderColor: c.accent }}>
            {user.avatar_url ? (
              <Image source={{ uri: user.avatar_url }} style={{ width: 64, height: 64, borderRadius: 32 }} />
            ) : (
              <View style={{ width: 64, height: 64, borderRadius: 32, backgroundColor: '#12407F', alignItems: 'center', justifyContent: 'center' }}>
                <Text style={{ fontFamily: fonts.display, fontSize: 22 }} color="#F3F6FA">
                  {user.is_guest ? '?' : user.initials}
                </Text>
              </View>
            )}
          </View>
          <View style={{ flex: 1, gap: 3 }}>
            <Text style={{ fontFamily: fonts.display, fontSize: 21, lineHeight: 25 }} color="#FFFFFF" numberOfLines={1}>
              {user.is_guest ? t('profile.guest', 'Guest') : user.name || t('profile.no_name', 'Add your name')}
            </Text>
            <Text variant="caption" color="#A9BBD8" numberOfLines={2}>
              {user.is_guest ? t('profile.guest_sub', 'Your progress is saved on this phone only.') : subtitle || user.email || user.phone || ''}
            </Text>
            <Pressable accessibilityRole="button" onPress={() => router.push('/hub')} hitSlop={6} style={{ alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2, backgroundColor: 'rgba(255,255,255,0.1)', borderRadius: 99, paddingHorizontal: 10, height: 24 }}>
              <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 11 }} color={c.accent} numberOfLines={1}>
                {audienceLabel}
              </Text>
              <Icon name="chevronDown" size={12} color={c.accent} strokeWidth={2.4} />
            </Pressable>
          </View>
          {!user.is_guest ? (
            <Pressable accessibilityRole="button" accessibilityLabel={t('profile.edit', 'Edit profile')} onPress={() => router.push('/profile/edit')} hitSlop={6} style={{ alignSelf: 'flex-start', width: 36, height: 36, borderRadius: 18, backgroundColor: 'rgba(255,255,255,0.12)', alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="edit" size={16} color="#FFFFFF" />
            </Pressable>
          ) : null}
        </View>
        <View style={{ flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.08)', borderRadius: 16, paddingVertical: 10 }}>
          {[
            { icon: 'flame' as IconName, v: stats ? String(stats.streak) : '–', l: t('profile.stat_streak', 'Day streak') },
            { icon: 'check' as IconName, v: stats ? fmtNumber(stats.answered) : '–', l: t('profile.stat_answered', 'Answered') },
            { icon: 'target' as IconName, v: stats ? `${stats.accuracy}%` : '–', l: t('profile.stat_accuracy', 'Accuracy') },
          ].map((x, i) => (
            <View key={x.l} style={{ flex: 1, alignItems: 'center', gap: 2, borderLeftWidth: i ? 1 : 0, borderLeftColor: 'rgba(255,255,255,0.1)' }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}>
                <Icon name={x.icon} size={14} color={c.accent} strokeWidth={2.2} />
                <Text style={{ fontFamily: fonts.displayBold, fontSize: 17 }} color="#FFFFFF">
                  {x.v}
                </Text>
              </View>
              <Text style={{ fontSize: 11 }} color="#A9BBD8">
                {x.l}
              </Text>
            </View>
          ))}
        </View>
      </View>

      {user.is_guest ? (
        <Card tone="teal" style={{ padding: 14, gap: 10 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            {tile('sparkle', c.card, c.teal)}
            <View style={{ flex: 1, gap: 1 }}>
              <Text variant="bodyStrong">{t('profile.guest_cta_title', 'Create your free account')}</Text>
              <Text variant="caption" color={c.tealInk}>
                {t('profile.guest_cta_body_v2', 'Keep your progress and get more free questions.')}
              </Text>
            </View>
          </View>
          <Button title={t('access.create', 'Create a free account')} size="md" onPress={() => router.push('/sign-in?mode=signup')} />
        </Card>
      ) : (
        <Pressable
          accessibilityRole="button"
          onPress={() => router.push('/plan')}
          style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, borderRadius: 18, backgroundColor: user.premium.active ? c.tealSoft : c.card, borderWidth: 1, borderColor: user.premium.active ? 'transparent' : c.line, opacity: pressed ? 0.85 : 1 })}
        >
          {tile(user.premium.active ? 'shield' : 'sparkle', user.premium.active ? c.teal : c.tealSoft, user.premium.active ? '#FFFFFF' : c.teal)}
          <View style={{ flex: 1, gap: 1 }}>
            <Text variant="bodyStrong">{user.premium.active ? t('profile.full_access', 'Full access') : t('plan.free_account', 'Free account')}</Text>
            <Text variant="caption" color={user.premium.active ? c.tealInk : c.muted}>
              {user.premium.active && user.premium.until
                ? t('profile.premium_until', 'Active until {date}', { date: fmtDate(user.premium.until) })
                : t('access.left', '{left} of {total} free questions left', { left: user.access?.free_left ?? 0, total: user.access?.free_total ?? 0 })}
            </Text>
          </View>
          <Icon name="chevronRight" size={18} color={c.muted} />
        </Pressable>
      )}

      <Group title={t('profile.group_study', 'Study')}>
        <Row first left={tile('grid', c.skyBg, c.sky)} title={t('hub.switch', 'Study category')} right={<Value text={audienceLabel} />} onPress={() => router.push('/hub')} />
        {!user.is_guest ? (
          <Row
            left={tile('calendarCheck', c.tealSoft, c.teal)}
            title={t('profile.study_plan', 'Study plan')}
            right={<Value text={plan.data?.plan ? t('profile.plan_day', 'Day {day} of {total}', { day: plan.data.plan.day, total: plan.data.plan.total_days }) : t('profile.plan_none', 'Set up')} />}
            onPress={() => router.push('/study-plan')}
          />
        ) : null}
        {!user.is_guest ? <Row left={tile('download', c.plumBg, c.plum)} title={t('offline.title', 'Offline downloads')} subtitle={t('profile.offline_sub', 'Study without internet')} onPress={() => router.push('/downloads')} /> : null}
        {features.widget ? <Row left={tile('sparkle', c.sandBg, c.sand)} title={t('widget.title', 'Home screen widget')} subtitle={t('widget.row_sub', 'Your streak and exam countdown at a glance')} onPress={() => router.push('/widget' as never)} /> : null}
      </Group>

      <Group title={t('profile.group_prefs', 'Preferences')}>
        {showLanguages ? <Row first left={tile('lang', c.skyBg, c.sky)} title={t('profile.app_language', 'App language')} right={<Value text={langName(user.app_locale)} />} onPress={() => setPicker('app')} /> : null}
        {showLanguages ? <Row left={tile('globe', c.tealSoft, c.teal)} title={t('profile.content_language', 'Content language')} subtitle={t('profile.content_language_sub', 'Questions, explanations and notes')} right={<Value text={langName(user.content_locale)} />} onPress={() => setPicker('content')} /> : null}
        <Row first={!showLanguages} left={tile('eye', c.plumBg, c.plum)} title={t('profile.dark_mode', 'Dark mode')} right={<Switch value={themeMode === 'dark'} onChange={toggleDark} label={t('profile.dark_mode', 'Dark mode')} />} />
        {!user.is_guest ? (
          <Row
            left={tile('bell', c.amberSoft, c.amberInk)}
            title={t('notif.settings_short', 'Notifications')}
            subtitle={reminders.enabled ? t('profile.reminder_at', 'Every day at {time}', { time: reminderAt }) : t('nset.row_sub', 'Reminders, exams, offers')}
            onPress={() => router.push('/notification-settings' as never)}
          />
        ) : (
          <Row
            left={tile('bell', c.amberSoft, c.amberInk)}
            title={t('profile.reminder', 'Daily study reminder')}
            subtitle={reminders.enabled ? t('profile.reminder_at', 'Every day at {time}', { time: reminderAt }) : t('profile.reminder_off', 'Off')}
            right={<Switch value={reminders.enabled} onChange={toggleGuestReminder} label={t('profile.reminder', 'Daily study reminder')} />}
          />
        )}
      </Group>

      {!user.is_guest ? (
        <Group title={t('profile.group_account', 'Account & support')}>
          <Row first left={tile('gift', c.sandBg, c.sand)} title={t('profile.invite', 'Invite friends')} right={<Value text={features.referral_rewards ? t('profile.invite_sub', 'You both get 1 month') : t('profile.invite_share', 'Share the app')} />} onPress={() => router.push('/invite')} />
          <Row left={tile('phone', c.skyBg, c.sky)} title={t('profile.devices', 'Devices')} right={<Value text={deviceCount} />} onPress={() => router.push('/profile/devices')} />
          <Row left={tile('chat', c.tealSoft, c.teal)} title={t('profile.help', 'Help & support')} right={<Value text="Telegram" />} onPress={() => config.data && Linking.openURL(config.data.support.telegram)} />
          <Row left={tile('shield', c.chip, c.textSoft)} title={t('profile.privacy', 'Privacy policy')} onPress={() => config.data && WebBrowser.openBrowserAsync(config.data.legal.privacy_url)} />
          <Row left={tile('note', c.chip, c.textSoft)} title={t('profile.terms', 'Terms of use')} onPress={() => config.data && WebBrowser.openBrowserAsync(config.data.legal.terms_url)} />
        </Group>
      ) : null}

      <Card>
        <Row first left={tile('logout', c.chip, c.textSoft)} title={t('profile.logout', 'Log out')} onPress={logOut} />
        {/* Account deletion stays one tap away in the app (App Store 5.1.1(v)). */}
        {!user.is_guest ? <Row left={tile('trash', c.stopBg, c.stop)} title={t('profile.delete', 'Delete account')} danger onPress={deleteAccount} /> : null}
      </Card>

      {/* About: the medical-content disclaimer the stores expect (App Store 1.4.1). */}
      <View style={{ gap: 4, paddingHorizontal: 4, alignItems: 'center' }} accessibilityRole="text">
        <Text variant="caption" color={c.muted} align="center">
          {t('profile.about_version', 'MedAlbumin {version}', { version: Constants.expoConfig?.version ?? '' })}
        </Text>
        <Text variant="caption" color={c.muted} align="center">
          {t('profile.disclaimer', 'For exam study, not medical advice. Questions, notes and calculators are study material. Don’t use them to diagnose or treat patients.')}
        </Text>
      </View>

      <PickerSheet
        visible={picker === 'app' || picker === 'content'}
        title={picker === 'app' ? t('profile.app_language', 'App language') : t('profile.content_language', 'Content language')}
        options={languages.map((l) => ({ id: l.code, label: l.native_name, sub: l.name }))}
        value={picker === 'app' ? user.app_locale : user.content_locale}
        onPick={(code) => (picker === 'app' ? setAppLanguage(code) : setContentLanguage(code))}
        onClose={() => setPicker(null)}
      />
      <PickerSheet
        visible={picker === 'time'}
        title={t('profile.reminder_time', 'Reminder time')}
        options={hours.map((h) => ({ id: h, label: h }))}
        value={user.reminder_time}
        onPick={(time) => update.mutate({ reminder_time: time })}
        onClose={() => setPicker(null)}
      />
    </Screen>
  );
}

function Value({ text }: { text: string }) {
  const { c } = useTheme();
  return (
    <Pressable style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }} pointerEvents="none">
      <Text variant="small" muted>
        {text}
      </Text>
      <Icon name="chevronRight" size={16} color={c.muted} />
    </Pressable>
  );
}

/** A titled group of settings rows. */
function Group({ title, children }: { title: string; children: ReactNode }) {
  return (
    <View style={{ gap: 8 }}>
      <Text variant="overline" muted style={{ paddingHorizontal: 6 }}>
        {title}
      </Text>
      <Card>{children}</Card>
    </View>
  );
}
