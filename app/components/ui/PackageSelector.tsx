/** Seletor de embalagem (1 fixa / 2 chips / 3+ dropdown) — lógica de ui.jsx. */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { SegChips, Select } from './Select';
import { Pkg } from '@/mocks/products';
import { pkgShort } from '@/mocks';

export function PackageSelector({
  pkgs,
  selected,
  onSelect,
  onOpenDrawer,
  dark,
  fullWidth = true,
}: {
  pkgs: Pkg[];
  selected: number;
  onSelect: (i: number) => void;
  onOpenDrawer?: () => void;
  dark?: boolean;
  fullWidth?: boolean;
}) {
  if (pkgs.length === 1) {
    return (
      <Text size="xs" weight="medium" color={dark ? '#B7B7B7' : colors.fgMuted}>
        {pkgShort(pkgs[0].label)}
      </Text>
    );
  }
  if (pkgs.length === 2) {
    return <SegChips options={pkgs.map((p) => pkgShort(p.label))} active={selected} onSelect={onSelect} dark={dark} />;
  }
  return <Select label={pkgShort(pkgs[selected].label)} onPress={onOpenDrawer} dark={dark} fullWidth={fullWidth} />;
}

export default PackageSelector;
