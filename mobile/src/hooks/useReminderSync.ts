import { useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { AppState } from 'react-native';
import { qk } from '../api/hooks';
import type { Home } from '../api/types';
import { clearReminders, syncReminders } from '../lib/reminders';
import { useAuth } from '../store/auth';
import { useSettings } from '../store/settings';

/**
 * Keeps the study reminders planned on this phone up to date: after every fresh Home load
 * (so a finished quiz cancels tonight's reminder), when the app comes back to the front,
 * and when the student changes the reminder time or switches reminders off.
 */
export function useReminderSync() {
  const qc = useQueryClient();
  const token = useAuth((s) => s.token);
  const reminders = useSettings((s) => s.reminders);

  useEffect(() => {
    if (!token) {
      void clearReminders();
      return;
    }
    const run = () => void syncReminders({ ...reminders, home: qc.getQueryData<Home>(qk.home) });
    run();
    const unsub = qc.getQueryCache().subscribe((e) => {
      if (e.type === 'updated' && e.query.queryKey[0] === qk.home[0] && e.action.type === 'success') run();
    });
    const app = AppState.addEventListener('change', (s) => s === 'active' && run());
    return () => {
      unsub();
      app.remove();
    };
  }, [qc, token, reminders]);
}
