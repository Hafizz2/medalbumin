/** What the widget shows first. Students switch it by tapping the widget's switch button. */
export type WidgetView = 'streak' | 'goal' | 'exam';

/** Everything the home screen widget shows. Labels are passed in, already in the app language. */
export type StreakWidgetProps = {
  signedIn: boolean;
  /** Set by the widget itself when the student taps its switch button. */
  view?: WidgetView;
  streak: number;
  studiedToday: boolean;
  answered: number;
  goal: number;
  daysToExam: number | null;
  examLabel: string;
  /** Last 7 days, oldest first: "1" studied, "0" not. */
  week: string;
  /** Questions answered on each of the same 7 days, comma separated, e.g. "12,0,5,20,8,0,3". */
  weekAnswered?: string;
  /** Single-letter day names for the same 7 days, e.g. "TWTFSSM". */
  weekLetters: string;
  /** A short cheering line for today, already worded by the app (see lib/widget.ts). */
  message?: string;
  /** good = goal done, warn = streak at risk, calm = everything else. */
  mood?: 'good' | 'warn' | 'calm';
  l: {
    dayStreak: string;
    studied: string;
    keepIt: string;
    today: string;
    daysTo: string;
    noExam: string;
    signIn: string;
    questions?: string;
    days?: string;
    practice?: string;
    progress?: string;
    switchView?: string;
    thisWeek?: string;
  };
};

export const emptyWidgetProps: StreakWidgetProps = {
  signedIn: false,
  streak: 0,
  studiedToday: false,
  answered: 0,
  goal: 20,
  daysToExam: null,
  examLabel: '',
  week: '0000000',
  weekAnswered: '0,0,0,0,0,0,0',
  weekLetters: 'MTWTFSS',
  message: '',
  mood: 'calm',
  l: {
    dayStreak: 'day streak',
    studied: 'Studied today',
    keepIt: 'Study today to keep it',
    today: 'Today',
    daysTo: 'days to',
    noExam: 'Set your exam date',
    signIn: 'Open MedAlbumin to start',
    questions: 'questions',
    days: 'days',
    practice: 'Practice',
    progress: 'Progress',
    switchView: 'Switch view',
    thisWeek: 'This week',
  },
};
