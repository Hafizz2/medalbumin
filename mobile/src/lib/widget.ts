import { isRunningInExpoGo } from 'expo';
import i18n from 'i18next';
import { Platform } from 'react-native';
import type { Home } from '../api/types';
import type { StreakWidgetProps } from '../widgets/types';
import { emptyWidgetProps } from '../widgets/types';

type WidgetHandle = {
  updateSnapshot: (p: StreakWidgetProps) => void;
  updateTimeline: (e: { date: Date; props: StreakWidgetProps }[]) => void;
  getTimeline?: () => Promise<{ date: Date; props: StreakWidgetProps }[]>;
  reload: () => void;
};

/** The widget exists only in development / store builds (not Expo Go, not web). */
export const widgetSupported = Platform.OS !== 'web' && !isRunningInExpoGo();

let handle: WidgetHandle | null | undefined;
function widget(): WidgetHandle | null {
  if (handle !== undefined) return handle;
  try {
    handle = widgetSupported ? ((require('../widgets/StreakWidget').default as WidgetHandle | null) ?? null) : null;
  } catch {
    handle = null;
  }
  return handle;
}

function labels(): StreakWidgetProps['l'] {
  const t = i18n.t.bind(i18n);
  return {
    dayStreak: t('widget.day_streak', 'day streak'),
    studied: t('widget.studied', 'Studied today'),
    keepIt: t('widget.keep_it', 'Study today to keep it'),
    today: t('widget.today', 'Today'),
    daysTo: t('widget.days_to', 'days to'),
    noExam: t('widget.no_exam', 'Set your exam date'),
    signIn: t('widget.sign_in', 'Open MedAlbumin to start'),
    questions: t('widget.questions', 'questions'),
    days: t('widget.days', 'days'),
    practice: t('widget.practice', 'Practice'),
    progress: t('widget.progress', 'Progress'),
    switchView: t('widget.switch_view', 'Switch view'),
    thisWeek: t('widget.this_week', 'This week'),
  };
}

/** The cheering line under the numbers. Worded here so it follows the app language. */
function mood(p: Pick<StreakWidgetProps, 'streak' | 'studiedToday' | 'answered' | 'goal' | 'daysToExam'>): Pick<StreakWidgetProps, 'message' | 'mood'> {
  const t = i18n.t.bind(i18n);
  const left = Math.max(0, p.goal - p.answered);
  if (p.answered >= p.goal && p.goal > 0) return { message: t('widget.msg_goal_done', 'Goal smashed! 🎉'), mood: 'good' };
  if (p.studiedToday) return { message: t('widget.msg_to_go', '{{n}} more to hit your goal', { n: left }), mood: 'calm' };
  if (p.streak >= 2) return { message: t('widget.msg_keep_streak', 'Don’t lose your {{n}}-day streak', { n: p.streak }), mood: 'warn' };
  if (p.daysToExam !== null && p.daysToExam >= 0 && p.daysToExam <= 14) return { message: t('widget.msg_exam_close', 'Exam soon. A few questions now!'), mood: 'warn' };
  return { message: t('widget.msg_start', 'Start a streak today 🔥'), mood: 'calm' };
}

/** One-letter weekday names for the 7 days ending today, in the app language. */
function weekLetters(week: Home['week']): string {
  const loc = i18n.language === 'am' ? 'am-ET' : i18n.language;
  return week
    .map((d) => {
      try {
        return new Date(`${d.date}T12:00:00`).toLocaleDateString(loc, { weekday: 'narrow' }).slice(0, 1);
      } catch {
        return 'MTWTFSS'[(new Date(`${d.date}T12:00:00`).getDay() + 6) % 7];
      }
    })
    .join('');
}

export function widgetPropsFrom(home: Home): StreakWidgetProps {
  const week = home.week?.length ? home.week.slice(-7) : [];
  const base = {
    signedIn: true,
    streak: home.stats.streak,
    studiedToday: home.today?.studied ?? false,
    answered: home.today?.answered ?? 0,
    goal: home.today?.goal ?? 20,
    daysToExam: home.readiness.days_to_exam,
    examLabel: home.readiness.exam_label,
  };
  const counts = week.map((d) => Math.max(0, d.answered ?? (d.studied ? 1 : 0)));
  while (counts.length < 7) counts.unshift(0);
  return {
    ...base,
    ...mood(base),
    week: week.map((d) => (d.studied ? '1' : '0')).join('').padStart(7, '0'),
    weekAnswered: counts.join(','),
    weekLetters: week.length === 7 ? weekLetters(week) : 'MTWTFSS',
    l: labels(),
  };
}

/** Sends fresh numbers to the home screen widget. On iOS it also rolls the day over at midnight. */
export function updateWidget(props: StreakWidgetProps): void {
  const w = widget();
  if (!w) return;
  try {
    if (Platform.OS === 'ios' && props.signedIn) {
      // Keep the view the student picked on the widget (streak / goal / exam) across refreshes.
      const keepView = w.getTimeline
        ? w.getTimeline().then((entries) => entries[entries.length - 1]?.props?.view).catch(() => undefined)
        : Promise.resolve(undefined);
      keepView.then((view) => {
        const now: StreakWidgetProps = { ...props, view: props.view ?? view };
        const midnight = new Date();
        midnight.setHours(24, 0, 5, 0);
        // After midnight: a new day, nothing studied yet; the streak holds until the end of that day.
        const next = {
          streak: props.studiedToday ? props.streak : 0,
          studiedToday: false,
          answered: 0,
          goal: props.goal,
          daysToExam: props.daysToExam !== null ? Math.max(0, props.daysToExam - 1) : null,
        };
        const tomorrow: StreakWidgetProps = {
          ...now,
          ...next,
          ...mood(next),
          week: (props.week.slice(1) + '0').slice(-7),
          weekAnswered: [...(props.weekAnswered ?? '0,0,0,0,0,0,0').split(',').slice(1), '0'].join(','),
          weekLetters: props.weekLetters.slice(1) + props.weekLetters.slice(0, 1),
        };
        try {
          w.updateTimeline([
            { date: new Date(), props: now },
            { date: midnight, props: tomorrow },
          ]);
        } catch {
          // Widgets are a nice extra — never break the app.
        }
      });
    } else {
      w.updateSnapshot(props);
    }
  } catch {
    // Widgets are a nice extra — never break the app.
  }
}

export function clearWidget(): void {
  updateWidget({ ...emptyWidgetProps, l: labels() });
}
