/**
 * Painel de busca — conteúdo da tela de busca renderizado *ao redor* do campo
 * do header (que vira o input real). Não é um Modal: é um overlay no lugar, com
 * `paddingTop` = altura do header, para o campo do header continuar visível e
 * funcional por cima. Estados: repouso (recentes) → loading → resultados.
 *
 * Componente "burro": recebe recentes/resultados/contagem + handlers por props
 * (a logic em `@/modules/search` é a dona dos dados).
 */
import React from 'react';
import { FlatList, Pressable, ScrollView, View } from 'react-native';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import Animated, { useSharedValue, useAnimatedStyle, withTiming, runOnJS, Easing } from 'react-native-reanimated';
import { useEffect, useState } from 'react';
import { colors } from '@/theme';
import { Text, Icon, Skeleton, ProductImage } from '@/components/ui';
import { LIST_WINDOW } from '@/lib/listWindow';
import { brl, Product } from '@/mocks';
import { pkgLabel } from '@/lib/pkgLabel';
import type { SearchMode } from '@/modules/search';

export type { SearchMode };

export function SearchPanel({
  visible,
  topInset,
  mode,
  query,
  recents,
  results,
  count,
  onRunSearch,
  onOpenProduct,
  onRemoveRecent,
  onClearRecents,
  onLoadMore,
}: {
  visible: boolean;
  /** Altura de repouso do header — o painel começa logo abaixo dele. */
  topInset: number;
  mode: SearchMode;
  query: string;
  recents: string[];
  /** Resultados na forma da view, já mapeados pela logic. */
  results: Product[];
  /** Total real de produtos (`meta.total`). */
  count: number;
  /** Dispara a busca (toque numa sugestão / submit do teclado). */
  onRunSearch: (q: string) => void;
  onOpenProduct: (id: number) => void;
  onRemoveRecent: (term: string) => void;
  onClearRecents: () => void;
  /** Carrega a próxima página ao rolar até o fim. */
  onLoadMore: () => void;
}) {
  // Fade in/out: mantém a árvore montada durante a saída e desmonta só ao fim
  // (mesmo padrão de exit-animation do Popover/Lightbox — layout animations não
  // disparam de forma confiável no unmount condicional).
  const [mounted, setMounted] = useState(visible);
  const opacity = useSharedValue(0);
  // Abrir só monta a árvore; fechar dispara o fade de saída e desmonta no fim.
  useEffect(() => {
    if (visible) {
      setMounted(true);
    } else if (mounted) {
      opacity.value = withTiming(0, { duration: 190, easing: Easing.in(Easing.cubic) }, (fin) => {
        if (fin) runOnJS(setMounted)(false);
      });
    }
  }, [visible]); // eslint-disable-line react-hooks/exhaustive-deps
  // Fade de entrada *depois* que a árvore montou — senão o withTiming corre antes
  // do Animated.View existir (nada consome o opacity) e o painel surge cheio,
  // sem fade. É por isso que hoje só o fade de saída aparece.
  useEffect(() => {
    if (mounted && visible) {
      opacity.value = withTiming(1, { duration: 220, easing: Easing.out(Easing.cubic) });
    }
  }, [mounted, visible]); // eslint-disable-line react-hooks/exhaustive-deps

  const fadeStyle = useAnimatedStyle(() => ({ opacity: opacity.value }));

  if (!mounted) return null;

  return (
    <Animated.View
      pointerEvents={visible ? 'auto' : 'none'}
      style={[{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: colors.bg, paddingTop: topInset }, fadeStyle]}
    >
      {mode === 'empty' ? (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingVertical: 8 }}>
          {recents.length === 0 ? (
            <View style={{ alignItems: 'center', gap: 8, paddingTop: 48, paddingHorizontal: 32 }}>
              <Icon name="search" size={28} color={colors.fgSubtle} />
              <Text size="base" color={colors.fgMuted} style={{ textAlign: 'center' }}>
                Busque pelo nome do produto.
              </Text>
            </View>
          ) : (
            <Section title="Buscas recentes" onClear={onClearRecents}>
              {recents.map((t) => (
                <Pressable
                  key={t}
                  onPress={() => onRunSearch(t)}
                  style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, paddingHorizontal: 16 }}
                >
                  <Icon name="clock" size={18} color={colors.fgMuted} />
                  <Text size="base" style={{ flex: 1 }}>
                    {t}
                  </Text>
                  <Pressable onPress={() => onRemoveRecent(t)} hitSlop={8}>
                    <Icon name="x" size={15} color={colors.fgSubtle} />
                  </Pressable>
                </Pressable>
              ))}
            </Section>
          )}
        </ScrollView>
      ) : mode === 'loading' ? (
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingTop: 8 }}>
          {[0, 1, 2, 3, 4, 5].map((i) => (
            <View key={i} style={{ flexDirection: 'row', gap: 13, paddingVertical: 11, paddingHorizontal: 16 }}>
              <Skeleton width={62} height={62} radius={10} />
              <View style={{ flex: 1, gap: 7, paddingTop: 4 }}>
                <Skeleton width="28%" height={9} />
                <Skeleton width="82%" height={13} />
                <Skeleton width="46%" height={9} />
              </View>
            </View>
          ))}
        </ScrollView>
      ) : count === 0 ? (
        <ScrollView keyboardShouldPersistTaps="handled">
          <Text size="base" color={colors.fgMuted} style={{ padding: 16 }}>
            Nenhum produto para “{query}”
          </Text>
        </ScrollView>
      ) : (
        <FlatList
          data={results}
          keyExtractor={(p) => String(p.id)}
          keyboardShouldPersistTaps="handled"
          onEndReached={onLoadMore}
          onEndReachedThreshold={0.5}
          {...LIST_WINDOW}
          // Linhas baixas (~95dp): 10 cobrem a primeira tela de uma vez.
          initialNumToRender={10}
          ListHeaderComponent={
            <Text size="base" color={colors.fgMuted} style={{ padding: 16 }}>
              <Text size="base" weight="bold">
                {count} {count === 1 ? 'produto' : 'produtos'}
              </Text>{' '}
              para “{query}”
            </Text>
          }
          renderItem={({ item }) => <ResultRow product={item} onPress={() => onOpenProduct(item.id)} />}
        />
      )}
    </Animated.View>
  );
}

