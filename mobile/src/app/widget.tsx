import { useState } from 'react';
import { Alert, Platform, Pressable, Text as RNText, View } from 'react-native';
import Svg, { Circle } from 'react-native-svg';
import { useTranslation } from 'react-i18next';
import { useHome } from '../api/hooks';
import { Button } from '../components/Button';
import { Icon } from '../components/Icon';
import { ErrorState, Header, Screen, Skeleton } from '../components/Screen';
import { Text } from '../components/Text';
import { Card, Segmented } from '../components/ui';
import { updateWidget, widgetPropsFrom, widgetSupported } from '../lib/widget';
import { fonts, useTheme } from '../theme';
import type { StreakWidgetProps } from '../widgets/types';

const NAVY = '#062A5E';
const TEAL = '#14BCC4';
const SOFT = '#A9BBD8';
const AMBER = '#FBBF77';
const FLAME = '#FF9F43';

/** Live preview of the home screen widget, and how to add it on iPhone and Android. */
export default function WidgetScreen() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const home = useHome();
  const [platform, setPlatform] = useState<'ios' | 'android'>(Platform.OS === 'android' ? 'android' : 'ios');

  const props = home.data ? widgetPropsFrom(home.data) : null;

  const refresh = () => {
    if (!props) return;
    updateWidget(props);
    Alert.alert(t('widget.updated', 'Widget updated'), t('widget.updated_body', 'Your home screen widget now shows the latest numbers.'));
  };

  const iosSteps = [
    t('widget.ios1', 'Touch and hold an empty area of your home screen until the apps jiggle.'),
    t('widget.ios2', 'Tap “Edit” (or +) in the top corner, then search for MedAlbumin.'),
    t('widget.ios3', 'Pick small, medium or large and tap “Add Widget”.'),
    t('widget.ios4', 'For the lock screen: touch and hold the lock screen → Customize → Lock Screen → tap the widget area → MedAlbumin.'),
  ];
  const androidSteps = [
    t('widget.and1', 'Touch and hold an empty area of your home screen.'),
    t('widget.and2', 'Tap “Widgets”, then find MedAlbumin in the list.'),
    t('widget.and3', 'Touch and hold “MedAlbumin streak” and drop it on your home screen.'),
    t('widget.and4', 'Touch and hold the widget to resize it — wider shows more.'),
  ];

  return (
    <Screen onRefresh={() => home.refetch()}>
      <Header title={t('widget.title', 'Home screen widget')} />
      <View style={{ gap: 4 }}>
        <Text variant="h1">{t('widget.headline', 'Your streak, always in sight')}</Text>
        <Text variant="small" muted>
          {t('widget.intro', 'See your streak, today’s goal and days to your exam without opening the app. Tap ⇄ on the widget to switch what it shows. Try it below.')}
        </Text>
      </View>

      {home.isError && !home.data ? (
        <ErrorState error={home.error} onRetry={() => home.refetch()} />
      ) : !props ? (
        <Skeleton height={330} radius={24} />
      ) : (
        <View style={{ gap: 14, alignItems: 'center', paddingVertical: 18, borderRadius: 24, backgroundColor: c.chip }}>
          <View style={{ flexDirection: 'row', gap: 14 }}>
            <SmallPreview p={props} />
            <LockPreview p={props} />
          </View>
          <MediumPreview p={props} />
          <Text variant="caption" muted>
            {t('widget.preview_note', 'Live preview with your real numbers')}
          </Text>
        </View>
      )}

      {widgetSupported ? (
        <Button title={t('widget.refresh', 'Update widget now')} icon="refresh" variant="soft" onPress={refresh} disabled={!props} />
      ) : (
        <Card tone="teal" style={{ padding: 14, flexDirection: 'row', gap: 10 }}>
          <Icon name="sparkle" size={18} color={c.teal} />
          <Text variant="small" style={{ flex: 1 }} color={c.tealInk}>
            {t('widget.expo_go', 'Widgets can’t run inside Expo Go. Install the MedAlbumin app build (development or store build) to add the widget — this preview shows exactly how it will look.')}
          </Text>
        </Card>
      )}

      <Text variant="h2">{t('widget.how', 'How to add it')}</Text>
      <Segmented
        value={platform}
        onChange={setPlatform}
        options={[
          { id: 'ios', label: 'iPhone' },
          { id: 'android', label: 'Android' },
        ]}
      />
      <Card style={{ padding: 16, gap: 12 }}>
        {(platform === 'ios' ? iosSteps : androidSteps).map((s, i) => (
          <View key={i} style={{ flexDirection: 'row', gap: 12 }}>
            <View style={{ width: 24, height: 24, borderRadius: 12, backgroundColor: c.navy, alignItems: 'center', justifyContent: 'center' }}>
              <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 12 }} color={c.onNavy}>
                {i + 1}
              </Text>
            </View>
            <Text variant="small" style={{ flex: 1, lineHeight: 20 }}>
              {s}
            </Text>
          </View>
        ))}
      </Card>
    </Screen>
  );
}

