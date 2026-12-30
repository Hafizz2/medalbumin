import { useRouter } from 'expo-router';
import { Alert } from 'react-native';
import { useTranslation } from 'react-i18next';
import { ApiError } from '../api/client';
import { useStartQuiz, type StartQuiz } from '../api/hooks';
import { isOnline } from '../lib/network';
import { loadPack, useOffline } from '../offline/store';
import { useAuth } from '../store/auth';

/**
 * Finds a downloaded pack that covers what the student asked for, so a quiz can run with no internet.
 * Packs are per department (pack id = department id) and list their subcategories.
 */
async function offlineTarget(body: StartQuiz): Promise<{ pack: number; sub?: number } | null> {
  const packs = useOffline.getState().packs;
  const ids = Object.keys(packs).map(Number);
  if (!ids.length) return null;

  const dept = body.department_ids?.length === 1 ? body.department_ids[0] : undefined;
  if (dept && packs[dept]) return { pack: dept };

  const sub = body.subcategory_ids?.length === 1 ? body.subcategory_ids[0] : undefined;
  if (sub) {
    for (const id of ids) {
      const pack = await loadPack(id);
      if (pack?.subcategories.some((s) => s.id === sub)) return { pack: id, sub };
    }
  }
  return null;
}

/**
 * Starts a quiz session and opens it. Locked questions (402) get a plain message:
 * guests are offered a free account; nobody is told to pay or upgrade (store rules).
 * With no internet it opens the same questions from a downloaded pack, or points to Downloads.
 */
export function useQuizLauncher() {
  const { t } = useTranslation();
  const router = useRouter();
  const start = useStartQuiz();

  const goOffline = async (body: StartQuiz) => {
    const target = await offlineTarget(body);
    if (target) {
      router.push({ pathname: '/offline/quiz', params: { pack: String(target.pack), ...(target.sub ? { sub: String(target.sub) } : {}), size: String(body.size ?? 20) } });
      return;
    }
    Alert.alert(t('offline.quiz_title', 'You’re offline'), t('offline.quiz_body', 'Download a department while you have internet, then practise its questions anywhere.'), [
      { text: t('common.not_now', 'Not now'), style: 'cancel' },
      { text: t('offline.open_downloads', 'Open my downloads'), onPress: () => router.push('/downloads') },
    ]);
  };

  const launch = (body: StartQuiz) => {
    if (!isOnline()) {
      void goOffline(body);
      return;
    }
    start.mutate(body, {
      onSuccess: (payload) => router.push(`/quiz/${payload.session.id}`),
      onError: (e) => {
        if (e instanceof ApiError && e.kind === 'offline') {
          void goOffline(body);
        } else if (e instanceof ApiError && e.kind === 'premium') {
          if (useAuth.getState().user?.is_guest) {
            Alert.alert(t('access.guest_done_title', 'Free questions done'), t('access.guest_done_body', 'Create a free account to save your progress and get more free questions.'), [
              { text: t('common.not_now', 'Not now'), style: 'cancel' },
              { text: t('access.create', 'Create a free account'), onPress: () => router.push('/sign-in?mode=signup') },
            ]);
          } else {
            Alert.alert(t('access.locked_title', 'Not in your free questions'), e.message);
          }
        } else {
          Alert.alert(t('quiz.cant_start', 'Can’t start yet'), e instanceof ApiError ? e.message : t('common.error_body', 'Please try again.'));
        }
      },
    });
  };

  return { launch, starting: start.isPending, variables: start.variables };
}
