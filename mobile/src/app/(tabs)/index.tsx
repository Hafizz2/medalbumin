import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, Pressable, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useDepartments, useFeatures, useHome } from '../../api/hooks';
import { AnnouncementCarousel } from '../../components/home/AnnouncementCarousel';
import { BigLink, DepartmentGrid, HomeTopBar } from '../../components/home/HomeParts';
import { AccessCard } from '../../components/home/AccessCard';
import { ReminderPrompt } from '../../components/home/ReminderPrompt';
import { ReadinessCard, ReadyHeadline, StartCards, StatTiles } from '../../components/home/Dashboard';
import { useQuizLauncher } from '../../hooks/useQuizLauncher';
import { useSettings } from '../../store/settings';
import { ActionGrid } from '../../components/ActionGrid';
import { Brand } from '../../components/Brand';
import { IconButton } from '../../components/Button';
import { Icon } from '../../components/Icon';
import { ErrorState, Screen, Skeleton } from '../../components/Screen';
import { Text } from '../../components/Text';
import { Card, IconTile, SectionTitle } from '../../components/ui';
import { fmtMinutes } from '../../lib/format';
import { useQuickActions } from '../../hooks/useQuickActions';
import { useAuth } from '../../store/auth';
import { fonts, TAB_BAR_SPACE, useTheme } from '../../theme';

/** 02 · Home — medical students: readiness, exams & topics, past questions, notes. */
function MedicalHome() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const home = useHome();
  const departments = useDepartments();
  const quiz = useQuizLauncher();
  const user = useAuth((s) => s.user);
  const h = home.data;

  const features = useFeatures();
  const tiles = useQuickActions(h?.counts).slice(0, 6);

  const exam = h?.next_exam;
  const examDate = exam?.starts_at ? new Date(exam.starts_at) : null;

  return (
    <Screen onRefresh={() => home.refetch()} bottomInset={TAB_BAR_SPACE} contentStyle={{ gap: 10 }}>
      <HomeTopBar unread={!!h?.unread_notifications} avatarUrl={h?.avatar_url} initials={h?.initials} />
      <AnnouncementCarousel />
      <AccessCard />
      <ReminderPrompt />

      {home.isError && !h ? (
        <ErrorState error={home.error} onRetry={() => home.refetch()} />
      ) : !h ? (
        <>
          <Skeleton height={48} />
          <Skeleton height={190} radius={24} />
          <Skeleton height={64} />
          <Skeleton height={180} />
        </>
      ) : (
        <>
          <ReadyHeadline h={h} />


          <ReadinessCard h={h} />
          <StatTiles h={h} />
          <StartCards
            onResume={() => router.push('/papers')}
            starting={quiz.starting}
            onChallenge={() =>
              quiz.launch({ source: 'builder', mode: 'practice', size: 20, pools: ['unused', 'wrong'], department_ids: departments.data?.data.map((d) => d.id), title: t('dash.challenge', 'Daily challenge') })
            }
          />

          {/* Study plan */}
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push('/study-plan')}
            style={({ pressed }) => ({ backgroundColor: c.tealSoft, borderRadius: 18, paddingVertical: 12, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 12, opacity: pressed ? 0.85 : 1 })}
          >
            <IconTile icon="calendarCheck" bg="#017F8E" ink="#FFFFFF" />
            <View style={{ flex: 1, gap: 2 }}>
              <Text variant="bodyStrong">{h.study_plan ? t('home.plan_today', 'Study plan for today') : t('home.plan_create', 'Create your study plan')}</Text>
              <Text variant="caption" color={c.tealInk}>
                {h.study_plan
                  ? t('home.plan_meta', '{sessions} sessions · {time} · made for you', { sessions: h.study_plan.sessions, time: fmtMinutes(h.study_plan.minutes) })
                  : t('home.plan_create_sub', 'A day-by-day plan to your exam, built from your weak areas')}
              </Text>
            </View>
            <Icon name="chevronRight" size={18} color={c.text} strokeWidth={2} />
          </Pressable>

          <SectionTitle title={t('home.study_title', 'Study')} />
          <View style={{ gap: 10 }}>
            <BigLink icon="note" title={t('home.past_questions', 'Past questions')} sub={t('home.past_questions_sub', 'Real exam papers, 2018–2025')} bg={c.tealSoft} ink={c.teal} onPress={() => router.push('/papers')} />
            <BigLink icon="book" title={t('home.exams_topics', 'Exams & topics')} sub={t('home.exams_topics_sub', 'Practise by subject and topic')} bg={c.skyBg} ink={c.sky} onPress={() => router.push('/(tabs)/study')} />
            <BigLink icon="question" title={t('home.practice', 'Practice')} sub={t('home.practice_quiz_sub', 'Build a quiz from any subjects')} bg={c.plumBg} ink={c.plum} onPress={() => router.push('/quiz/builder')} />
            <BigLink icon="cards" title={t('home.notes_title', 'Notes')} sub={t('home.notes_sub', 'Organised notes by subject')} bg={c.sandBg} ink={c.sand} onPress={() => router.push('/(tabs)/notes')} />
            {features.match ? (
              <BigLink icon="pin" title={t('home.match_title', 'Residency match')} sub={t('home.match_sub_long', 'See your chances per specialty and university')} bg={c.skyBg} ink={c.sky} onPress={() => router.push('/match')} />
            ) : null}
          </View>

          {features.quick_actions ? (
            <>
              <SectionTitle title={t('home.quick_actions', 'Quick actions')} action={t('common.see_all', 'See all')} onAction={() => router.push('/actions')} />
              <ActionGrid actions={tiles} />
            </>
          ) : null}

          {exam && examDate ? (
            <Card onPress={() => router.push('/mock')} style={{ paddingVertical: 9, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 12, borderRadius: 18 }}>
              <View style={{ width: 42, height: 42, borderRadius: 12, backgroundColor: c.plumBg, alignItems: 'center', justifyContent: 'center' }}>
                <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 9 }} color={c.plum}>
                  {examDate.toLocaleDateString(undefined, { weekday: 'short' }).toUpperCase()}
                </Text>
                <Text variant="mono" style={{ fontSize: 15, lineHeight: 16 }} color={c.plum}>
                  {examDate.getDate()}
                </Text>
              </View>
              <View style={{ flex: 1, gap: 2 }}>
                <Text variant="overline" muted>
                  {exam.registered ? t('home.registered', 'Registered') : t('home.upcoming', 'Upcoming')}
                </Text>
                <Text variant="bodyStrong" style={{ fontSize: 14 }} numberOfLines={1}>
                  {exam.title} · {examDate.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })}
                </Text>
              </View>
              <Icon name="chevronRight" size={18} color={c.text} strokeWidth={2} />
            </Card>
          ) : null}
        </>
      )}
    </Screen>
  );
}

