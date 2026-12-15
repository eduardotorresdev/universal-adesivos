/**
 * Barra Marca › Modelo › Ano (categorização v2, ADR 0022): abas em cascata abaixo da barra de tipo, uma linha por
 * nível (cada uma um tom mais clara), rótulo à esquerda, contagem por aba e sublinhado laranja na ativa. Embaixo, o
 * caminho "Tipo › Marca › Modelo › Ano". Os dados vêm de `GET /api/categorias/barras` (mesma regra do site).
 */
import React from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { colors, neutral } from '@/theme';
import { Text } from './Text';
import type { Barra } from '@/types/catalog';

const FUNDOS = [neutral[900], neutral[800], '#3A3A3F'];

export function ArvoreNav({
  barra,
  tipo,
  onEscolher,
}: {
  barra: Barra | null;
  /** Rótulo do tipo escolhido, início do caminho. */
  tipo?: string;
  onEscolher: (faceta: string, slug: string | null) => void;
}) {
  if (!barra?.linhas.length) return null;

  return (
    <View testID="arvore-nav">
      {barra.linhas.map((linha, i) => (
        <View key={linha.faceta} style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: FUNDOS[i] ?? FUNDOS[2] }}>
          <Text size={11} weight="bold" color={neutral[500]} style={{ width: 76, paddingLeft: 16, letterSpacing: 0.8 }}>
            {linha.rotulo.toUpperCase()}
          </Text>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingRight: 16 }}>
            {linha.opcoes.map((o) => (
              <Pressable
                key={o.slug ?? '*'}
                testID={`barra-${linha.faceta}-${o.slug ?? 'todos'}`}
                accessibilityRole="button"
                accessibilityState={{ selected: o.ativo }}
                accessibilityLabel={`${linha.rotulo} ${o.label}, ${o.total} ${o.total === 1 ? 'produto' : 'produtos'}`}
                onPress={() => onEscolher(linha.faceta, o.slug)}
                style={{
                  minHeight: 44,
                  justifyContent: 'center',
                  paddingHorizontal: 10,
                  borderBottomWidth: 3,
                  borderBottomColor: o.ativo ? colors.primary : 'transparent',
                }}
              >
                <Text size="md" weight={o.ativo ? 'bold' : 'regular'} color={o.ativo ? colors.fgOnInverse : neutral[300]}>
                  {o.label}{' '}
                  <Text size="sm" color={neutral[500]}>
                    {o.total}
                  </Text>
                </Text>
              </Pressable>
            ))}
          </ScrollView>
        </View>
      ))}
      {tipo ? (
        <Text testID="arvore-caminho" size="sm" color={colors.fgMuted} style={{ paddingHorizontal: 16, paddingTop: 12 }}>
          {[tipo, ...barra.caminho.map((c) => c.label)].map((rotulo, i, todos) => (
            <Text key={i} size="sm" weight={i === todos.length - 1 ? 'bold' : 'regular'} color={i === todos.length - 1 ? colors.fg : colors.fgMuted}>
              {i ? ' › ' : ''}
              {rotulo}
            </Text>
          ))}
        </Text>
      ) : null}
    </View>
  );
}
