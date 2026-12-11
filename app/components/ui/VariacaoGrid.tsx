/** Grade de variações (#180): quantidade por combinação (modelo × cor), estilo
 *  folha de pedido. Com 2+ grupos, agrupa pelo primeiro (um bloco por modelo). */
import React from 'react';
import { View } from 'react-native';
import { colors, radius } from '@/theme';
import { Text } from './Text';
import { Stepper } from './Stepper';
import { chaveDe, combinacoes, corDaLinha, type Variante, type VariacaoGrupo } from '@/lib/variacoes';
import { Swatch } from './Swatch';

export function VariacaoGrid({
  grupos,
  variantes,
  quantidades,
  onChange,
}: {
  grupos: VariacaoGrupo[];
  /** Variantes versão + cor (ADR 0022): mostra a bolinha da cor em cada opção. */
  variantes?: Variante[];
  quantidades: Record<string, number>;
  onChange: (opcoes: string[], quantidade: number) => void;
}) {
  if (grupos.length === 0) return null;

  const agrupado = grupos.length > 1;
  const blocos = agrupado
    ? grupos[0].valores.map((valor) => ({
        titulo: valor,
        linhas: combinacoes(grupos.slice(1)).map((resto) => [valor, ...resto]),
      }))
    : [{ titulo: null as string | null, linhas: combinacoes(grupos) }];
  const nomes = grupos.map((g) => g.nome.toLowerCase());
  const lista = nomes.length > 1 ? `${nomes.slice(0, -1).join(', ')} e ${nomes[nomes.length - 1]}` : nomes[0];

  return (
    <View style={{ gap: 10 }} testID="variacao-grid">
      <View style={{ gap: 2 }}>
        <Text size="md" weight="bold">
          Quantidade por {lista}
        </Text>
        <Text size="sm" color={colors.fgMuted}>
          Informe quantos você quer de cada opção.
        </Text>
      </View>
      {blocos.map((bloco) => {
        const somaBloco = bloco.linhas.reduce((s, o) => s + (quantidades[chaveDe(o)] ?? 0), 0);
        return (
          <View
            key={bloco.titulo ?? 'unico'}
            style={{ borderWidth: 1, borderColor: colors.border, borderRadius: radius.card, overflow: 'hidden' }}
          >
            {bloco.titulo ? (
              <View
                style={{
                  flexDirection: 'row',
                  alignItems: 'center',
                  justifyContent: 'space-between',
                  paddingVertical: 8,
                  paddingHorizontal: 12,
                  backgroundColor: colors.bg,
                  borderBottomWidth: 1,
                  borderBottomColor: colors.separator,
                }}
              >
                <Text size="base" weight="bold">
                  {grupos[0].nome} {bloco.titulo}
                </Text>
                {somaBloco > 0 ? (
                  <Text size="sm" weight="semibold" color={colors.primaryStrong}>
                    {somaBloco} {somaBloco === 1 ? 'unidade' : 'unidades'}
                  </Text>
                ) : null}
              </View>
            ) : null}
            {bloco.linhas.map((opcoes, i) => {
              const qtd = quantidades[chaveDe(opcoes)] ?? 0;
              return (
                <View
                  key={chaveDe(opcoes)}
                  testID={`variacao-${opcoes.join('-')}`}
                  style={{
                    flexDirection: 'row',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 12,
                    minHeight: 48,
                    paddingVertical: 8,
                    paddingHorizontal: 12,
                    borderTopWidth: i === 0 ? 0 : 1,
                    borderTopColor: colors.separator,
                  }}
                >
                  <View style={{ flex: 1, flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                    <Swatch cor={corDaLinha({ opcoes, quantidade: qtd }, variantes)} testID={`cor-${opcoes.join('-')}`} />
                    <Text size="base" weight={qtd > 0 ? 'bold' : 'regular'} style={{ flex: 1 }} numberOfLines={2}>
                      {(agrupado ? opcoes.slice(1) : opcoes).join(' / ')}
                    </Text>
                  </View>
                  <Stepper value={qtd} onChange={(v) => onChange(opcoes, v)} editable label={opcoes.join(' / ')} />
                </View>
              );
            })}
          </View>
        );
      })}
    </View>
  );
}

export default VariacaoGrid;