function Section({
  title,
  onClear,
  children,
}: {
  title: string;
  onClear?: () => void;
  children: React.ReactNode;
}) {
  return (
    <View style={{ paddingBottom: 8 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 7, paddingHorizontal: 16, paddingTop: 12, paddingBottom: 4 }}>
        <Text size="sm" weight="bold" color={colors.fgMuted} style={{ flex: 1, textTransform: 'uppercase', letterSpacing: 0.3 }}>
          {title}
        </Text>
        {onClear ? (
          <Pressable onPress={onClear} hitSlop={8}>
            <Text size="sm" weight="semibold" color={colors.primary}>
              Limpar
            </Text>
          </Pressable>
        ) : null}
      </View>
      {children}
    </View>
  );
}

function ResultRow({ product, onPress }: { product: Product; onPress: () => void }) {
  const precoVisivel = usePrecoVisivel();
  return (
    <Pressable
      onPress={onPress}
      style={{
        flexDirection: 'row',
        gap: 13,
        paddingVertical: 11,
        paddingHorizontal: 16,
        borderBottomWidth: 1,
        borderBottomColor: colors.separator,
      }}
    >
      <ProductImage source={product.thumb ?? product.img} radius={10} style={{ width: 62, height: 62 }} />
      <View style={{ flex: 1, gap: 3 }}>
        <Text size="md" weight="bold" numberOfLines={1}>
          {product.title}
        </Text>
        <Text size={11} color={colors.primary} style={{ textTransform: 'uppercase' }}>
          {product.tag}
        </Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 2 }}>
          {product.pkgs.map((pk) => (
            <View key={pk.label} style={{ borderWidth: 1, borderColor: colors.border, backgroundColor: colors.bg, borderRadius: 6, paddingVertical: 2, paddingHorizontal: 7 }}>
              <Text size={11} color={colors.fgMuted}>
                {pkgLabel(pk.label)}{precoVisivel ? ` · R$ ${brl(pk.price)}` : ''}
              </Text>
            </View>
          ))}
        </View>
      </View>
    </Pressable>
  );
}

export default SearchPanel;
