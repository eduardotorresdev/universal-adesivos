/** Seletor de embalagem (1 fixa / 2 chips / 3+ dropdown) — lógica de ui.jsx. */
import React, { useState } from 'react';
import { PixelRatio, View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { SegChips, Select } from './Select';
import { Pkg } from '@/mocks/products';
import { pkgShort } from '@/mocks';

// Largura aproximada de um caractere do chip (xs semibold) e o que o chip gasta além do texto
// (padding 6+6, borda 1.5+1.5, folga). shortcut: estimativa por caractere, medir o texto se errar.
const CHAR_W = 7.2;
const CHIP_EXTRA = 18;
const CHIPS_GAP = 6;

/** Os 2 chips cabem em `largura` sem cortar o texto? */
export function chipsCabem(labels: string[], largura: number) {
  // Fonte de acessibilidade (Dynamic Type / "Tamanho da fonte") aumenta o texto real.
  const charW = CHAR_W * PixelRatio.getFontScale();
  const precisa = labels.reduce((s, l) => s + l.length * charW + CHIP_EXTRA, CHIPS_GAP * (labels.length - 1));
  return largura >= precisa;
}

export function PackageSelector({
  pkgs,
  selected,
  onSelect,
  onOpenDrawer,
  dark,
  fullWidth = true,
  adaptavel,
}: {
  pkgs: Pkg[];
  selected: number;
  onSelect: (i: number) => void;
  onOpenDrawer?: () => void;
  dark?: boolean;
  fullWidth?: boolean;
  /** Com 2 embalagens, troca os chips pelo dropdown (`onOpenDrawer`) quando não cabem (#107). */
  adaptavel?: boolean;
}) {
  const [largura, setLargura] = useState(0);
  if (pkgs.length === 1) {
    return (
      <Text size="xs" weight="medium" numberOfLines={2} color={dark ? '#B7B7B7' : colors.fgMuted}>
        {pkgShort(pkgs[0].label)}
      </Text>
    );
  }
  if (pkgs.length === 2) {
    const labels = pkgs.map((p) => pkgShort(p.label));
    const chips = <SegChips options={labels} active={selected} onSelect={onSelect} dark={dark} />;
    if (!adaptavel || !onOpenDrawer) return chips;
    const cabe = largura === 0 || chipsCabem(labels, largura);
    return (
      <View testID="package-selector" style={{ width: '100%' }} onLayout={(e) => setLargura(e.nativeEvent.layout.width)}>
        {cabe ? chips : <Select label={labels[selected]} onPress={onOpenDrawer} dark={dark} fullWidth />}
      </View>
    );
  }
  return <Select label={pkgShort(pkgs[selected].label)} onPress={onOpenDrawer} dark={dark} fullWidth={fullWidth} />;
}

export default PackageSelector;
