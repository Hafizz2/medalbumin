import { useState } from 'react';
import { Modal, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTranslation } from 'react-i18next';
import type { StartQuiz } from '../../api/hooks';
import { fonts, useTheme } from '../../theme';
import { Icon } from '../Icon';
import { Text } from '../Text';

type Pending = { body: StartQuiz; title: string; count: number; minutes: number };

/**
 * "How do you want to take it?" before a quiz starts (same as the web app):
 * Practice shows right/wrong and the explanation after each answer;
 * Mock exam has a countdown like the real exam and reveals everything at the end.
 */
export function useModeChoice(launch: (body: StartQuiz) => void) {
  const [pending, setPending] = useState<Pending | null>(null);
  const ask = (body: StartQuiz, title: string, count: number, minutes?: number | null) =>
    setPending({ body, title, count: Math.max(1, count), minutes: minutes || Math.max(1, Math.ceil((Math.max(1, count) * 72) / 60)) });
  const sheet = <ModeSheet pending={pending} onClose={() => setPending(null)} onPick={(mode) => {
    if (!pending) return;
    const body = { ...pending.body, mode };
    setPending(null);
    launch(body);
  }} />;
  return { ask, sheet };
}

function ModeSheet({ pending, onPick, onClose }: { pending: Pending | null; onPick: (mode: 'practice' | 'timed') => void; onClose: () => void }) {
  const { c } = useTheme();
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();

  const Choice = ({ mode, icon, title, tag, body, tone }: { mode: 'practice' | 'timed'; icon: string; title: string; tag: string; body: string; tone: [string, string] }) => (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${title}. ${body}`}
      onPress={() => onPick(mode)}
      style={({ pressed }) => ({ flexDirection: 'row', gap: 14, alignItems: 'flex-start', padding: 16, borderRadius: 20, borderWidth: 1.5, borderColor: pressed ? c.text : c.line, backgroundColor: c.card })}
    >
      <View style={{ width: 46, height: 46, borderRadius: 15, backgroundColor: tone[0], alignItems: 'center', justifyContent: 'center' }}>
        <Icon name={icon} size={22} color={tone[1]} strokeWidth={2.2} />
      </View>
      <View style={{ flex: 1, gap: 3 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
          <Text style={{ fontFamily: fonts.display, fontSize: 18 }}>{title}</Text>
          <View style={{ backgroundColor: c.chip, borderRadius: 99, paddingHorizontal: 8, paddingVertical: 2 }}>
            <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 11 }} color={c.textSoft}>
              {tag}
            </Text>
          </View>
        </View>
        <Text variant="small" color={c.textSoft}>
          {body}
        </Text>
      </View>
    </Pressable>
  );

  return (
    <Modal visible={!!pending} transparent animationType="slide" onRequestClose={onClose}>
      <Pressable style={{ flex: 1, backgroundColor: c.overlay }} onPress={onClose} accessibilityLabel={t('common.close', 'Close')} />
      <View style={{ backgroundColor: c.page, borderTopLeftRadius: 28, borderTopRightRadius: 28, paddingTop: 10, paddingHorizontal: 18, paddingBottom: insets.bottom + 16, gap: 12 }}>
        <View style={{ width: 40, height: 4, borderRadius: 99, backgroundColor: c.field, alignSelf: 'center', marginBottom: 4 }} />
        <View style={{ gap: 2, paddingHorizontal: 4 }}>
          <Text variant="caption" muted numberOfLines={1}>
            {pending?.title}
          </Text>
          <Text variant="h2">{t('papers.mode_question', 'How do you want to take it?')}</Text>
        </View>
        <Choice
          mode="practice"
          icon="check"
          tone={[c.tealSoft, c.teal]}
          title={t('mode.practice', 'Practice')}
          tag={t('mode.practice_tag', 'Learn as you go')}
          body={t('mode.practice_body', 'See right or wrong after each answer, with the explanation. No timer.')}
        />
        <Choice
          mode="timed"
          icon="timer"
          tone={[c.navy, c.onNavy]}
          title={t('mode.mock', 'Mock exam')}
          tag={t('mode.mock_tag', 'Like the real exam')}
          body={t('mode.mock_body', '{count} questions in {minutes} minutes. Flag questions, change answers, and see your score and the answers when you submit.', { count: pending?.count ?? 0, minutes: pending?.minutes ?? 0 })}
        />
      </View>
    </Modal>
  );
}
