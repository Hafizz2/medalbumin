import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { registerPushToken } from '../../hooks/usePushNotifications';
import { permissionState, PermissionState, requestPermission } from '../../lib/notifications';
import { useSettings } from '../../store/settings';
import { fonts, useTheme } from '../../theme';
import { Icon } from '../Icon';
import { Text } from '../Text';

/**
 * Asks, in our own words first, whether the student wants study reminders. Only a "Turn on"
 * tap shows the system permission prompt, so nobody gets it out of the blue after sign-in.
 */
export function ReminderPrompt() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const done = useSettings((s) => s.reminderPromptDone);
  const setDone = useSettings((s) => s.setReminderPromptDone);
  const setReminders = useSettings((s) => s.setReminders);
  const time = useSettings((s) => s.reminders.time);
  const [perm, setPerm] = useState<PermissionState | null>(null);

  useFocusEffect(
    useCallback(() => {
      if (!done) permissionState().then(setPerm);
    }, [done]),
  );

  if (done || perm !== 'undetermined') return null;

  const [h, m] = time.split(':').map(Number);
  const at = new Date();
  at.setHours(h || 19, m || 0, 0, 0);
  const label = at.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

  const turnOn = async () => {
    const p = await requestPermission();
    setPerm(p);
    setReminders({ enabled: p === 'granted' });
    setDone(true);
    if (p === 'granted') void registerPushToken();
  };

  // One slim row: bell, a short question, a Turn on pill and a close button.
  return (
    <View style={{ backgroundColor: c.navy, borderRadius: 18, paddingVertical: 10, paddingLeft: 12, paddingRight: 8, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
      <Icon name="bell" size={18} color={c.accent} />
      <View style={{ flex: 1, gap: 1 }}>
        <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 14, lineHeight: 18 }} color={c.onNavy} numberOfLines={1}>
          {t('remind.prompt_title_short', 'Daily study reminder?')}
        </Text>
        <Text variant="caption" color={c.onNavySoft} numberOfLines={2}>
          {t('remind.prompt_body_short', 'At {time} on days you haven’t studied.', { time: label })}
        </Text>
      </View>
      <Pressable
        accessibilityRole="button"
        onPress={turnOn}
        style={({ pressed }) => ({ height: 34, paddingHorizontal: 14, borderRadius: 99, backgroundColor: c.accent, justifyContent: 'center', opacity: pressed ? 0.8 : 1 })}
      >
        <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color="#062A5E">
          {t('remind.turn_on', 'Turn on')}
        </Text>
      </Pressable>
      <Pressable accessibilityRole="button" accessibilityLabel={t('remind.not_now', 'Not now')} onPress={() => setDone(true)} hitSlop={8} style={{ padding: 4 }}>
        <Icon name="close" size={16} color={c.onNavySoft} />
      </Pressable>
    </View>
  );
}
