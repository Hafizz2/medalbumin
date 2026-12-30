import { Box, CircularProgressIndicator, Column, Row, Spacer, Text } from '@expo/ui/jetpack-compose';
import { background, clickable, cornerRadius, fillMaxSize, height, openURL, padding, size, width } from '@expo/ui/jetpack-compose/modifiers';
import { createWidget, type WidgetEnvironment } from 'expo-widgets';
import type { StreakWidgetProps } from './types';

/**
 * Android home screen widget (Jetpack Glance via Expo UI). Resizable from a 2×1 strip up to the full screen.
 *
 * Four layouts, picked from the widget's real size:
 *   strip   (one row high)   – streak, cheering line, today's goal when wide enough
 *   compact (2×2, 3×2 …)     – one thing at a time; the round switch button flips streak / goal / exam
 *   wide    (4×2, 5×2)       – streak and week on the left, goal or exam on the right (flip), Practice
 *   large   (4×4 and up)     – everything: goal ring, exam, this week's chart, Practice and Progress
 *
 * Tapping the switch button runs its handler in the widget runtime; the props it returns are saved by
 * expo-widgets and the widget redraws, without opening the app. Other taps open the app (openURL).
 *
 * Runs in the widget's own runtime: no hooks, no outside variables — everything comes in `props` and `env`.
 * Android widgets cannot use weights, so every piece is sized from `env.widgetSize` (dp), which
 * patches/expo-widgets+*.patch adds. Without the patch it lays out for a 2×2 cell.
 */
