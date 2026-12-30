import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { registerPushToken } from '../../hooks/usePushNotifications';
import { permissionState, PermissionState, requestPermission } from '../../lib/notifications';
import { useSettings } from '../../store/settings';
import { useTheme } from '../../theme';
import { Button } from '../Button';
import { Text } from '../Text';
import { Card, IconTile } from '../ui';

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

  return (
    <Card tone="navy" style={{ padding: 16, gap: 12 }}>
      <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
        <IconTile icon="bell" bg="rgba(255,255,255,0.1)" ink={c.accent} />
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="bodyStrong" color={c.onNavy}>
            {t('remind.prompt_title', 'Get a daily study reminder?')}
          </Text>
          <Text variant="caption" color={c.onNavySoft}>
            {t('remind.prompt_body_v2', 'One reminder at {time} on days you haven’t studied, your exam countdown, and updates about your account. Change it any time in Profile → Notifications.', { time: label })}
          </Text>
        </View>
      </View>
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <View style={{ flex: 1 }}>
          <Button title={t('remind.turn_on', 'Turn on')} variant="accent" size="md" onPress={turnOn} />
        </View>
        <View style={{ flex: 1 }}>
          <Button title={t('remind.not_now', 'Not now')} variant="light" size="md" onPress={() => setDone(true)} />
        </View>
      </View>
    </Card>
  );
}
