/** Bottom sheet de seleção única (estado/cidade) — lista rolável de opções. */
import React from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { BottomSheet, Text, Icon } from '@/components/ui';

export type SheetOption = { id: number; label: string };

export function OptionSheet({
  visible,
  title,
  options,
  selectedId,
  emptyLabel = 'Nenhuma opção disponível.',
  onSelect,
  onClose,
}: {
  visible: boolean;
  title: string;
  options: SheetOption[];
  selectedId?: number;
  emptyLabel?: string;
  onSelect: (id: number) => void;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();

  return (
    <BottomSheet visible={visible} title={title} onClose={onClose}>
      <ScrollView
        style={{ maxHeight: 380 }}
        contentContainerStyle={{ paddingBottom: 8 + insets.bottom }}
      >
        {options.length === 0 ? (
          <View style={{ padding: 20 }}>
            <Text size="base" color={colors.fgMuted}>
              {emptyLabel}
            </Text>
          </View>
        ) : (
          options.map((opt, i) => {
            const active = opt.id === selectedId;
            return (
              <Pressable
                key={opt.id}
                onPress={() => {
                  onSelect(opt.id);
                  onClose();
                }}
                style={{
                  flexDirection: 'row',
                  alignItems: 'center',
                  justifyContent: 'space-between',
                  paddingVertical: 14,
                  paddingHorizontal: 20,
                  borderBottomWidth: i === options.length - 1 ? 0 : 1,
                  borderBottomColor: colors.separator,
                }}
              >
                <Text size="base" weight={active ? 'bold' : 'medium'} color={active ? colors.primary : colors.fg}>
                  {opt.label}
                </Text>
                {active ? <Icon name="check" size={18} color={colors.primary} /> : null}
              </Pressable>
            );
          })
        )}
      </ScrollView>
    </BottomSheet>
  );
}

export default OptionSheet;
