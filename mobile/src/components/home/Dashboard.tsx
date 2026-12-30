import { Pressable, View } from 'react-native';
import Svg, { Circle, Polyline } from 'react-native-svg';
import { useTranslation } from 'react-i18next';
import type { Home } from '../../api/types';
import { fmtNumber } from '../../lib/format';
import { fonts, useTheme } from '../../theme';
import { Icon, IconName } from '../Icon';
import { Text } from '../Text';
import { Ring } from '../ui';

/**
 * The medical-students dashboard: a "You're 55% ready" headline, the readiness card,
 * three stat tiles and two start cards. Everything comes from GET /home.
 */

export function ReadyHeadline({ h }: { h: Home }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const name = h.first_name ?? '';
  const hello = {
    morning: t('dash.hello_morning', 'Good morning'),
    afternoon: t('dash.hello_afternoon', 'Good afternoon'),
    evening: t('dash.hello_evening', 'Good evening'),
  }[h.greeting];
  const r = h.readiness;
  const weak = r.weak_areas[0];
  const started = r.status !== 'getting_started';

  return (
    <View style={{ gap: 6 }}>
      <Text variant="overline" muted>
        {name ? `${hello}, ${name}` : hello}
      </Text>
      {started ? (
        <Text style={{ fontFamily: fonts.display, fontSize: 28, lineHeight: 33, letterSpacing: -0.4 }}>
          {t('dash.ready_pre', 'You’re ')}
          <Text style={{ fontFamily: fonts.display, fontSize: 28, lineHeight: 33 }} color={c.teal}>
            {t('dash.ready_pct', '{n}% ready', { n: r.score })}
          </Text>
          {t('dash.ready_post', ' for {exam}.', { exam: r.exam_label || t('dash.your_exam', 'your exam') })}
        </Text>
      ) : (
        <Text style={{ fontFamily: fonts.display, fontSize: 28, lineHeight: 33, letterSpacing: -0.4 }}>
          {t('dash.start_pre', 'Let’s find out ')}
          <Text style={{ fontFamily: fonts.display, fontSize: 28, lineHeight: 33 }} color={c.teal}>
            {t('dash.start_hl', 'where you stand')}
          </Text>
          .
        </Text>
      )}
      <Text variant="small" muted>
        {started
          ? weak
            ? t('dash.sub_weak', '{n} questions answered. Your weakest area is {area}. A few focused sessions will lift your score.', { n: fmtNumber(h.stats.answered), area: weak })
            : t('dash.sub_keep', '{n} questions answered. Keep the streak going.', { n: fmtNumber(h.stats.answered) })
          : t('dash.sub_start', 'Answer 20 questions and your readiness score appears here.')}
      </Text>
    </View>
  );
}

export function ReadinessCard({ h }: { h: Home }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const r = h.readiness;
  const trend =
    r.trend === null
      ? { text: t('dash.tracking', 'Tracking your progress'), color: c.teal, icon: 'arrowUpRight' as IconName }
      : r.trend >= 0
        ? { text: t('dash.trend_up', '+{n}% accuracy this month', { n: r.trend }), color: c.teal, icon: 'arrowUpRight' as IconName }
        : { text: t('dash.trend_down', '{n}% accuracy this month', { n: r.trend }), color: c.warn, icon: 'arrowRight' as IconName };

  return (
    <View style={{ backgroundColor: c.card, borderRadius: 22, borderWidth: 1, borderColor: c.line, padding: 16, flexDirection: 'row', alignItems: 'center', gap: 18 }}>
      <Ring value={r.score} size={92} stroke={11} color={c.teal} track={c.tealSoft} />
      <View style={{ flex: 1, gap: 4 }}>
        <Text variant="caption" muted>
          {t('home.readiness', 'Exam readiness')}
        </Text>
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 2 }}>
          <Text style={{ fontFamily: fonts.display, fontSize: 36, lineHeight: 40 }}>{r.score}</Text>
          <Text style={{ fontFamily: fonts.display, fontSize: 18, lineHeight: 30 }} muted>
            %
          </Text>
        </View>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
          <Icon name={trend.icon} size={13} color={trend.color} strokeWidth={2.4} />
          <Text variant="caption" color={trend.color}>
            {trend.text}
          </Text>
        </View>
        {r.days_to_exam !== null ? (
          <Text variant="caption" muted>
            {t('dash.days_left', '{days} days to {exam}', { days: r.days_to_exam, exam: r.exam_label })}
          </Text>
        ) : null}
      </View>
    </View>
  );
}

/** A 7-point line, scaled to its own maximum. */
function Spark({ values, color, width = 72, height = 22 }: { values: number[]; color: string; width?: number; height?: number }) {
  const max = Math.max(1, ...values);
  const step = values.length > 1 ? width / (values.length - 1) : width;
  const pts = values.map((v, i) => `${(i * step).toFixed(1)},${(height - 2 - (v / max) * (height - 4)).toFixed(1)}`).join(' ');
  const last = values.length - 1;
  return (
    <Svg width={width} height={height}>
      <Polyline points={pts} fill="none" stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
      <Circle cx={last * step} cy={height - 2 - (values[last] / max) * (height - 4)} r={2.6} fill={color} />
    </Svg>
  );
}

