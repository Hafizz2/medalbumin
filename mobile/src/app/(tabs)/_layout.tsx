import * as Haptics from 'expo-haptics';
import { Redirect, Tabs } from 'expo-router';
import type { ComponentProps } from 'react';
import { Image, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTranslation } from 'react-i18next';
import { Icon, IconName } from '../../components/Icon';
import { useAuth } from '../../store/auth';
import { useSettings } from '../../store/settings';
import { useTheme } from '../../theme';

const TABS: { name: string; icon: IconName; key: string; label: string }[] = [
  { name: 'index', icon: 'home', key: 'tabs.home', label: 'Home' },
  { name: 'progress', icon: 'chart', key: 'tabs.progress', label: 'Progress' },
  { name: 'notes', icon: 'note', key: 'tabs.notes', label: 'Notes' },
  { name: 'profile', icon: 'user', key: 'tabs.profile', label: 'Profile' },
];

type TabBarProps = Parameters<NonNullable<ComponentProps<typeof Tabs>['tabBar']>>[0];

/**
 * Floating pill tab bar, icons only (like the current Instagram / Pinterest bars).
 * The active tab gets a filled navy bubble; Profile shows the student's photo when there is one.
 * Labels stay for screen readers.
 */
function TabBar({ state, emitter, navigateToTab }: TabBarProps) {
  const { c, dark } = useTheme();
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const user = useAuth((s) => s.user);
  const labels: Record<string, string> = {
    index: t('tabs.home', 'Home'),
    progress: t('tabs.progress', 'Progress'),
    notes: t('tabs.notes', 'Notes'),
    profile: t('tabs.profile', 'Profile'),
  };

  return (
    <View
      style={{
        position: 'absolute',
        alignSelf: 'center',
        bottom: Math.max(insets.bottom, 10) + 6,
        height: 62,
        borderRadius: 99,
        paddingHorizontal: 8,
        gap: 6,
        backgroundColor: c.card,
        borderWidth: 1,
        borderColor: dark ? 'rgba(255,255,255,0.08)' : 'rgba(6,42,94,0.06)',
        flexDirection: 'row',
        alignItems: 'center',
        shadowColor: '#062A5E',
        shadowOpacity: dark ? 0.4 : 0.16,
        shadowRadius: 20,
        shadowOffset: { width: 0, height: 8 },
        elevation: 12,
      }}
    >
      {state.routes.map((route, i) => {
        const tab = TABS.find((x) => x.name === route.name);
        if (!tab) return null;
        const focused = state.index === i;
        const label = labels[tab.name] ?? tab.label;
        const ink = focused ? '#FFFFFF' : dark ? '#94A6C4' : '#6B7A90';
        return (
          <Pressable
            key={route.key}
            accessibilityRole="tab"
            accessibilityState={{ selected: focused }}
            accessibilityLabel={label}
            hitSlop={4}
            onPress={() => {
              const event = emitter.emit({ type: 'tabPress', target: route.key, canPreventDefault: true });
              if (!focused && !event.defaultPrevented) {
                void Haptics.selectionAsync().catch(() => {});
                navigateToTab(route.key);
              }
            }}
            style={({ pressed }) => ({
              width: 58,
              height: 46,
              borderRadius: 99,
              alignItems: 'center',
              justifyContent: 'center',
              backgroundColor: focused ? (dark ? c.teal : '#062A5E') : 'transparent',
              transform: [{ scale: pressed ? 0.92 : 1 }],
            })}
          >
            {tab.name === 'profile' && user?.avatar_url ? (
              <Image source={{ uri: user.avatar_url }} style={{ width: 26, height: 26, borderRadius: 13, borderWidth: 2, borderColor: focused ? c.accent : 'transparent' }} />
            ) : (
              <Icon name={tab.icon} size={22} color={ink} strokeWidth={focused ? 2.3 : 1.9} />
            )}
          </Pressable>
        );
      })}
    </View>
  );
}

export default function TabsLayout() {
  const token = useAuth((s) => s.token);
  const { c } = useTheme();
  const audience = useSettings((s) => s.audience);
  if (!token) return <Redirect href="/welcome" />;
  if (!audience) return <Redirect href="/hub" />;

  return (
    <Tabs tabBar={(props) => <TabBar {...props} />} screenOptions={{ headerShown: false, sceneStyle: { backgroundColor: c.page } }}>
      {TABS.map((tab) => (
        <Tabs.Screen key={tab.name} name={tab.name} />
      ))}
    </Tabs>
  );
}