const CARD = '#0F4590';
const TRACK = '#1D4C8F';

type View3 = NonNullable<StreakWidgetProps['view']>;

function mood(p: StreakWidgetProps) {
  return p.mood === 'good' ? TEAL : p.mood === 'warn' ? AMBER : SOFT;
}

function message(p: StreakWidgetProps) {
  return p.message || (p.studiedToday ? p.l.studied : p.l.keepIt);
}

function nextView(v: View3, p: StreakWidgetProps): View3 {
  const hasExam = p.daysToExam !== null && p.daysToExam >= 0;
  return v === 'streak' ? 'goal' : v === 'goal' ? (hasExam ? 'exam' : 'streak') : 'streak';
}

/** Today's goal as a ring, like the widget's gauge. */
function Ring({ p, size, center = true }: { p: StreakWidgetProps; size: number; center?: boolean }) {
  const goal = p.goal > 0 ? p.goal : 20;
  const answered = Math.max(0, Math.min(p.answered, goal));
  const stroke = Math.max(4, Math.round(size * 0.11));
  const r = (size - stroke) / 2;
  const len = 2 * Math.PI * r;
  return (
    <View style={{ width: size, height: size, alignItems: 'center', justifyContent: 'center' }}>
      <Svg width={size} height={size} style={{ position: 'absolute', transform: [{ rotate: '-90deg' }] }}>
        <Circle cx={size / 2} cy={size / 2} r={r} stroke={TRACK} strokeWidth={stroke} fill="none" />
        {answered > 0 ? (
          <Circle cx={size / 2} cy={size / 2} r={r} stroke={answered >= goal ? TEAL : FLAME} strokeWidth={stroke} fill="none" strokeLinecap="round" strokeDasharray={`${(len * answered) / goal} ${len}`} />
        ) : null}
      </Svg>
      {center ? <RNText style={{ fontFamily: fonts.displayBold, fontSize: Math.round(size * 0.3), color: '#FFFFFF' }}>{answered}</RNText> : null}
    </View>
  );
}

/** Questions per day this week; today is orange. */
function Bars({ p, height, barWidth, letters }: { p: StreakWidgetProps; height: number; barWidth: number; letters: boolean }) {
  const counts = (p.weekAnswered ?? '0,0,0,0,0,0,0').split(',').map((n) => Math.max(0, Number(n) || 0));
  const max = Math.max(1, ...counts);
  return (
    <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: Math.max(4, Math.round(barWidth * 0.6)) }}>
      {counts.map((n, i) => {
        const on = p.week[i] === '1' || n > 0;
        return (
          <View key={i} style={{ alignItems: 'center', gap: 3 }}>
            <View style={{ width: barWidth, height: on ? Math.max(6, Math.round((height * n) / max)) : 4, borderRadius: barWidth / 2, backgroundColor: on ? (i === 6 ? FLAME : TEAL) : TRACK }} />
            {letters ? <RNText style={{ fontSize: 9, color: i === 6 ? '#FFFFFF' : SOFT, fontFamily: fonts.bodyMedium }}>{p.weekLetters[i] ?? ''}</RNText> : null}
          </View>
        );
      })}
    </View>
  );
}

function Switch({ onPress, label }: { onPress: () => void; label: string }) {
  return (
    <Pressable onPress={onPress} hitSlop={8} accessibilityRole="button" accessibilityLabel={label} style={{ width: 26, height: 26, borderRadius: 13, backgroundColor: CARD, alignItems: 'center', justifyContent: 'center' }}>
      <RNText style={{ color: '#FFFFFF', fontSize: 13, fontFamily: fonts.bodySemibold }}>⇄</RNText>
    </Pressable>
  );
}

function Streak({ p, size }: { p: StreakWidgetProps; size: number }) {
  return (
    <View>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}>
        <RNText style={{ fontSize: Math.round(size * 0.6), opacity: p.studiedToday ? 1 : 0.55 }}>🔥</RNText>
        <RNText style={{ fontFamily: fonts.displayBold, fontSize: size, color: '#FFFFFF' }}>{p.streak}</RNText>
      </View>
      <RNText style={{ fontFamily: fonts.bodySemibold, fontSize: 12, color: SOFT }}>{p.l.dayStreak}</RNText>
    </View>
  );
}

function Exam({ p, size }: { p: StreakWidgetProps; size: number }) {
  const hasExam = p.daysToExam !== null && p.daysToExam >= 0;
  return (
    <View>
      <RNText style={{ fontFamily: fonts.displayBold, fontSize: size, color: '#FFFFFF' }}>{hasExam ? p.daysToExam : '—'}</RNText>
      <RNText numberOfLines={2} style={{ fontFamily: fonts.bodyMedium, fontSize: 11, color: SOFT }}>
        {hasExam ? `${p.l.daysTo} ${p.examLabel}` : p.l.noExam}
      </RNText>
    </View>
  );
}

