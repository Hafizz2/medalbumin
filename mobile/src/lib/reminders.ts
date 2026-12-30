import i18n from 'i18next';
import type { Home } from '../api/types';
import { notifications } from './notifications';

/**
 * Study reminders that live on the phone. The server does not send them: the app plans
 * the next week of reminders itself every time it has fresh Home data (app start, after a
 * quiz), so they work offline, for guests, and stop as soon as the student turns them off.
 *
 * What gets planned:
 * - a daily reminder at the chosen time, skipped today once the student has studied;
 * - a "streak ends at midnight" nudge at 21:30 on a day with no study yet;
 * - an exam countdown at 08:00, 30 / 14 / 7 / 3 / 1 days before the exam date.
 */

const PREFIX = 'ma-local-';
const DAYS_AHEAD = 7;
const STREAK_HOUR = 21;
const STREAK_MINUTE = 30;
const COUNTDOWN = [30, 14, 7, 3, 1];

export type ReminderInput = {
  enabled: boolean;
  /** "HH:MM", 24-hour. */
  time: string;
  home?: Pick<Home, 'stats' | 'today' | 'readiness'> | null;
};

type Planned = { id: string; date: Date; title: string; body: string; type: string };

function at(dayOffset: number, hour: number, minute: number): Date {
  const d = new Date();
  d.setDate(d.getDate() + dayOffset);
  d.setHours(hour, minute, 0, 0);
  return d;
}

function dailyText(day: number, streak: number): { title: string; body: string } {
  const t = i18n.t.bind(i18n);
  // Today with a streak: protect it. Day 3 onwards: the student hasn't opened the app since.
  if (streak > 0 && day === 0) {
    return {
      title: t('remind.streak_title', 'Keep your {n}-day streak', { n: streak }),
      body: t('remind.streak_body', 'A few questions today and it keeps growing.'),
    };
  }
  if (day >= 3) {
    return {
      title: t('remind.back_title', 'Your place is saved'),
      body: t('remind.back_body', 'Pick up where you left off. Ten questions is a good restart.'),
    };
  }
  const options = [
    { title: t('remind.daily1_title', 'Time for today’s questions'), body: t('remind.daily1_body', 'Ten questions now keeps you on track for your exam.') },
    { title: t('remind.daily2_title', 'A quick round?'), body: t('remind.daily2_body', 'A 10-minute session is enough for today.') },
    { title: t('remind.daily3_title', 'Ready to study?'), body: t('remind.daily3_body', 'Revise a topic or try a few past questions.') },
  ];
  return options[(new Date().getDate() + day) % options.length];
}

/** Works out every reminder for the coming week. Exported for tests and the settings preview. */
export function planReminders({ enabled, time, home }: ReminderInput, now = new Date()): Planned[] {
  if (!enabled) return [];
  const [h, m] = time.split(':').map(Number);
  const hour = Number.isFinite(h) ? h : 19;
  const minute = Number.isFinite(m) ? m : 0;
  const studiedToday = home?.today?.studied ?? false;
  const streak = home?.stats?.streak ?? 0;
  const out: Planned[] = [];

  for (let day = 0; day < DAYS_AHEAD; day++) {
    if (day === 0 && studiedToday) continue;
    const date = at(day, hour, minute);
    if (date <= now) continue;
    out.push({ id: `${PREFIX}daily-${day}`, date, type: 'reminder', ...dailyText(day, streak) });
  }

  const saver = at(0, STREAK_HOUR, STREAK_MINUTE);
  if (streak >= 2 && !studiedToday && saver > now && !(hour === STREAK_HOUR && Math.abs(minute - STREAK_MINUTE) < 45)) {
    out.push({
      id: `${PREFIX}streak`,
      date: saver,
      type: 'streak',
      title: i18n.t('remind.saver_title', 'Your {n}-day streak ends at midnight', { n: streak }),
      body: i18n.t('remind.saver_body', 'Answer a few questions to keep it.'),
    });
  }

  const days = home?.readiness?.days_to_exam;
  if (typeof days === 'number' && days > 0) {
    const label = home?.readiness?.exam_label || i18n.t('remind.your_exam', 'your exam');
    for (const k of COUNTDOWN) {
      const offset = days - k;
      if (offset < 0 || offset > 60) continue;
      const date = at(offset, 8, 0);
      if (date <= now) continue;
      out.push({
        id: `${PREFIX}exam-${k}`,
        date,
        type: 'exam_countdown',
        title: k === 1 ? i18n.t('remind.exam_tomorrow', '{exam} is tomorrow', { exam: label }) : i18n.t('remind.exam_days', '{n} days to {exam}', { n: k, exam: label }),
        body: k === 1 ? i18n.t('remind.exam_tomorrow_body', 'Light revision today, and get a good night’s sleep.') : i18n.t('remind.exam_days_body', 'A short session every day adds up.'),
      });
    }
  }
  return out;
}

let lastKey = '';

/** Replaces this app's scheduled reminders with a fresh plan. Safe to call often. */
export async function syncReminders(input: ReminderInput): Promise<void> {
  const N = notifications();
  if (!N) return;
  try {
    const perm = await N.getPermissionsAsync();
    const planned = perm.granted ? planReminders(input) : [];
    const key = planned.map((p) => `${p.id}@${p.date.getTime()}:${p.title}`).join('|');
    if (key === lastKey) return;

    const scheduled = await N.getAllScheduledNotificationsAsync();
    await Promise.all(scheduled.filter((s) => s.identifier.startsWith(PREFIX)).map((s) => N.cancelScheduledNotificationAsync(s.identifier)));
    for (const p of planned) {
      await N.scheduleNotificationAsync({
        identifier: p.id,
        content: { title: p.title, body: p.body, data: { type: p.type, category: 'reminders', local: true } },
        trigger: { type: N.SchedulableTriggerInputTypes.DATE, date: p.date, channelId: 'reminders' },
      });
    }
    lastKey = key;
  } catch {
    // Reminders are a nice extra — never break the app.
  }
}

/** Removes every reminder this app planned (sign-out, reminders switched off). */
export async function clearReminders(): Promise<void> {
  lastKey = '(cleared)'; // forces the cancel below even if nothing was planned
  await syncReminders({ enabled: false, time: '19:00' });
}
