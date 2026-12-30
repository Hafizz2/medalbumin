import { useQuery } from '@tanstack/react-query';
import { useFocusEffect } from 'expo-router';
import { useCallback } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { api } from '../api/client';
import { useAuth } from '../store/auth';
import { useTheme } from '../theme';
import { Icon } from './Icon';
import { Text } from './Text';
import { Card, IconTile } from './ui';

type Link = { connected: boolean; username: string | null; url: string | null };

/**
 * "Updates on Telegram": links the account to the MedAlbumin bot so account updates
 * also arrive there. Opens Telegram with a one-time code; nothing about payments here.
 */
export function TelegramConnectCard() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const guest = useAuth((s) => s.user?.is_guest);
  const q = useQuery({ queryKey: ['telegram-link'], queryFn: () => api<Link>('/me/telegram-link'), enabled: !guest, staleTime: 0 });

  // Coming back from Telegram: show "Connected".
  useFocusEffect(useCallback(() => void q.refetch(), [q.refetch]));

  if (guest || !q.data || (!q.data.connected && !q.data.url)) return null;
  const connected = q.data.connected;

  return (
    <Card>
      <Pressable
        accessibilityRole="button"
        disabled={connected}
        onPress={() => q.data?.url && Linking.openURL(q.data.url)}
        style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, opacity: pressed ? 0.8 : 1 })}
      >
        <IconTile icon="send" bg="#E3F3FB" ink="#229ED9" size={36} iconSize={16} />
        <View style={{ flex: 1, gap: 2 }}>
          <Text variant="bodyStrong" style={{ fontSize: 14 }}>
            {t('tg.title', 'Updates on Telegram')}
          </Text>
          <Text variant="caption" muted>
            {connected
              ? q.data.username
                ? t('tg.connected_as', 'Connected as @{name}', { name: q.data.username })
                : t('tg.connected', 'Connected')
              : t('tg.connect_sub', 'Get your account updates in Telegram too')}
          </Text>
        </View>
        {connected ? <Icon name="check" size={18} color={c.teal} strokeWidth={2.6} /> : (
          <Text variant="bodyStrong" style={{ fontSize: 14 }} color={c.tealInk}>
            {t('tg.connect', 'Connect')}
          </Text>
        )}
      </Pressable>
    </Card>
  );
}