function Goal({ p, ring }: { p: StreakWidgetProps; ring: number }) {
  const goal = p.goal > 0 ? p.goal : 20;
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
      <Ring p={p} size={ring} />
      <View>
        <RNText style={{ fontFamily: fonts.bodySemibold, fontSize: 11, color: SOFT }}>{p.l.today}</RNText>
        <RNText style={{ fontFamily: fonts.displayBold, fontSize: 20, color: p.answered >= goal ? TEAL : '#FFFFFF' }}>
          {Math.min(p.answered, goal)}/{goal}
        </RNText>
        <RNText style={{ fontFamily: fonts.body, fontSize: 10, color: SOFT }}>{p.l.questions ?? 'questions'}</RNText>
      </View>
    </View>
  );
}

/** Small widget: one thing at a time; ⇄ flips it, just like on the home screen. */
function SmallPreview({ p }: { p: StreakWidgetProps }) {
  const [view, setView] = useState<View3>('streak');
  const title = view === 'goal' ? p.l.today : view === 'exam' ? (p.l.days ?? 'days') : 'MedAlbumin';
  return (
    <View style={{ width: 158, height: 158, borderRadius: 24, backgroundColor: NAVY, padding: 14, justifyContent: 'space-between' }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <RNText style={{ fontFamily: fonts.bodySemibold, fontSize: 10, letterSpacing: 0.6, color: SOFT }}>{title.toUpperCase()}</RNText>
        <Switch label={p.l.switchView ?? 'Switch view'} onPress={() => setView(nextView(view, p))} />
      </View>
      {view === 'goal' ? <Goal p={p} ring={56} /> : view === 'exam' ? <Exam p={p} size={34} /> : <Streak p={p} size={36} />}
      <View style={{ gap: 6 }}>
        {view === 'streak' ? <Bars p={p} height={14} barWidth={9} letters={false} /> : null}
        <RNText numberOfLines={1} style={{ fontFamily: fonts.bodySemibold, fontSize: 11, color: mood(p) }}>
          {message(p)}
        </RNText>
      </View>
    </View>
  );
}

/** Medium widget: streak and week on the left; goal or exam on the right (⇄), and Practice. */
function MediumPreview({ p }: { p: StreakWidgetProps }) {
  const [view, setView] = useState<View3>('goal');
  return (
    <View style={{ width: 330, height: 158, borderRadius: 24, backgroundColor: NAVY, padding: 14, flexDirection: 'row', gap: 12 }}>
      <View style={{ flex: 1, justifyContent: 'space-between' }}>
        <Streak p={p} size={34} />
        <View style={{ gap: 5 }}>
          <Bars p={p} height={18} barWidth={10} letters />
          <RNText numberOfLines={1} style={{ fontFamily: fonts.bodySemibold, fontSize: 11, color: mood(p) }}>
            {message(p)}
          </RNText>
        </View>
      </View>
      <View style={{ flex: 1, borderRadius: 18, backgroundColor: CARD, padding: 12, justifyContent: 'space-between' }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <RNText style={{ fontFamily: fonts.bodySemibold, fontSize: 10, letterSpacing: 0.6, color: SOFT }}>{(view === 'exam' ? (p.l.days ?? 'days') : p.l.today).toUpperCase()}</RNText>
          <Switch label={p.l.switchView ?? 'Switch view'} onPress={() => setView(view === 'exam' ? 'goal' : 'exam')} />
        </View>
        {view === 'exam' ? <Exam p={p} size={26} /> : <Goal p={p} ring={44} />}
        <View style={{ alignSelf: 'flex-start', paddingHorizontal: 12, height: 28, borderRadius: 14, backgroundColor: TEAL, justifyContent: 'center' }}>
          <RNText style={{ fontFamily: fonts.bodySemibold, fontSize: 12, color: NAVY }}>▶ {p.l.practice ?? 'Practice'}</RNText>
        </View>
      </View>
    </View>
  );
}

/** iPhone lock-screen style (monochrome): the goal ring with your streak inside. */
function LockPreview({ p }: { p: StreakWidgetProps }) {
  return (
    <View style={{ width: 158, height: 158, borderRadius: 24, backgroundColor: '#1B2433', alignItems: 'center', justifyContent: 'center', gap: 10 }}>
      <RNText style={{ fontFamily: fonts.displayMedium, fontSize: 30, color: '#FFFFFF' }}>9:41</RNText>
      <View style={{ width: 58, height: 58, alignItems: 'center', justifyContent: 'center' }}>
        <View style={{ position: 'absolute' }}>
          <Ring p={p} size={58} center={false} />
        </View>
        <RNText style={{ fontSize: 11 }}>🔥</RNText>
        <RNText style={{ fontFamily: fonts.displayBold, fontSize: 15, color: '#FFFFFF' }}>{p.streak}</RNText>
      </View>
    </View>
  );
}
