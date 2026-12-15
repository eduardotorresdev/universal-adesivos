/** Linha de contagem + ordenar/filtrar — portado de `SortRow` (ui.jsx). */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { ActionPill } from './Filters';

export function SortRow({
  count,
  sortLabel = 'Nome · A–Z',
  sortActive,
  filterCount = 0,
  onSort,
  onFilter,
  sortRef,
}: {
  count: number;
  sortLabel?: string;
  sortActive?: boolean;
  filterCount?: number;
  onSort?: () => void;
  onFilter?: () => void;
  /** Ref à pill "Ordenar" — âncora do SortMenu (popover). */
  sortRef?: React.Ref<View>;
}) {
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        paddingHorizontal: 16,
        paddingVertical: 10,
        backgroundColor: colors.bg,
      }}
    >
      <Text size="md" color={colors.fgMuted} style={{ flex: 1 }}>
        <Text size="md" weight="bold">
          {count}
        </Text>{' '}
        {count === 1 ? 'produto' : 'produtos'}
      </Text>
      <ActionPill ref={sortRef} label={sortLabel} icon="updown" on={sortActive} onPress={onSort} />
      {/* Sem onFilter (tipo sem cilindrada, cor, acabamento nem tema), o botão some: sobra só a ordenação. */}
      {onFilter ? <ActionPill small label="Filtros" icon="sliders" count={filterCount} on={filterCount > 0} onPress={onFilter} /> : null}
    </View>
  );
}

export default SortRow;
