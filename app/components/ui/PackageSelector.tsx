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
// O dropdown gasta além do texto: padding 10+10, borda 1.5+1.5, gap 8, chevron 14, folga.
const SELECT_EXTRA = 50;

/**
 * Versões cada vez mais curtas dos rótulos, para quando não cabem (TestFlight build 7: "Embala..." nos 2 chips):
 * 1. completos; 2. sem as palavras iniciais comuns a todos ("Embalagem com");
 * 3. com a quantidade da embalagem: "Pacote 10 un." / "1 un." / "1 par", e por fim "10 un." (UX #157: o número
 *    sempre aparece, mesmo sem prefixo comum); sem a quantidade (dado antigo), "unidade(s)" vira "un".
 * Só entra um nível que mantém as opções distintas. O rótulo completo fica no drawer e no leitor de tela.
 */
export function rotulosCurtos(labels: string[], porQuantidade?: string[][]): string[][] {
  const niveis = [labels];
  const palavras = labels.map((l) => l.split(' '));
  let comum = 0;
  while (palavras.every((p) => p.length > comum + 1 && p[comum].toLowerCase() === palavras[0][comum].toLowerCase())) comum++;
  if (labels.length > 1 && comum > 0) niveis.push(palavras.map((p) => pkgShort(p.slice(comum).join(' '))));
  if (porQuantidade) niveis.push(...porQuantidade);
  else niveis.push(niveis[niveis.length - 1].map((l) => l.replace(/\bunidades?\b/gi, 'un')));
  const distintos = (n: string[]) => new Set(n.map((l) => l.toLowerCase())).size === n.length;
  return niveis.filter((n, i) => i === 0 || (distintos(n) && n.join() !== niveis[i - 1].join()));
}

/** ["Pacote 10 un.", "1 un.", "1 par"] e o compacto ["10 un.", …]; `undefined` se alguma embalagem não diz a quantidade. */
export function rotulosPorQuantidade(pkgs: Pkg[]): string[][] | undefined {
  if (!pkgs.every((p) => p.quantidade && p.quantidade >= 1)) return undefined;
  const qtd = (p: Pkg) => `${p.quantidade} ${p.unidade === 'par' ? (p.quantidade! > 1 ? 'pares' : 'par') : 'un.'}`;
  const nome = (p: Pkg) => (/^cartela/i.test(p.label) ? 'Cartela' : 'Pacote');
  return [pkgs.map((p) => (p.quantidade! > 1 ? `${nome(p)} ${qtd(p)}` : qtd(p))), pkgs.map(qtd)];
}

/** O rótulo do dropdown cabe em `largura` sem cortar? */
export function selectCabe(label: string, largura: number) {
  return largura >= label.length * CHAR_W * PixelRatio.getFontScale() + SELECT_EXTRA;
}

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
  const completos = pkgs.map((p) => pkgShort(p.label));
  const niveis = rotulosCurtos(completos, rotulosPorQuantidade(pkgs));
  const maisCurtos = niveis[niveis.length - 1];
  if (pkgs.length === 1) {
    return (
      <Text size="xs" weight="medium" numberOfLines={2} color={dark ? '#B7B7B7' : colors.fgMuted}>
        {pkgShort(pkgs[0].label)}
      </Text>
    );
  }
  if (pkgs.length === 2) {
    // Antes de medir, os mais curtos (não pisca o rótulo cortado); depois, o mais completo que cabe.
    const labels = largura === 0 ? maisCurtos : niveis.find((n) => chipsCabem(n, largura));
    const chips = (
      <SegChips
        options={labels ?? maisCurtos}
        accessibilityLabels={completos}
        active={selected}
        onSelect={onSelect}
        dark={dark}
      />
    );
    return (
      <View testID="package-selector" style={{ width: '100%' }} onLayout={(e) => setLargura(e.nativeEvent.layout.width)}>
        {labels || !adaptavel || !onOpenDrawer ? (
          chips
        ) : (
          <Select
            label={maisCurtos[selected]}
            accessibilityLabel={completos[selected]}
            onPress={onOpenDrawer}
            dark={dark}
            fullWidth
          />
        )}
      </View>
    );
  }
  // 3+: o dropdown mostra o mais completo que cabe (até só a quantidade, "10 un"); o drawer tem os completos.
  const rotulo =
    largura === 0 ? maisCurtos[selected] : (niveis.find((n) => selectCabe(n[selected], largura)) ?? maisCurtos)[selected];
  return (
    <View testID="package-selector" style={{ width: fullWidth ? '100%' : undefined }} onLayout={(e) => setLargura(e.nativeEvent.layout.width)}>
      <Select
        label={rotulo}
        accessibilityLabel={completos[selected]}
        onPress={onOpenDrawer}
        dark={dark}
        fullWidth={fullWidth}
      />
    </View>
  );
}

export default PackageSelector;