const StreakWidget = (props: StreakWidgetProps, env: WidgetEnvironment) => {
  'widget';
  const navy = '#062A5E';
  const card = '#0F4590';
  const track = '#1D4C8F';
  const teal = '#14BCC4';
  const soft = '#A9BBD8';
  const amber = '#FBBF77';
  const flame = '#FF9F43';
  const white = '#FFFFFF';

  // The widget can be drawn before the app has sent any numbers.
  const p = props ?? ({} as StreakWidgetProps);
  const l = p.l ?? ({} as StreakWidgetProps['l']);
  const streak = p.streak ?? 0;
  const goal = p.goal && p.goal > 0 ? p.goal : 20;
  const answered = Math.max(0, Math.min(p.answered ?? 0, goal));
  const done = answered >= goal;
  const studied = !!p.studiedToday;
  const week = p.week ?? '0000000';
  const letters = p.weekLetters ?? 'MTWTFSS';
  const counts = (p.weekAnswered ?? '0,0,0,0,0,0,0').split(',').map((n) => Math.max(0, Number(n) || 0));
  const hasExam = p.daysToExam !== null && p.daysToExam !== undefined && p.daysToExam >= 0;
  const goalText = `${answered}/${goal}`;
  const message = p.message || (studied ? (l.studied ?? 'Studied today') : (l.keepIt ?? 'Study today to keep it'));
  const moodColor = p.mood === 'good' ? teal : p.mood === 'warn' ? amber : soft;
  const view = p.view ?? 'streak';
  const nextView = view === 'streak' ? 'goal' : view === 'goal' ? (hasExam ? 'exam' : 'streak') : 'streak';
  const examText = hasExam ? `${l.daysTo ?? 'days to'} ${p.examLabel ?? ''}` : (l.noExam ?? 'Set your exam date');

  const clamp = (v: number, lo: number, hi: number) => Math.max(lo, Math.min(hi, v));
  const ws = (env as { widgetSize?: { width: number; height: number } } | undefined)?.widgetSize;
  const known = !!ws && ws.width > 0 && ws.height > 0;
  const W = known ? Math.floor(ws!.width) : 170;
  const H = known ? Math.floor(ws!.height) : 170;
  const pad = W < 220 || H < 120 ? 12 : 16;
  const iw = W - pad * 2;
  const ih = H - pad * 2;
  const frame = known ? size(W, H) : fillMaxSize();
  const openApp = openURL('medalbumin://');

  const vgap = (n: number) => (n > 0 ? <Spacer modifiers={[height(n)]} /> : null);
  const hgap = (n: number) => (n > 0 ? <Spacer modifiers={[width(n)]} /> : null);
  const txt = (s: string, color: string, fontSize: number, bold = false, w?: number) => (
    <Text color={color} maxLines={1} modifiers={w ? [width(w)] : undefined} style={{ fontSize, fontWeight: bold ? 'bold' : 'normal' }}>
      {s}
    </Text>
  );

  /** Flame and the streak number. */
  const head = (num: number) => (
    <Row verticalAlignment="center">
      <Text style={{ fontSize: Math.round(num * 0.62) }}>🔥</Text>
      {hgap(Math.round(num * 0.14))}
      <Text color={white} maxLines={1} style={{ fontSize: num, fontWeight: 'bold' }}>
        {`${streak}`}
      </Text>
    </Row>
  );

  /** Goal ring with today's count in the middle; teal once the goal is done. */
  const ring = (s: number) => (
    <Box contentAlignment="center" modifiers={[size(s, s)]}>
      <CircularProgressIndicator progress={answered / goal} color={done ? teal : flame} trackColor={track} modifiers={[size(s, s)]} />
      <Column horizontalAlignment="center">
        <Text color={white} maxLines={1} style={{ fontSize: Math.round(s * 0.3), fontWeight: 'bold' }}>
          {`${answered}`}
        </Text>
        {s >= 56 ? txt(`/${goal}`, soft, Math.round(s * 0.16)) : null}
      </Column>
    </Box>
  );

  /** Seven bars sized by questions answered that day, spanning exactly `w`; today is orange. */
  const bars = (w: number, h: number, withLetters: boolean) => {
    const bw = clamp(Math.floor(w / 11), 6, 26);
    const gap = Math.floor((w - bw * 7) / 6);
    const max = Math.max(1, ...counts);
    const letterH = withLetters ? 14 : 0;
    const area = h - letterH;
    return (
      <Row verticalAlignment="bottom">
        {[0, 1, 2, 3, 4, 5, 6].map((i) => {
          const on = week[i] === '1' || counts[i] > 0;
          const bh = on ? clamp(Math.round((area * counts[i]) / max), 6, area) : 4;
          return (
            <Row key={i} verticalAlignment="bottom">
              {i > 0 ? hgap(gap) : null}
              <Column horizontalAlignment="center" modifiers={[width(bw)]}>
                {vgap(area - bh)}
                <Box modifiers={[size(bw, bh), background(on ? (i === 6 ? flame : teal) : track), cornerRadius(Math.min(6, Math.floor(bw / 2)))]} />
                {withLetters ? vgap(3) : null}
                {withLetters ? txt(letters[i] ?? '', i === 6 ? white : soft, 9, i === 6) : null}
              </Column>
            </Row>
          );
        })}
      </Row>
    );
  };

  /** Round button that flips streak / goal / exam inside the widget. */
  const switcher = (
    <Box contentAlignment="center" modifiers={[size(28, 28), background(card), cornerRadius(14), clickable(() => ({ view: nextView }))]}>
      <Text color={white} style={{ fontSize: 13, fontWeight: 'bold' }}>
        ⇄
      </Text>
    </Box>
  );

  /** Capsule link into the app. */
  const pill = (text: string, url: string, filled: boolean, w: number) => (
    <Box contentAlignment="center" modifiers={[size(w, 32), background(filled ? teal : card), cornerRadius(16), openURL(url)]}>
      <Text color={filled ? navy : white} maxLines={1} style={{ fontSize: 12, fontWeight: 'bold' }}>
        {text}
      </Text>
    </Box>
  );

  // ── Not signed in yet ───────────────────────────────────────────────────────────────────────
  if (!p.signedIn) {
    return (
      <Box contentAlignment="center" modifiers={[frame, background(navy), cornerRadius(24), openApp]}>
        <Column horizontalAlignment="center" modifiers={[width(iw)]}>
          <Box contentAlignment="center" modifiers={[size(ih < 90 ? 34 : 52, ih < 90 ? 34 : 52), background(card), cornerRadius(ih < 90 ? 17 : 26)]}>
            <Text style={{ fontSize: ih < 90 ? 18 : 26 }}>🔥</Text>
          </Box>
          {vgap(6)}
          <Text color="#F3F6FA" maxLines={2} style={{ fontSize: 13, fontWeight: 'bold', textAlign: 'center' }}>
            {l.signIn ?? 'Open MedAlbumin to start'}
          </Text>
        </Column>
      </Box>
    );
  }

  // ── Strip: one row high (2×1, 4×1, 5×1) ─────────────────────────────────────────────────────
  if (ih < 84) {
    const num = clamp(Math.round(ih * 0.52), 18, 34);
    const split = iw >= 230;
    const ringS = split ? clamp(ih, 36, 52) : 0;
    const leftW = iw - (split ? ringS + 12 : 0);
    return (
      <Box contentAlignment="centerStart" modifiers={[frame, background(navy), cornerRadius(24), openApp]}>
        <Row verticalAlignment="center" modifiers={[padding(pad, 0, pad, 0)]}>
          <Row verticalAlignment="center" modifiers={[width(leftW)]}>
            {head(num)}
            {hgap(10)}
            <Column>
              {txt(l.dayStreak ?? 'day streak', white, 13, true)}
              {ih >= 44 ? txt(message, moodColor, 11) : null}
            </Column>
          </Row>
          {split ? hgap(12) : null}
          {split ? ring(ringS) : null}
        </Row>
      </Box>
    );
  }

  // ── Large: 4×4 and up ───────────────────────────────────────────────────────────────────────
  if (iw >= 230 && ih >= 250) {
    const ringS = clamp(Math.round(Math.min(iw, ih) * 0.24), 56, 92);
    const num = clamp(Math.round(ringS * 0.62), 34, 56);
    const cardW = Math.floor((iw - 10) / 2);
    const cardH = 74;
    const pillW = Math.floor((iw - 10) / 2);
    const fixed = ringS + 12 + 34 + 12 + cardH + 12 + 16 + 6 + 12 + 32;
    const chartH = clamp(ih - fixed, 36, 120);
    const extra = Math.max(0, ih - fixed - chartH);
    return (
      <Box modifiers={[frame, background(navy), cornerRadius(24), openApp]}>
        <Column modifiers={[padding(pad, pad + Math.floor(extra / 2), pad, 0)]}>
          <Row verticalAlignment="center">
            <Column modifiers={[width(iw - ringS)]}>
              {head(num)}
              {txt(l.dayStreak ?? 'day streak', soft, 13, true)}
            </Column>
            {ring(ringS)}
          </Row>
          {vgap(12)}
          <Box contentAlignment="centerStart" modifiers={[size(iw, 34), background(card), cornerRadius(17)]}>
            <Row modifiers={[padding(12, 0, 12, 0)]}>{txt(message, moodColor, 12, true, iw - 24)}</Row>
          </Box>
          {vgap(12)}
          <Row>
            <Box contentAlignment="centerStart" modifiers={[size(cardW, cardH), background(card), cornerRadius(16)]}>
              <Column modifiers={[padding(12, 0, 12, 0)]}>
                {txt(l.today ?? 'Today', soft, 11, true)}
                {txt(goalText, done ? teal : white, 22, true)}
                {txt(l.questions ?? 'questions', soft, 10)}
              </Column>
            </Box>
            {hgap(10)}
            <Box contentAlignment="centerStart" modifiers={[size(cardW, cardH), background(card), cornerRadius(16), openURL('medalbumin://study-plan')]}>
              <Column modifiers={[padding(12, 0, 12, 0)]}>
                {txt(hasExam ? (p.examLabel ?? '') : (l.noExam ?? 'Set your exam date'), soft, 11, true, cardW - 24)}
                {txt(hasExam ? `${p.daysToExam}` : '—', white, 22, true)}
                {txt(l.days ?? 'days', soft, 10)}
              </Column>
            </Box>
          </Row>
          {vgap(12)}
          {txt(l.thisWeek ?? 'This week', soft, 11, true)}
          {vgap(6)}
          {bars(iw, chartH, true)}
          {vgap(12)}
          <Row>
            {pill(`▶ ${l.practice ?? 'Practice'}`, 'medalbumin://quiz/builder', true, pillW)}
            {hgap(10)}
            {pill(l.progress ?? 'Progress', 'medalbumin://progress', false, pillW)}
          </Row>
        </Column>
      </Box>
    );
  }

  // ── Wide: two columns (4×2, 5×2, 4×3) ───────────────────────────────────────────────────────
  if (iw >= 230) {
    const colGap = 12;
    const leftW = Math.floor(iw * 0.48);
    const rightW = iw - leftW - colGap;
    const inner = rightW - 24;
    const num = clamp(Math.round(Math.min(leftW * 0.3, ih * 0.3)), 28, 56);
    const headH = Math.round(num * 1.25) + 17;
    const showBars = ih - headH - 15 >= 30;
    const barsH = showBars ? clamp(ih - headH - 15 - 16, 22, 64) : 0;
    const showPill = ih >= 130;
    const ringS = clamp(ih - 28 - 8 - (showPill ? 40 : 0) - 24, 40, 76);

    return (
      <Box modifiers={[frame, background(navy), cornerRadius(24), openApp]}>
        <Row modifiers={[padding(pad, pad, pad, pad)]}>
          <Column modifiers={[width(leftW), height(ih)]}>
            {head(num)}
            {txt(l.dayStreak ?? 'day streak', soft, 13, true)}
            {showBars ? vgap(ih - headH - barsH - 15 - 6) : vgap(ih - headH - 15)}
            {showBars ? bars(leftW, barsH, barsH >= 40) : null}
            {showBars ? vgap(6) : null}
            {txt(message, moodColor, 11, false, leftW)}
          </Column>
          {hgap(colGap)}
          <Box modifiers={[size(rightW, ih), background(card), cornerRadius(18)]}>
            <Column modifiers={[padding(12, 12, 12, 12)]}>
              <Row verticalAlignment="center">
                {txt((view === 'exam' ? (l.days ?? 'days') : (l.today ?? 'Today')).toUpperCase(), soft, 10, true, inner - 28)}
                {switcher}
              </Row>
              {vgap(8)}
              {view === 'exam' ? (
                <Column>
                  {txt(hasExam ? `${p.daysToExam}` : '—', white, clamp(Math.round(ringS * 0.5), 22, 36), true)}
                  {txt(examText, soft, 11, false, inner)}
                </Column>
              ) : (
                <Row verticalAlignment="center">
                  {ring(ringS)}
                  {hgap(10)}
                  <Column modifiers={[width(Math.max(0, inner - ringS - 10))]}>
                    {txt(goalText, done ? teal : white, 18, true)}
                    {txt(l.questions ?? 'questions', soft, 10)}
                  </Column>
                </Row>
              )}
              {showPill ? vgap(Math.max(8, ih - 24 - 28 - 8 - ringS - 32)) : null}
              {showPill ? pill(`▶ ${l.practice ?? 'Practice'}`, 'medalbumin://quiz/builder', true, inner) : null}
            </Column>
          </Box>
        </Row>
      </Box>
    );
  }

  // ── Compact: one thing at a time (2×2, 2×3, 3×2 …) ──────────────────────────────────────────
  const title = view === 'goal' ? (l.today ?? 'Today') : view === 'exam' ? (l.days ?? 'days') : 'MedAlbumin';
  const headerH = 28;
  const msgH = 15;
  const bodyH = ih - headerH - msgH - 12;
  const num = clamp(Math.round(Math.min(iw * 0.32, bodyH * 0.45)), 26, 60);
  const ringS = clamp(Math.min(iw - 8, bodyH - 8), 44, 110);
  const showBars = view === 'streak' && bodyH - Math.round(num * 1.25) - 17 >= 26;
  const barsH = showBars ? clamp(bodyH - Math.round(num * 1.25) - 17 - 10, 16, 40) : 0;

  return (
    <Box modifiers={[frame, background(navy), cornerRadius(24), openApp]}>
      <Column modifiers={[padding(pad, pad, pad, pad)]}>
        <Row verticalAlignment="center">
          {txt(title.toUpperCase(), soft, 10, true, iw - 28)}
          {switcher}
        </Row>
        <Box contentAlignment={view === 'goal' ? 'center' : 'centerStart'} modifiers={[size(iw, bodyH + 6)]}>
          {view === 'goal' ? (
            ring(ringS)
          ) : view === 'exam' ? (
            <Column>
              {txt(hasExam ? `${p.daysToExam}` : '—', white, num, true)}
              {txt(examText, soft, 11, false, iw)}
            </Column>
          ) : (
            <Column>
              {head(num)}
              {txt(l.dayStreak ?? 'day streak', soft, 13, true)}
              {showBars ? vgap(10) : null}
              {showBars ? bars(iw, barsH, false) : null}
            </Column>
          )}
        </Box>
        {vgap(6)}
        {txt(view === 'goal' ? `${l.today ?? 'Today'} ${goalText}` : message, view === 'goal' && done ? teal : moodColor, 11, true, iw)}
      </Column>
    </Box>
  );
};

export default createWidget('StreakWidget', StreakWidget);
