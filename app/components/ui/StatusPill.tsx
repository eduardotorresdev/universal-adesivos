/** Pílula de status — portado de `StatusPill` (ui.jsx). */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';

export type StatusTone = 'progress' | 'done' | 'neutral' | 'danger';

const TONES: Record<StatusTone, { bg: string; fg: string; dot: string }> = {
  progress: { bg: colors.warningSubtle, fg: colors.warningStrong, dot: colors.warning },
  done: { bg: colors.successSubtle, fg: colors.successStrong, dot: colors.success },
  neutral: { bg: colors.surfaceMuted, fg: colors.fgMuted, dot: colors.fgSubtle },
  danger: { bg: colors.dangerSubtle, fg: colors.dangerStrong, dot: colors.danger },
};

export function StatusPill({
  label,
  tone = 'neutral',
  dot = true,
}: {
  label: string;
  tone?: StatusTone;
  dot?: boolean;
}) {
  const t = TONES[tone];
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
        height: 22,
        paddingHorizontal: 9,
        borderRadius: 999,
        backgroundColor: t.bg,
        alignSelf: 'flex-start',
      }}
    >
      {dot ? (
        <View style={{ width: 6, height: 6, borderRadius: 3, backgroundColor: t.dot }} />
      ) : null}
      <Text size="xs" weight="semibold" color={t.fg}>
        {label}
      </Text>
    </View>
  );
}

export default StatusPill;
