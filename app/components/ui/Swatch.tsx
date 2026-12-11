/** Bolinha de cor (amostra de variante, ADR 0022). Sem cor → nada (o texto da opção já diz versão/cor). */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';

export function Swatch({ cor, size = 16, testID, decorative = false }: { cor?: { nome: string; hex: string | null } | null; size?: number; testID?: string; decorative?: boolean }) {
  if (!cor?.hex) return null;
  return (
    <View
      testID={testID}
      // Decorativa: o texto ao lado já diz a cor; o label seria ignorado sem `accessible`.
      {...(decorative
        ? { importantForAccessibility: 'no' as const, accessibilityElementsHidden: true }
        : { accessible: true, accessibilityLabel: `Cor ${cor.nome}` })}
      style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: cor.hex, borderWidth: 1, borderColor: colors.borderStrong }}
    />
  );
}

/** Fileira de bolinhas (resumo de cores escolhidas no carrinho/pedido). */
export function SwatchRow({ hexes }: { hexes?: string[] }) {
  if (!hexes?.length) return null;
  return (
    <View style={{ flexDirection: 'row', gap: 4 }} testID="swatch-row">
      {hexes.map((h) => (
        <Swatch key={h} cor={{ nome: h, hex: h }} size={12} decorative />
      ))}
    </View>
  );
}
