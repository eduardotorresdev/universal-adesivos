/** Lista de embalagens em rádio — portado de `PkgRadioList` (screens-b.jsx).
 *  Reutilizado na tela de Produto e no drawer de pacote do carrinho. */
import React from 'react';
import { Pressable, View } from 'react-native';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { colors } from '@/theme';
import { Text } from './Text';
import { Pkg, brl } from '@/mocks/products';
import { pkgLabel } from '@/lib/pkgLabel';
import { precoUnitario, textosDaUnidade } from '@/lib/precoUnitario';
import { EconomiaSelo } from './Price';

export function PkgRadioList({
  pkgs,
  selected,
  onSelect,
}: {
  pkgs: Pkg[];
  selected: number;
  onSelect: (i: number) => void;
}) {
  const precoVisivel = usePrecoVisivel();
  return (
    <View style={{ gap: 10 }}>
      {pkgs.map((pk, i) => {
        const on = i === selected;
        const unidade = precoUnitario(pkgs, i);
        return (
          <Pressable
            key={pk.label + i}
            testID={`pkg-${i}`}
            onPress={() => onSelect(i)}
            style={{
              flexDirection: 'row',
              alignItems: 'center',
              gap: 12,
              paddingVertical: 10,
              paddingHorizontal: 14,
              borderRadius: 12,
              borderWidth: 1.5,
              borderColor: on ? colors.primary : colors.border,
              backgroundColor: on ? colors.primarySubtle : colors.surface,
            }}
          >
            <View
              style={{
                width: 20,
                height: 20,
                borderRadius: 10,
                borderWidth: 2,
                borderColor: on ? colors.primary : colors.borderStrong,
                alignItems: 'center',
                justifyContent: 'center',
              }}
            >
              {on ? (
                <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: colors.primary }} />
              ) : null}
            </View>
            <View style={{ flex: 1 }}>
              <Text size="base" weight="semibold">
                {pkgLabel(pk.label)}
              </Text>
              {/* #156: o unitário e a economia (o antigo "Melhor preço" marcava o menor total, não o melhor unitário). */}
              {precoVisivel && unidade ? (
                <Text size="xs" weight="semibold" color={colors.fgMuted} style={{ marginTop: 1 }}>
                  R$ {brl(unidade.unitario)} {textosDaUnidade(unidade.unidade).cada}
                </Text>
              ) : null}
              {precoVisivel && unidade?.economia ? (
                <View style={{ marginTop: 3 }}>
                  <EconomiaSelo pct={unidade.economia.pct} unidade={unidade.unidade} />
                </View>
              ) : null}
            </View>
            {precoVisivel ? (
            <View style={{ alignItems: 'flex-end' }}>
              {pk.prev ? (
                <Text size="xs" color={colors.fgSubtle} style={{ textDecorationLine: 'line-through' }}>
                  R$ {brl(pk.prev)}
                </Text>
              ) : null}
              <Text size="lg" weight="extrabold" color={on ? colors.primary : colors.fg}>
                R$ {brl(pk.price)}
              </Text>
            </View>
            ) : null}
          </Pressable>
        );
      })}
    </View>
  );
}

export default PkgRadioList;
