import { Button, Capsule, Circle, Gauge, HStack, Image, Link, Spacer, Text, VStack, ZStack } from '@expo/ui/swift-ui';
import {
  background,
  buttonStyle,
  containerBackground,
  contentTransition,
  font,
  foregroundStyle,
  frame,
  gaugeStyle,
  lineLimit,
  minimumScaleFactor,
  padding,
  scaleEffect,
  shapes,
  tint,
  widgetURL,
} from '@expo/ui/swift-ui/modifiers';
import { createWidget, type WidgetEnvironment } from 'expo-widgets';
import type { StreakWidgetProps } from './types';

/**
 * iOS home screen + lock screen widget (SwiftUI via Expo UI, iOS 17+ for the tap-to-switch button).
 *
 * Sizes: small, medium, large on the Home Screen; circular, rectangular and inline on the Lock Screen.
 * The switch button flips the widget between streak, today's goal and exam countdown without opening
 * the app: its onPress returns new props, which expo-widgets stores in the timeline and redraws.
 *
 * Runs in the widget's own runtime: no hooks, no outside variables — everything it needs comes in `props`.
 */
const StreakWidget = (props: StreakWidgetProps, env: WidgetEnvironment) => {
  'widget';
  const navyTop = '#0B3D85';
  const navy = '#062A5E';
  const card = '#0F4590';
  const track = '#1D4C8F';
  const teal = '#14BCC4';
  const flame = '#FF9F43';
  const amber = '#FBBF77';
  const soft = '#A9BBD8';
  const white = '#FFFFFF';

  const p = props ?? ({} as StreakWidgetProps);
  const l = p.l ?? ({} as StreakWidgetProps['l']);
  const family = env.widgetFamily ?? 'systemSmall';
  const streak = p.streak ?? 0;
  const goal = p.goal && p.goal > 0 ? p.goal : 20;
  const answered = Math.max(0, p.answered ?? 0);
  const done = answered >= goal;
  const studied = !!p.studiedToday;
  const hasExam = p.daysToExam !== null && p.daysToExam !== undefined && p.daysToExam >= 0;
  const week = p.week ?? '0000000';
  const letters = p.weekLetters ?? 'MTWTFSS';
  const counts = (p.weekAnswered ?? '0,0,0,0,0,0,0').split(',').map((n) => Math.max(0, Number(n) || 0));
  const goalText = `${Math.min(answered, goal)}/${goal}`;
  const message = p.message || (studied ? (l.studied ?? 'Studied today') : (l.keepIt ?? 'Study today to keep it'));
  const moodColor = p.mood === 'good' ? teal : p.mood === 'warn' ? amber : soft;
  const view = p.view ?? 'streak';
  const nextView = view === 'streak' ? 'goal' : view === 'goal' ? (hasExam ? 'exam' : 'streak') : 'streak';
  const flameColor = studied ? flame : '#7F93B5';
  const bg = containerBackground({ type: 'linearGradient', colors: [navyTop, navy], startPoint: { x: 0, y: 0 }, endPoint: { x: 1, y: 1 } }, 'widget');
  const home = widgetURL('medalbumin://');

  const label = (text: string, color = soft, size = 11) => (
    <Text modifiers={[font({ size, weight: 'semibold' }), foregroundStyle(color), lineLimit(1), minimumScaleFactor(0.7)]}>{text}</Text>
  );
  const big = (text: string, size: number, color = white) => (
    <Text modifiers={[font({ size, weight: 'bold', design: 'rounded' }), foregroundStyle(color), lineLimit(1), minimumScaleFactor(0.5), contentTransition('numericText')]}>{text}</Text>
  );

  /** Goal ring: fills as today's questions are answered, teal once the goal is done. */
  const ring = (scale: number) => (
    <Gauge
      value={Math.min(answered, goal)}
      min={0}
      max={goal}
      currentValueLabel={<Text modifiers={[font({ size: 13, weight: 'bold', design: 'rounded' })]}>{`${Math.min(answered, goal)}`}</Text>}
      modifiers={[gaugeStyle('circularCapacity'), tint(done ? teal : flame), scaleEffect(scale)]}
    >
      <Text>{l.today ?? 'Today'}</Text>
    </Gauge>
  );

  /** Seven little bars: how many questions each day, today on the right in orange. */
  const bars = (h: number, w: number, withLetters: boolean) => {
    const max = Math.max(1, ...counts);
    return (
      <HStack alignment="bottom" spacing={Math.max(4, Math.round(w * 0.6))}>
        {[0, 1, 2, 3, 4, 5, 6].map((i) => {
          const on = week[i] === '1' || counts[i] > 0;
          const bh = on ? Math.max(6, Math.round((h * counts[i]) / max)) : 4;
          return (
            <VStack key={i} spacing={3}>
              <Capsule modifiers={[foregroundStyle(on ? (i === 6 ? flame : teal) : track), frame({ width: w, height: bh })]} />
              {withLetters ? label(letters[i] ?? '', i === 6 ? white : soft, 9) : null}
            </VStack>
          );
        })}
      </HStack>
    );
  };

  /** The little round button that flips views. Works right on the Home Screen (iOS 17+). */
  const switcher = (
    <Button target="switch" onPress={() => ({ view: nextView })} modifiers={[buttonStyle('plain')]}>
      <ZStack>
        <Circle modifiers={[foregroundStyle(card), frame({ width: 26, height: 26 })]} />
        <Image systemName="arrow.triangle.2.circlepath" size={11} color={white} />
      </ZStack>
    </Button>
  );

  const pill = (text: string, icon: string, url: string, filled: boolean) => (
    <Link destination={url}>
      <HStack spacing={5} modifiers={[padding({ horizontal: 12, vertical: 7 }), background(filled ? teal : card, shapes.capsule())]}>
        <Image systemName={icon as never} size={11} color={filled ? navy : white} />
        {label(text, filled ? navy : white, 12)}
      </HStack>
    </Link>
  );

  // ── Not signed in ───────────────────────────────────────────────────────────────────────────
  if (!p.signedIn) {
    if (family === 'accessoryCircular' || family === 'accessoryRectangular' || family === 'accessoryInline') {
      return (
        <HStack spacing={4} modifiers={[home]}>
          <Image systemName="flame.fill" size={14} />
          <Text modifiers={[font({ size: 12, weight: 'semibold' }), lineLimit(1)]}>MedAlbumin</Text>
        </HStack>
      );
    }
    return (
      <VStack spacing={8} modifiers={[bg, home]}>
        <ZStack>
          <Circle modifiers={[foregroundStyle(card), frame({ width: 52, height: 52 })]} />
          <Image systemName="flame.fill" size={26} color={flame} />
        </ZStack>
        <Text modifiers={[font({ size: 13, weight: 'semibold' }), foregroundStyle(white), lineLimit(2), minimumScaleFactor(0.8)]}>{l.signIn ?? 'Open MedAlbumin to start'}</Text>
      </VStack>
    );
  }

  // ── Lock Screen ─────────────────────────────────────────────────────────────────────────────
  if (family === 'accessoryInline') {
    return (
      <Text modifiers={[home]}>{`🔥 ${streak} · ${l.today ?? 'Today'} ${goalText}`}</Text>
    );
  }

  if (family === 'accessoryCircular') {
    return (
      <Gauge
        value={Math.min(answered, goal)}
        min={0}
        max={goal}
        currentValueLabel={
          <VStack spacing={0}>
            <Image systemName="flame.fill" size={11} />
            <Text modifiers={[font({ size: 16, weight: 'bold', design: 'rounded' })]}>{`${streak}`}</Text>
          </VStack>
        }
        modifiers={[gaugeStyle('circularCapacity'), home]}
      >
        <Text>{l.dayStreak ?? 'day streak'}</Text>
      </Gauge>
    );
  }

  if (family === 'accessoryRectangular') {
    return (
      <VStack alignment="leading" spacing={3} modifiers={[home]}>
        <HStack spacing={4}>
          <Image systemName="flame.fill" size={13} />
          <Text modifiers={[font({ size: 15, weight: 'bold', design: 'rounded' }), lineLimit(1)]}>{`${streak} ${l.dayStreak ?? 'day streak'}`}</Text>
        </HStack>
        <Gauge value={Math.min(answered, goal)} min={0} max={goal} modifiers={[gaugeStyle('linearCapacity')]}>
          <Text modifiers={[font({ size: 11 })]}>{`${l.today ?? 'Today'} ${goalText}`}</Text>
        </Gauge>
        <Text modifiers={[font({ size: 11 }), lineLimit(1)]}>{hasExam ? `${p.daysToExam} ${l.daysTo ?? 'days to'} ${p.examLabel ?? ''}` : message}</Text>
      </VStack>
    );
  }

  // ── Home Screen pieces ──────────────────────────────────────────────────────────────────────
  const streakPanel = (size: number) => (
    <VStack alignment="leading" spacing={2}>
      <HStack spacing={5}>
        <Image systemName="flame.fill" size={Math.round(size * 0.6)} color={flameColor} />
        {big(`${streak}`, size)}
      </HStack>
      {label(l.dayStreak ?? 'day streak', soft, 12)}
    </VStack>
  );

  const examPanel = (size: number) => (
    <VStack alignment="leading" spacing={2}>
      <HStack spacing={5}>
        <Image systemName="calendar" size={Math.round(size * 0.5)} color={teal} />
        {big(hasExam ? `${p.daysToExam}` : '—', size)}
      </HStack>
      {label(hasExam ? `${l.daysTo ?? 'days to'} ${p.examLabel ?? ''}` : (l.noExam ?? 'Set your exam date'), soft, 11)}
    </VStack>
  );

  const goalPanel = (scale: number) => (
    <HStack spacing={10}>
      {ring(scale)}
      <VStack alignment="leading" spacing={1}>
        {label(l.today ?? 'Today', soft, 11)}
        {big(goalText, 20, done ? teal : white)}
        {label(l.questions ?? 'questions', soft, 10)}
      </VStack>
    </HStack>
  );

  // ── Small: one thing at a time, flip with the button ────────────────────────────────────────
  if (family === 'systemSmall') {
    const title = view === 'goal' ? (l.today ?? 'Today') : view === 'exam' ? (l.days ?? 'days') : 'MedAlbumin';
    return (
      <VStack alignment="leading" spacing={6} modifiers={[bg, home]}>
        <HStack spacing={4}>
          {label(title.toUpperCase(), soft, 10)}
          <Spacer />
          {switcher}
        </HStack>
        <Spacer />
        {view === 'goal' ? goalPanel(1.15) : view === 'exam' ? examPanel(34) : streakPanel(38)}
        <Spacer />
        {view === 'streak' ? bars(14, 9, false) : null}
        {label(message, moodColor, 11)}
      </VStack>
    );
  }

  // ── Medium: streak on the left, goal or exam on the right (flip), quick practice ───────────
  if (family === 'systemMedium') {
    return (
      <HStack spacing={12} modifiers={[bg, home]}>
        <VStack alignment="leading" spacing={6} modifiers={[frame({ maxWidth: 10000, maxHeight: 10000, alignment: 'topLeading' })]}>
          {streakPanel(36)}
          <Spacer />
          {bars(18, 10, true)}
          {label(message, moodColor, 11)}
        </VStack>
        <VStack alignment="leading" spacing={8} modifiers={[padding({ all: 12 }), background(card, shapes.roundedRectangle({ cornerRadius: 18 })), frame({ maxWidth: 10000, maxHeight: 10000, alignment: 'topLeading' })]}>
          <HStack spacing={4}>
            {label((view === 'exam' ? (l.days ?? 'days') : (l.today ?? 'Today')).toUpperCase(), soft, 10)}
            <Spacer />
            {switcher}
          </HStack>
          {view === 'exam' ? examPanel(26) : goalPanel(1)}
          <Spacer />
          {pill(l.practice ?? 'Practice', 'play.fill', 'medalbumin://quiz/builder', true)}
        </VStack>
      </HStack>
    );
  }

  // ── Large (and iPad extra large): everything, with this week's chart ────────────────────────
  return (
    <VStack alignment="leading" spacing={12} modifiers={[bg, home]}>
      <HStack spacing={10}>
        {streakPanel(44)}
        <Spacer />
        {ring(1.25)}
      </HStack>
      <HStack spacing={6} modifiers={[padding({ horizontal: 12, vertical: 8 }), background(card, shapes.capsule())]}>
        <Image systemName={p.mood === 'good' ? 'party.popper.fill' : p.mood === 'warn' ? 'exclamationmark.circle.fill' : 'sparkles'} size={12} color={moodColor} />
        {label(message, white, 12)}
      </HStack>
      <HStack spacing={10}>
        <VStack alignment="leading" spacing={4} modifiers={[padding({ all: 12 }), background(card, shapes.roundedRectangle({ cornerRadius: 16 })), frame({ maxWidth: 10000, alignment: 'leading' })]}>
          {label(l.today ?? 'Today', soft, 11)}
          {big(goalText, 24, done ? teal : white)}
          {label(l.questions ?? 'questions', soft, 10)}
        </VStack>
        <VStack alignment="leading" spacing={4} modifiers={[padding({ all: 12 }), background(card, shapes.roundedRectangle({ cornerRadius: 16 })), frame({ maxWidth: 10000, alignment: 'leading' })]}>
          {label(hasExam ? (p.examLabel ?? '') : (l.noExam ?? 'Set your exam date'), soft, 11)}
          {big(hasExam ? `${p.daysToExam}` : '—', 24)}
          {label(l.days ?? 'days', soft, 10)}
        </VStack>
      </HStack>
      <VStack alignment="leading" spacing={6}>
        {label(l.thisWeek ?? 'This week', soft, 11)}
        {bars(44, 18, true)}
      </VStack>
      <Spacer />
      <HStack spacing={8}>
        {pill(l.practice ?? 'Practice', 'play.fill', 'medalbumin://quiz/builder', true)}
        {pill(l.progress ?? 'Progress', 'chart.bar.fill', 'medalbumin://progress', false)}
      </HStack>
    </VStack>
  );
};

export default createWidget('StreakWidget', StreakWidget);
