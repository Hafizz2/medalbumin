import { Image } from 'expo-image';
import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { FlatList, NativeScrollEvent, NativeSyntheticEvent, Pressable, useWindowDimensions, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useAnnouncements } from '../../api/hooks';
import type { Announcement } from '../../api/types';
import { routeForNotification } from '../../lib/notificationRoutes';
import { useTheme } from '../../theme';
import Svg, { Path } from 'react-native-svg';
import { Icon } from '../Icon';
import { Text } from '../Text';

const GAP = 10;
/** Cards are 2:1, the same shape as the images admins upload (1200×600). */
const RATIO = 2;
const AUTO_MS = 6000;

/** Background and heartbeat line for cards without an image. */
const TONES: Record<Announcement['tone'], { bg: string; line: string }> = {
  navy: { bg: '#0D3672', line: '#1F5196' },
  teal: { bg: '#C8ECEF', line: '#A6DDE1' },
  sand: { bg: '#F7E6BC', line: '#EDD69C' },
  sky: { bg: '#D9E8F7', line: '#BCD4EE' },
};

/**
 * Swipeable row of announcement cards from Admin → Home announcements.
 * Sits below each Home's main content, not at the top. Nothing renders when there are no cards.
 */
export function AnnouncementCarousel() {
  const { t } = useTranslation();
  const q = useAnnouncements();
  const { width } = useWindowDimensions();
  const cards = q.data?.data ?? [];
  // Compact rail: one card fills the row; several show at about three quarters width with the next one peeking.
  const cardW = Math.min(cards.length > 1 ? Math.round((width - 40) * 0.8) : width - 40, 420);
  const [index, setIndex] = useState(0);
  const list = useRef<FlatList<Announcement>>(null);
  const touched = useRef(false);

  // Gentle auto-advance until the student swipes themselves.
  useEffect(() => {
    if (cards.length < 2) return;
    const id = setInterval(() => {
      if (touched.current) return;
      setIndex((i) => {
        const next = (i + 1) % cards.length;
        list.current?.scrollToOffset({ offset: next * (cardW + GAP), animated: true });
        return next;
      });
    }, AUTO_MS);
    return () => clearInterval(id);
  }, [cards.length, cardW]);

  if (!cards.length) return null;

  const onEnd = (e: NativeSyntheticEvent<NativeScrollEvent>) => setIndex(Math.round(e.nativeEvent.contentOffset.x / (cardW + GAP)));

  return (
    <View style={{ gap: 8 }}>
      <Text variant="h3">{t('home.whats_new', 'What’s new')}</Text>
      <FlatList
        ref={list}
        horizontal
        data={cards}
        keyExtractor={(a) => String(a.id)}
        showsHorizontalScrollIndicator={false}
        snapToInterval={cardW + GAP}
        decelerationRate="fast"
        disableIntervalMomentum
        onScrollBeginDrag={() => (touched.current = true)}
        onMomentumScrollEnd={onEnd}
        ItemSeparatorComponent={() => <View style={{ width: GAP }} />}
        renderItem={({ item }) => <Card a={item} width={cardW} />}
      />
      {cards.length > 1 ? (
        <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 5 }} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
          {cards.map((a, i) => (
            <Dot key={a.id} on={i === index} />
          ))}
        </View>
      ) : null}
    </View>
  );
}

function Dot({ on }: { on: boolean }) {
  const { c } = useTheme();
  return <View style={{ width: on ? 16 : 6, height: 6, borderRadius: 3, backgroundColor: on ? c.teal : c.divider }} />;
}

function Card({ a, width }: { a: Announcement; width: number }) {
  const router = useRouter();
  const tone = TONES[a.tone] ?? TONES.navy;
  const href = routeForNotification(a.link);
  // The card shows the title only; the text and button label are read out by screen readers.
  const label = [a.title, a.body, href ? a.action_label : null].filter(Boolean).join('. ');
  const height = Math.round(width / RATIO);

  return (
    <Pressable
      onPress={href ? () => router.push(href as never) : undefined}
      disabled={!href}
      accessibilityRole={href ? 'button' : 'text'}
      accessibilityLabel={label}
      style={({ pressed }) => ({
        width,
        height,
        borderRadius: 18,
        overflow: 'hidden',
        backgroundColor: tone.bg,
        borderWidth: 1,
        borderColor: 'rgba(6,42,94,0.10)',
        transform: [{ scale: pressed ? 0.985 : 1 }],
      })}
    >
      {a.image_url ? (
        <Image source={{ uri: a.image_url }} style={{ position: 'absolute', width, height }} contentFit="cover" transition={150} accessibilityIgnoresInvertColors />
      ) : (
        // No image: the tone colour with the heartbeat line from the website.
        <Svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} style={{ position: 'absolute' }} pointerEvents="none">
          <Path
            d={`M0 ${height * 0.42} H${width * 0.62} l10 -16 l12 34 l14 -52 l14 46 l10 -12 H${width}`}
            stroke={tone.line}
            strokeWidth={2.5}
            fill="none"
            strokeLinejoin="round"
          />
        </Svg>
      )}
      {/* One-line title on a see-through band over the image. */}
      <View
        style={{
          position: 'absolute',
          left: 10,
          right: 10,
          bottom: 10,
          minHeight: 36,
          flexDirection: 'row',
          alignItems: 'center',
          gap: 10,
          paddingLeft: 14,
          paddingRight: href ? 6 : 14,
          borderRadius: 14,
          backgroundColor: 'rgba(4,20,44,0.58)',
          borderWidth: 1,
          borderColor: 'rgba(255,255,255,0.14)',
        }}
      >
        <Text variant="bodyStrong" color="#FFFFFF" numberOfLines={1} style={{ flex: 1, fontSize: 14 }}>
          {a.title}
        </Text>
        {href ? (
          <View style={{ width: 26, height: 26, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.18)' }}>
            <Icon name="arrowRight" size={15} color="#FFFFFF" />
          </View>
        ) : null}
      </View>
    </Pressable>
  );
}
