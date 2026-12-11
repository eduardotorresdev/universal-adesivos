/** Barra de progresso — portado de `.ua-prog` (ua.css). */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';

export function Progress({
  value,
  height = 10,
  done,
}: {
  value: number; // 0..100
  height?: number;
  done?: boolean;
}) {
  return (
    <View
      style={{
        height,
        borderRadius: 999,
        backgroundColor: '#EDEDED',
        overflow: 'hidden',
      }}
    >
      <View
        style={{
          width: `${Math.max(0, Math.min(100, value))}%`,
          height: '100%',
          borderRadius: 999,
          backgroundColor: done ? colors.success : colors.primary,
        }}
      />
    </View>
  );
}

export default Progress;
