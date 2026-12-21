/** Menu de ordenação (popover ancorado na pill "Ordenar" da SortRow). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors } from '@/theme';
import { Text, Icon } from '@/components/ui';
import { dropdownShadow } from '@/components/ui/DropdownMenu';
import { Popover } from '@/components/overlays/Popover';
import { sortOptions } from '@/mocks';
import { usePrecoVisivel } from '@/lib/precoVisivel';

export function SortMenu({
  visible,
  selected,
  onSelect,
  onClose,
  anchorRef,
}: {
  visible: boolean;
  selected: string;
  onSelect: (opt: string) => void;
  onClose: () => void;
  anchorRef?: React.RefObject<View | null>;
}) {
  // Sem preço (cadastro com aprovação), ordenar por preço não faz sentido (e a API ignora).
  const precoVisivel = usePrecoVisivel();
  const opcoes = precoVisivel ? sortOptions : sortOptions.filter((o) => !/preço/i.test(o));
  return (
    <Popover visible={visible} onClose={onClose} anchorRef={anchorRef} align="end" side="bottom">
      <View
        style={[
          { width: 220, backgroundColor: colors.surface, borderRadius: 14, paddingVertical: 4 },
          dropdownShadow,
        ]}
      >
        {opcoes.map((opt) => {
          const on = opt === selected;
          return (
            <Pressable
              key={opt}
              onPress={() => {
                onSelect(opt);
                onClose();
              }}
              style={{ height: 46, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 16 }}
            >
              <Text size="base" weight={on ? 'semibold' : 'regular'} color={on ? colors.primary : colors.fg} style={{ flex: 1 }}>
                {opt}
              </Text>
              {on ? <Icon name="check" size={18} color={colors.primary} /> : null}
            </Pressable>
          );
        })}
      </View>
    </Popover>
  );
}

export default SortMenu;
