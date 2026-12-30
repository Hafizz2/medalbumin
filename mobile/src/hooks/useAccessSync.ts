import { useQueryClient, type QueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { AppState } from 'react-native';
import { api } from '../api/client';
import { qk } from '../api/hooks';
import type { User } from '../api/types';
import { notifications } from '../lib/notifications';
import { useAuth } from '../store/auth';
import { useSettings } from '../store/settings';

let lastRefresh = 0;

/**
 * Reloads the student's account (and with it what they can open). Called on sign-in
 * and launch elsewhere; here on every return to the app and when the "full access is
 * active" notification arrives. Questions are refetched when access changes.
 */
export async function refreshAccess(qc: QueryClient, force = false): Promise<void> {
  const { token } = useAuth.getState();
  if (!token || (!force && Date.now() - lastRefresh < 30_000)) return;
  lastRefresh = Date.now();
  try {
    const user = await api<User>('/me');
    useAuth.getState().setUser(user);
    qc.setQueryData(qk.me, user);
  } catch {
    // Offline: keep what we have.
  }
}

export function useAccessSync() {
  const qc = useQueryClient();
  const token = useAuth((s) => s.token);

  // Notice the switch to full access, however the new profile arrived (launch, sign-in, refresh).
  useEffect(
    () =>
      useAuth.subscribe((state, prev) => {
        const now = state.user?.access?.tier;
        const before = prev.user?.access?.tier;
        if (!now || now === before) return;
        if (now === 'full' && before && before !== 'full' && state.user?.id === prev.user?.id) {
          useSettings.getState().setFullAccessNotice(true);
        }
        if (now !== 'full') useSettings.getState().setFullAccessNotice(false);
        // What the student may open changed: refetch every list and question.
        if (before) void qc.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me' && q.queryKey[0] !== 'config' });
      }),
    [qc],
  );

  useEffect(() => {
    if (!token) return;
    const app = AppState.addEventListener('change', (s) => s === 'active' && void refreshAccess(qc));
    return () => app.remove();
  }, [token, qc]);

  useEffect(() => {
    const N = notifications();
    if (!N) return;
    const isApproval = (data: unknown) => ['access_active', 'payment_approved'].includes((data as { type?: string } | undefined)?.type ?? '');
    const received = N.addNotificationReceivedListener((n) => isApproval(n.request.content.data) && void refreshAccess(qc, true));
    const tapped = N.addNotificationResponseReceivedListener((r) => isApproval(r.notification.request.content.data) && void refreshAccess(qc, true));
    return () => {
      received.remove();
      tapped.remove();
    };
  }, [qc]);
}
