import AsyncStorage from '@react-native-async-storage/async-storage';
import { create } from 'zustand';
import { createJSONStorage, persist } from 'zustand/middleware';
import type { Audience } from '../api/types';

type ThemeMode = 'light' | 'dark' | 'system';

type Settings = {
  /** Chosen on the welcome screen; null until the student picks one. */
  appLocale: string | null;
  themeMode: ThemeMode;
  /** "Aa" toggle on the question screen. */
  largeText: boolean;
  /** Category picked on the hub (residents / medical students / high school). Null → show the hub. */
  audience: Audience | null;
  /** High school only: the grade (9–12) whose subjects are shown. */
  grade: number | null;
  /** Study reminders scheduled on this phone (no server involved). */
  reminders: { enabled: boolean; time: string };
  /** The friendly "turn on reminders?" card on Home was answered (yes or not now). */
  reminderPromptDone: boolean;
  /** Show "Your full access is active" on Home until the student closes it. */
  fullAccessNotice: boolean;
  setFullAccessNotice: (on: boolean) => void;
  setAppLocale: (code: string) => void;
  setReminders: (r: Partial<{ enabled: boolean; time: string }>) => void;
  setReminderPromptDone: (done: boolean) => void;
  setThemeMode: (mode: ThemeMode) => void;
  setLargeText: (on: boolean) => void;
  setAudience: (audience: Audience | null) => void;
  setGrade: (grade: number | null) => void;
};

export const useSettings = create<Settings>()(
  persist(
    (set) => ({
      appLocale: null,
      themeMode: 'light',
      largeText: false,
      audience: null,
      grade: null,
      reminders: { enabled: true, time: '19:00' },
      reminderPromptDone: false,
      fullAccessNotice: false,
      setFullAccessNotice: (fullAccessNotice) => set({ fullAccessNotice }),
      setReminders: (r) => set((st) => ({ reminders: { ...st.reminders, ...r } })),
      setReminderPromptDone: (reminderPromptDone) => set({ reminderPromptDone }),
      setAppLocale: (appLocale) => set({ appLocale }),
      setThemeMode: (themeMode) => set({ themeMode }),
      setLargeText: (largeText) => set({ largeText }),
      setAudience: (audience) => set({ audience }),
      setGrade: (grade) => set({ grade }),
    }),
    { name: 'medalbumin.settings', storage: createJSONStorage(() => AsyncStorage) },
  ),
);

/** The current category and grade, as query params for catalogue endpoints. */
export function audienceQuery(audience: Audience | null, grade: number | null): string {
  if (!audience) return '';
  return `audience=${audience}${audience === 'highschool' && grade ? `&grade=${grade}` : ''}`;
}
