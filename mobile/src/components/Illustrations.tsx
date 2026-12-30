import Svg, { Circle, Ellipse, G, Path, Rect } from 'react-native-svg';

/**
 * Flat illustrations for the three categories on the hub screen.
 * Drawn on a 160×140 canvas; they scale with `width`.
 */
type Props = { width?: number };

const SKIN = '#8A5A3C';
const SKIN_2 = '#6E4630';
const HAIR = '#1E1A1A';
const NAVY = '#062A5E';

/** Residents / specialists: doctor in a white coat with a stethoscope. */
export function DoctorArt({ width = 150 }: Props) {
  return (
    <Svg width={width} height={(width * 140) / 160} viewBox="0 0 160 140" accessible={false}>
      <Circle cx={96} cy={70} r={62} fill="#12407F" />
      <Circle cx={96} cy={70} r={46} fill="#1B4A8A" />
      {/* plus sign */}
      <Path d="M138 22h6v-6h6v6h6v6h-6v6h-6v-6h-6z" fill="#14BCC4" opacity={0.9} />
      {/* body: coat */}
      <Path d="M52 140c2-30 16-46 44-48 28 2 42 18 44 48z" fill="#FFFFFF" />
      {/* shirt + tie */}
      <Path d="M84 93l12 22 12-22c-4-2-8-3-12-3s-8 1-12 3z" fill="#DDF3F5" />
      <Path d="M94 98h4l2 6-4 16-4-16z" fill={NAVY} />
      {/* lapels */}
      <Path d="M84 93l-10 8 12 26 10-12z" fill="#E6EBF2" />
      <Path d="M108 93l10 8-12 26-10-12z" fill="#E6EBF2" />
      {/* pocket + pen */}
      <Rect x={112} y={112} width={14} height={10} rx={2} fill="#E6EBF2" />
      <Rect x={115} y={106} width={3} height={9} rx={1.5} fill="#14BCC4" />
      {/* neck + head */}
      <Path d="M90 80h12v14c-3 3-9 3-12 0z" fill={SKIN_2} />
      <Ellipse cx={96} cy={62} rx={20} ry={23} fill={SKIN} />
      <Path d="M76 58c0-16 9-24 20-24s20 8 20 22c-4-7-12-10-20-10s-14 4-20 12z" fill={HAIR} />
      <Ellipse cx={75.5} cy={64} rx={3.5} ry={5} fill={SKIN_2} />
      <Ellipse cx={116.5} cy={64} rx={3.5} ry={5} fill={SKIN_2} />
      <Circle cx={88} cy={64} r={2} fill={HAIR} />
      <Circle cx={104} cy={64} r={2} fill={HAIR} />
      <Path d="M89 74c4 3 10 3 14 0" stroke={HAIR} strokeWidth={2} strokeLinecap="round" fill="none" />
      {/* stethoscope */}
      <Path d="M80 92c-6 10-6 22 4 28 8 4 16-1 16-10" stroke="#475569" strokeWidth={3} fill="none" strokeLinecap="round" />
      <Path d="M112 92c4 6 4 14 0 20" stroke="#475569" strokeWidth={3} fill="none" strokeLinecap="round" />
      <Circle cx={100} cy={108} r={6} fill="#94A6C4" stroke="#475569" strokeWidth={2.5} />
      <Circle cx={112} cy={113} r={3} fill="#475569" />
    </Svg>
  );
}

