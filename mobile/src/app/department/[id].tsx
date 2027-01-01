import { useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useDepartment } from '../../api/hooks';
import { IconButton } from '../../components/Button';
import { Icon } from '../../components/Icon';
import { ErrorState, Header, Screen, Skeleton } from '../../components/Screen';
import { Text } from '../../components/Text';
import { fmtNumber } from '../../lib/format';
import { useQuizLauncher } from '../../hooks/useQuizLauncher';
import { fonts, useTheme } from '../../theme';

/** Questions per start: a study round, and a mock exam (timed by the server, per question). */
const STUDY_SIZE = 20;
const EXAM_SIZE = 50;

/**
 * 12 · Department: two choices only, each going straight into questions from the whole department.
 * Study mode shows the answer and explanation after each question; Exam mode is timed, with the
 * answers at the end.
 */
export default function Department() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const q = useDepartment(Number(id));
  const { launch, starting, variables } = useQuizLauncher();
  const d = q.data;

  const start = (mode: 'practice' | 'timed') => {
    if (!d || starting) return;
    const size = Math.min(d.questions, mode === 'timed' ? EXAM_SIZE : STUDY_SIZE);
    launch({ source: 'builder', department_ids: [d.id], size, mode, title: d.name });
  };

  const Choice = ({ mode, icon, title, body, tone }: { mode: 'practice' | 'timed'; icon: string; title: string; body: string; tone: [string, string, string] }) => {
    const busy = starting && variables?.mode === mode;
    return (
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={`${title}. ${body}`}
        accessibilityState={{ busy, disabled: !d?.questions }}
        disabled={!d?.questions}
        onPress={() => start(mode)}
        style={({ pressed }) => ({
          backgroundColor: tone[0],
          borderRadius: 24,
          padding: 20,
          minHeight: 132,
          gap: 14,
          opacity: d?.questions ? 1 : 0.5,
          transform: [{ scale: pressed ? 0.98 : 1 }],
        })}
      >
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
          <View style={{ width: 48, height: 48, borderRadius: 16, backgroundColor: tone[1], alignItems: 'center', justifyContent: 'center' }}>
            {busy ? <ActivityIndicator color={tone[2]} /> : <Icon name={icon} size={24} color={tone[2]} strokeWidth={2.2} />}
          </View>
          <Text style={{ flex: 1, fontFamily: fonts.display, fontSize: 22 }} color={tone[2]}>
            {title}
          </Text>
          <Icon name="arrowRight" size={20} color={tone[2]} strokeWidth={2.2} />
        </View>
        <Text style={{ fontSize: 14, lineHeight: 20 }} color={tone[2]}>
          {body}
        </Text>
      </Pressable>
    );
  };

  return (
    <Screen onRefresh={() => q.refetch()}>
      <Header title={t('department.crumb', 'Study › Department')} right={<IconButton icon="note" label={t('department.notes', 'Department notes')} onPress={() => router.push(`/notes-list?department=${id}`)} />} />

      {q.isError && !d ? (
        <ErrorState error={q.error} onRetry={() => q.refetch()} />
      ) : !d ? (
        <>
          <Skeleton height={70} />
          <Skeleton height={132} />
          <Skeleton height={132} />
        </>
      ) : (
        <>
          <View style={{ gap: 8 }}>
            <Text variant="title" style={{ fontSize: 30 }}>
              {d.name}
            </Text>
            <View style={{ flexDirection: 'row', gap: 16, flexWrap: 'wrap' }}>
              {[
                [fmtNumber(d.questions), t('department.questions', 'questions')],
                [`${d.done_pct}%`, t('department.done', 'done')],
                [d.accuracy !== null ? `${d.accuracy}%` : '—', t('department.accuracy', 'accuracy')],
              ].map(([v, l]) => (
                <Text key={l} variant="small" muted>
                  <Text variant="mono" style={{ fontSize: 14 }}>
                    {v}
                  </Text>{' '}
                  {l}
                </Text>
              ))}
            </View>
          </View>

          <Text variant="h2">{t('department.choose_mode', 'How do you want to study?')}</Text>
          <Choice
            mode="practice"
            icon="check"
            tone={[c.tealSoft, c.card, c.teal]}
            title={t('department.study_mode', 'Study mode')}
            body={t('department.study_mode_body', '{count} questions. See the right answer and the explanation after each one. No timer.', { count: Math.min(d.questions, STUDY_SIZE) })}
          />
          <Choice
            mode="timed"
            icon="timer"
            tone={[c.navy, c.navy2, c.onNavy]}
            title={t('department.exam_mode', 'Exam mode')}
            body={t('department.exam_mode_body', '{count} questions with a timer, like the real exam. Your score and the answers come at the end.', { count: Math.min(d.questions, EXAM_SIZE) })}
          />
        </>
      )}
    </Screen>
  );
}