/** Residents / specialists: a department grid; each department has its own notes, questions and videos. */
function ResidentHome() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const features = useFeatures();
  const router = useRouter();
  const home = useHome();
  const departments = useDepartments();
  const h = home.data;

  return (
    <Screen onRefresh={async () => void (await Promise.all([home.refetch(), departments.refetch()]))} bottomInset={TAB_BAR_SPACE} contentStyle={{ gap: 14 }}>
      <HomeTopBar unread={!!h?.unread_notifications} avatarUrl={h?.avatar_url} initials={h?.initials} />
      <AnnouncementCarousel />
      <AccessCard />
      <ReminderPrompt />
      {features.match ? (
        <BigLink icon="pin" title={t('home.match_title', 'Residency match')} sub={t('home.match_sub_long', 'See your chances per specialty and university')} bg={c.skyBg} ink={c.sky} onPress={() => router.push('/match')} />
      ) : null}
      <View style={{ gap: 2 }}>
        <Text variant="h1" style={{ fontSize: 24 }}>
          {t('resident.title', 'Departments')}
        </Text>
        <Text variant="small" muted>
          {t('resident.subtitle', 'Pick a department for its notes, questions and resources.')}
        </Text>
      </View>
      {departments.isError && !departments.data ? (
        <ErrorState error={departments.error} onRetry={() => departments.refetch()} />
      ) : (
        <DepartmentGrid items={departments.data?.data} loading={departments.isLoading} onOpen={(d) => router.push(`/department/${d.id}`)} />
      )}
    </Screen>
  );
}