/** Medical students: a student in a short white coat with a stack of textbooks. */
export function MedStudentArt({ width = 150 }: Props) {
  return (
    <Svg width={width} height={(width * 140) / 160} viewBox="0 0 160 140" accessible={false}>
      <Circle cx={92} cy={70} r={62} fill="#DDF3F5" />
      <Circle cx={92} cy={70} r={46} fill="#C8ECEF" />
      {/* books on the left */}
      <G>
        <Rect x={14} y={112} width={52} height={12} rx={2} fill="#017F8E" />
        <Rect x={18} y={100} width={46} height={12} rx={2} fill="#2550A8" />
        <Rect x={12} y={88} width={50} height={12} rx={2} fill="#D4A72C" />
        <Rect x={20} y={124} width={44} height={10} rx={2} fill={NAVY} />
        <Path d="M20 91h30M24 103h28M20 115h34" stroke="#FFFFFF" strokeWidth={2} opacity={0.6} />
      </G>
      {/* body */}
      <Path d="M58 140c2-28 14-44 36-46 22 2 34 18 36 46z" fill="#FFFFFF" />
      <Path d="M84 95l10 16 10-16c-3-1-7-2-10-2s-7 1-10 2z" fill="#14BCC4" />
      <Path d="M84 95l-8 7 10 22 8-13zM104 95l8 7-10 22-8-13z" fill="#E6EBF2" />
      {/* name badge */}
      <Rect x={106} y={110} width={16} height={9} rx={2} fill="#14BCC4" />
      {/* backpack strap */}
      <Path d="M76 100c-4 12-4 28-2 40" stroke={NAVY} strokeWidth={5} fill="none" />
      {/* neck + head */}
      <Path d="M88 82h12v13c-3 3-9 3-12 0z" fill={SKIN_2} />
      <Ellipse cx={94} cy={64} rx={19} ry={22} fill={SKIN} />
      <Path d="M75 62c-2-18 8-28 19-28 12 0 21 9 19 26-2-6-6-12-12-14-6 4-16 8-26 16z" fill={HAIR} />
      {/* glasses */}
      <Circle cx={86} cy={66} r={6} fill="none" stroke={NAVY} strokeWidth={2} />
      <Circle cx={102} cy={66} r={6} fill="none" stroke={NAVY} strokeWidth={2} />
      <Path d="M92 66h4" stroke={NAVY} strokeWidth={2} />
      <Circle cx={86} cy={66} r={1.8} fill={HAIR} />
      <Circle cx={102} cy={66} r={1.8} fill={HAIR} />
      <Path d="M88 76c3 2 9 2 12 0" stroke={HAIR} strokeWidth={2} strokeLinecap="round" fill="none" />
      {/* open book in hand */}
      <Path d="M112 128l16-6 16 6v-18l-16-6-16 6z" fill="#FFF3D6" stroke="#7A5A12" strokeWidth={1.5} />
      <Path d="M128 104v18" stroke="#7A5A12" strokeWidth={1.5} />
    </Svg>
  );
}

/** High school students: two students in school uniforms carrying books. */
export function HighSchoolArt({ width = 150 }: Props) {
  const student = (x: number, sweater: string, hair: 'short' | 'braids', flip = false) => (
    <G transform={flip ? `translate(${x * 2 + 0} 0) scale(-1 1)` : undefined}>
      {/* body: sweater over white shirt with tie */}
      <Path d={`M${x - 26} 140c2-24 10-36 26-38 16 2 24 14 26 38z`} fill={sweater} />
      <Path d={`M${x - 8} 103l8 10 8-10c-2-1-5-2-8-2s-6 1-8 2z`} fill="#FFFFFF" />
      <Path d={`M${x - 2} 108h4l1 4-3 14-3-14z`} fill="#B4441A" />
      {/* neck + head */}
      <Path d={`M${x - 5} 92h10v11c-3 2-7 2-10 0z`} fill={SKIN_2} />
      <Ellipse cx={x} cy={78} rx={15} ry={17} fill={SKIN} />
      {hair === 'short' ? (
        <Path d={`M${x - 15} 74c0-12 7-18 15-18s15 6 15 16c-4-5-9-7-15-7s-11 3-15 9z`} fill={HAIR} />
      ) : (
        <G>
          <Path d={`M${x - 16} 80c-2-16 6-24 16-24s18 8 16 24c-3-8-8-13-16-13s-13 5-16 13z`} fill={HAIR} />
          <Path d={`M${x - 15} 80c-2 8-2 16 0 22M${x + 15} 80c2 8 2 16 0 22`} stroke={HAIR} strokeWidth={4} strokeLinecap="round" />
        </G>
      )}
      <Circle cx={x - 6} cy={80} r={1.8} fill={HAIR} />
      <Circle cx={x + 6} cy={80} r={1.8} fill={HAIR} />
      <Path d={`M${x - 4} 87c2 2 6 2 8 0`} stroke={HAIR} strokeWidth={1.8} strokeLinecap="round" fill="none" />
    </G>
  );
  return (
    <Svg width={width} height={(width * 140) / 160} viewBox="0 0 160 140" accessible={false}>
      <Circle cx={80} cy={70} r={62} fill="#FFF3D6" />
      <Circle cx={80} cy={70} r={46} fill="#FCE8B8" />
      {/* pencil + ruler */}
      <Path d="M18 30l22-8 2 5-22 8z" fill="#D4A72C" />
      <Path d="M18 30l-4 3 6 2z" fill={HAIR} />
      <Rect x={124} y={18} width={26} height={7} rx={1.5} fill="#14BCC4" transform="rotate(18 137 21)" />
      {student(56, '#2550A8', 'braids')}
      {student(106, '#7A1E2E', 'short')}
      {/* books held in front */}
      <Rect x={40} y={118} width={30} height={20} rx={2} fill="#017F8E" />
      <Path d="M44 124h22M44 129h16" stroke="#FFFFFF" strokeWidth={2} opacity={0.7} />
      <Rect x={92} y={116} width={28} height={22} rx={2} fill="#D4A72C" />
      <Path d="M96 122h20M96 127h14" stroke="#FFFFFF" strokeWidth={2} opacity={0.7} />
    </Svg>
  );
}