function Tile({ label, value, unit, foot }: { label: string; value: string; unit?: string; foot: React.ReactNode }) {
  const { c } = useTheme();
  return (
    <View style={{ flex: 1, backgroundColor: c.card, borderRadius: 18, borderWidth: 1, borderColor: c.line, padding: 12, gap: 6, minHeight: 104 }} accessible accessibilityLabel={`${label} ${value}${unit ? ` ${unit}` : ''}`}>
      <Text variant="caption" muted numberOfLines={1}>
        {label}
      </Text>
      <Text style={{ fontFamily: fonts.display, fontSize: 24, lineHeight: 28 }} numberOfLines={1}>
        {value}
      </Text>
      {unit ? (
        <Text style={{ fontSize: 11, marginTop: -4 }} muted numberOfLines={1}>
          {unit}
        </Text>
      ) : null}
      <View style={{ marginTop: 'auto' }}>{foot}</View>
    </View>
  );
}

export function StatTiles({ h }: { h: Home }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const perDay = h.week.map((d) => d.answered ?? (d.studied ? 1 : 0));
  return (
    <View style={{ flexDirection: 'row', gap: 8 }}>
      <Tile
        label={t('dash.accuracy', 'Accuracy')}
        value={`${h.stats.accuracy}%`}
        unit={t('dash.overall', 'overall')}
        foot={
          <View style={{ height: 5, borderRadius: 3, backgroundColor: c.tealSoft, overflow: 'hidden' }}>
            <View style={{ width: `${Math.min(100, h.stats.accuracy)}%`, height: 5, backgroundColor: c.teal, borderRadius: 3 }} />
          </View>
        }
      />
      <Tile
        label={t('dash.streak', 'Days in a row')}
        value={String(h.stats.streak)}
        unit={t('dash.days', 'days')}
        foot={
          <View style={{ flexDirection: 'row', gap: 3 }}>
            {h.week.map((d) => (
              <View key={d.date} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: d.studied ? '#F59E0B' : c.divider }} />
            ))}
          </View>
        }
      />
      <Tile
        label={t('dash.done', 'Done')}
        value={fmtNumber(h.stats.answered)}
        unit={h.stats.bank ? t('dash.of_total', 'of {n}', { n: fmtNumber(h.stats.bank) }) : t('dash.questions', 'questions')}
        foot={<Spark values={perDay} color={c.plum} />}
      />
    </View>
  );
}

export function StartCards({ onResume, onChallenge, starting }: { onResume: () => void; onChallenge: () => void; starting?: boolean }) {
  const { t } = useTranslation();
  const { c } = useTheme();
  const card = { flex: 1, backgroundColor: c.card, borderRadius: 18, borderWidth: 1, borderColor: c.line, padding: 14, gap: 6 } as const;
  return (
    <View style={{ flexDirection: 'row', gap: 8 }}>
      <View style={card}>
        <Text variant="overline" color={c.sky}>
          {t('dash.resume', 'Resume')}
        </Text>
        <Text variant="h3">{t('dash.resume_title', 'Pick your next paper')}</Text>
        <Text variant="caption" muted>
          {t('dash.resume_sub', 'Real past exams, 2018–2025')}
        </Text>
        <Pressable onPress={onResume} accessibilityRole="button" style={({ pressed }) => ({ marginTop: 'auto', backgroundColor: c.navy, borderRadius: 12, height: 40, paddingHorizontal: 12, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', opacity: pressed ? 0.85 : 1 })}>
          <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color="#FFFFFF">
            {t('dash.browse', 'Browse papers')}
          </Text>
          <Icon name="arrowRight" size={15} color="#FFFFFF" />
        </Pressable>
      </View>
      <View style={card}>
        <Text variant="overline" color={c.sand}>
          {t('dash.challenge', 'Daily challenge')}
        </Text>
        <Text variant="h3">{t('dash.challenge_title', '20 mixed questions')}</Text>
        <Text variant="caption" muted>
          {t('dash.challenge_sub', 'New ones plus the ones you got wrong')}
        </Text>
        <Pressable onPress={onChallenge} disabled={starting} accessibilityRole="button" style={({ pressed }) => ({ marginTop: 'auto', backgroundColor: c.tealSoft, borderRadius: 12, height: 40, paddingHorizontal: 12, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', opacity: pressed || starting ? 0.7 : 1 })}>
          <Text style={{ fontFamily: fonts.bodySemibold, fontSize: 13 }} color={c.tealInk}>
            {starting ? t('dash.starting', 'Starting…') : t('dash.start', 'Start')}
          </Text>
          <Icon name="arrowRight" size={15} color={c.tealInk} />
        </Pressable>
      </View>
    </View>
  );
}