/** High school: pick a grade, then Notes or Questions, then a subject. */
function HighSchoolHome() {
  const { t } = useTranslation();
  const { c } = useTheme();
  const router = useRouter();
  const home = useHome();
  const grade = useSettings((s) => s.grade);
  const setGrade = useSettings((s) => s.setGrade);
  const [mode, setMode] = useState<'notes' | 'questions'>('questions');
  const subjects = useDepartments();
  const h = home.data;

  return (
    <Screen onRefresh={async () => void (await Promise.all([home.refetch(), subjects.refetch()]))} bottomInset={TAB_BAR_SPACE} contentStyle={{ gap: 14 }}>
      <HomeTopBar unread={!!h?.unread_notifications} avatarUrl={h?.avatar_url} initials={h?.initials} />
      <AnnouncementCarousel />
      <AccessCard />
      <ReminderPrompt />
      <View style={{ gap: 2 }}>
        <Text variant="h1" style={{ fontSize: 24 }}>
          {grade ? t('highschool.title', 'Grade {grade}', { grade }) : t('highschool.pick_grade', 'Which grade are you in?')}
        </Text>
        <Text variant="small" muted>
          {t('highschool.subtitle', 'Notes and exam questions for every subject.')}
        </Text>
      </View>

      <View style={{ flexDirection: 'row', gap: 8 }} accessibilityRole="radiogroup" accessibilityLabel={t('highschool.grade', 'Grade')}>
        {[9, 10, 11, 12].map((g) => {
          const on = g === grade;
          return (
            <Pressable
              key={g}
              accessibilityRole="radio"
              accessibilityState={{ checked: on }}
              accessibilityLabel={t('highschool.title', 'Grade {grade}', { grade: g })}
              onPress={() => setGrade(g)}
              style={{ flex: 1, height: 56, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? c.navy : c.card, borderWidth: 1, borderColor: on ? c.navy : c.line }}
            >
              <Text style={{ fontFamily: fonts.displayBold, fontSize: 20 }} color={on ? c.onNavy : c.text}>
                {g}
              </Text>
            </Pressable>
          );
        })}
      </View>

      {grade ? (
        <>
          <View style={{ flexDirection: 'row', backgroundColor: c.chip, borderRadius: 14, padding: 4 }} accessibilityRole="tablist">
            {(['questions', 'notes'] as const).map((m) => (
              <Pressable
                key={m}
                onPress={() => setMode(m)}
                accessibilityRole="tab"
                accessibilityState={{ selected: mode === m }}
                style={{ flex: 1, height: 42, borderRadius: 11, flexDirection: 'row', gap: 6, alignItems: 'center', justifyContent: 'center', backgroundColor: mode === m ? c.card : 'transparent' }}
              >
                <Icon name={m === 'notes' ? 'note' : 'question'} size={16} color={mode === m ? c.text : c.textSoft} />
                <Text style={{ fontFamily: mode === m ? fonts.bodySemibold : fonts.bodyMedium, fontSize: 14 }} color={mode === m ? c.text : c.textSoft}>
                  {m === 'notes' ? t('highschool.notes', 'Notes') : t('highschool.questions', 'Questions')}
                </Text>
              </Pressable>
            ))}
          </View>
          {subjects.isError && !subjects.data ? (
            <ErrorState error={subjects.error} onRetry={() => subjects.refetch()} />
          ) : (
            <DepartmentGrid
              items={subjects.data?.data}
              loading={subjects.isLoading}
              onOpen={(d) => (mode === 'notes' ? router.push(`/notes-list?department=${d.id}&title=${encodeURIComponent(d.name)}`) : router.push(`/department/${d.id}`))}
            />
          )}
        </>
      ) : null}
    </Screen>
  );
}

export default function Home() {
  const audience = useSettings((s) => s.audience);
  if (audience === 'resident') return <ResidentHome />;
  if (audience === 'highschool') return <HighSchoolHome />;
  return <MedicalHome />;
}
