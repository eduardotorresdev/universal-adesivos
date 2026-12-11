/** Menu dropdown (conta) — portado de `Dropdown` (ui.jsx). */
import React from 'react';
import { Pressable, View, ViewStyle } from 'react-native';
import { colors } from '@/theme';
import { Popover } from '@/components/overlays/Popover';
import { Text } from './Text';
import { Icon } from './Icon';
import { IconName } from './icons';

export type MenuItem = {
  icon?: IconName;
  label: string;
  destructive?: boolean;
  sep?: boolean; // separador acima deste item
  onPress?: () => void;
  testID?: string;
};

/** Sombra densa do popover (`0 2px 6px ·08` + `0 12px 32px ·22` no design). */
export const dropdownShadow: ViewStyle = {
  shadowColor: '#000',
  shadowOffset: { width: 0, height: 12 },
  shadowOpacity: 0.22,
  shadowRadius: 32,
  elevation: 12,
};

/** Card de menu (sem overlay) — para compor onde precisar. */
export function MenuCard({ items, width = 208 }: { items: MenuItem[]; width?: number }) {
  return (
    <View
      style={[
        { backgroundColor: colors.surface, borderRadius: 14, width, paddingVertical: 4 },
        dropdownShadow,
      ]}
    >
      {items.map((it) => (
        <View key={it.label}>
          {it.sep ? <View style={{ height: 1, backgroundColor: colors.separator, marginVertical: 4 }} /> : null}
          <Pressable
            testID={it.testID}
            onPress={it.onPress}
            style={{
              height: 48,
              flexDirection: 'row',
              alignItems: 'center',
              gap: 12,
              paddingHorizontal: 16,
            }}
          >
            {it.icon ? (
              <Icon name={it.icon} size={18} color={it.destructive ? colors.danger : colors.fg} />
            ) : null}
            <Text size="base" weight={it.destructive ? 'semibold' : 'regular'} color={it.destructive ? colors.danger : colors.fg}>
              {it.label}
            </Text>
          </Pressable>
        </View>
      ))}
    </View>
  );
}

/** Menu de conta como popover ancorado no avatar (topo-direito). */
export function AccountMenu({
  visible,
  onClose,
  items,
  anchorRef,
}: {
  visible: boolean;
  onClose?: () => void;
  items: MenuItem[];
  anchorRef?: React.RefObject<View | null>;
}) {
  return (
    <Popover visible={visible} onClose={onClose} anchorRef={anchorRef} align="end" side="bottom">
      <MenuCard
        items={items.map((it) => ({
          ...it,
          onPress: it.onPress
            ? () => {
                it.onPress?.();
                onClose?.();
              }
            : undefined,
        }))}
      />
    </Popover>
  );
}

export default AccountMenu;
