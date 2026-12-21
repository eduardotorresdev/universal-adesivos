/** Produto — tela interna com galeria, embalagens e descrição (dados reais + skeleton).
 *  Presenter puro: consome só `useProductDetail` e não transforma dados. */
import React from 'react';
import { Pressable, ScrollView, View, useWindowDimensions } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, radius } from '@/theme';
import {
  Header,
  Text,
  Button,
  Icon,
  FavButton,
  ProductImage,
  ThumbCarousel,
  PkgRadioList,
  VariacaoGrid,
  Swatch,
  Skeleton,
  ExclusivoBadge,
  Toast,
} from '@/components/ui';
import { useProductDetail } from '@/modules/product';
import { useCart } from '@/modules/cart';
import { useFavorites } from '@/modules/favorites';
import { goBack, irParaAba } from '@/lib/navigation';
import { larguraTextoDoBotao, rotuloAdicionar } from '@/lib/precoUnitario';
import { brl } from '@/mocks';
import { chaveDe, detalhar, quantidadesDe, rotuloDe, totalDe } from '@/lib/variacoes';
import { AppHeader } from '@/components/AppHeader';
import { FranjaCadastro } from '@/components/FranjaCadastro';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { FotoViewer } from '@/components/overlays/FotoViewer';

export default function ProdutoScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const p = useProductDetail(id);
  const photoHeight = usePhotoHeight();
  const { isFavorite, toggle: toggleFavorite } = useFavorites();
  const { add, remove, lineFor } = useCart();
  const insets = useSafeAreaInsets();

  // Variações (#180): a grade parte do que já está no carrinho e vira o valor
  // final da linha ao confirmar (não soma por cima, como o "Adicionar" comum).
  const grupos = p.product?.variacoes ?? [];
  const comVariacoes = grupos.length > 0;
  const linha = p.product ? lineFor(p.product.id) : undefined;
  const [editadas, setEditadas] = React.useState<Record<string, number> | null>(null);
  const [fotosAbertas, setFotosAbertas] = React.useState(false);
  // Largura dos botões de adicionar: sem espaço, o total vai para a 2ª linha (sem o "·" pendurado).
  const [larguraAdicionar, setLarguraAdicionar] = React.useState<number>();
  // Adicionar fica na tela (categorização v2): aviso com "Ver carrinho" logo acima do rodapé de compra.
  const [aviso, setAviso] = React.useState<string | null>(null);
  const [rodapeH, setRodapeH] = React.useState(0);
  const esconderAviso = React.useCallback(() => setAviso(null), []);
  const quantidades = editadas ?? quantidadesDe(linha?.variacoes);
  const detalhamento = detalhar(grupos, quantidades);
  const totalVariacoes = totalDe(detalhamento);
  // Cadastro com aprovação: sem preço, o produto vira só vitrine (sem quantidade, sem "Adicionar").
  const precoVisivel = usePrecoVisivel();

  if (p.notFound) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.bg }}>
        <Header title="Produto" onBack={() => goBack()} showAccount={false} />
        <View style={{ flex: 1, paddingHorizontal: 32 }}>
          <View style={{ flex: 1 }} />
          <View style={{ alignItems: 'center', gap: 10 }}>
            <Icon name="package" size={48} color={colors.borderStrong} />
            <Text size="lg" weight="bold">Produto não encontrado</Text>
            <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
              Ele pode ter saído do catálogo. Veja os outros produtos disponíveis.
            </Text>
            <Button label="Ver catálogo" onPress={() => irParaAba('/(tabs)')} style={{ alignSelf: 'center' }} />
          </View>
          <View style={{ flex: 2 }} />
        </View>
      </View>
    );
  }

  const product = p.product;

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Produto" variant="primary" onBack={() => goBack()} />
      <FranjaCadastro />

      {p.isLoading || !product ? (
        <ProdutoSkeleton />
      ) : (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 24 }}>

          <View
            style={[
              { height: photoHeight, width: '100%', borderRadius: radius.card },
              // Destaque premium — moldura distinta de promo/lançamento (ADR 0015, issue #123).
              product.exclusivo ? { borderWidth: 2, borderColor: colors.premium } : null,
            ]}
          >
            <Pressable
              testID="produto-foto"
              onPress={() => setFotosAbertas(true)}
              disabled={!p.images.length}
              accessibilityRole="button"
              accessibilityLabel={`Ampliar foto de ${product.title}`}
              accessibilityHint="Abre as fotos em tela cheia"
              style={{ width: '100%', height: '100%' }}
            >
              <ProductImage
                source={p.images[p.activeImage]}
                radius={radius.card}
                fit="contain"
                style={{ width: '100%', height: '100%' }}
              />
            </Pressable>
            {product.exclusivo ? (
              <ExclusivoBadge style={{ position: 'absolute', top: 8, left: 8 }} />
            ) : null}
          </View>
          {p.images.length > 1 ? (
            <ThumbCarousel sources={p.images} active={p.activeImage} onSelect={p.setActiveImage} size={56} />
          ) : null}

          <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 12 }}>
            <View style={{ flex: 1, gap: 6 }}>
              <Text size="2xl" weight="bold" leading="snug">
                {product.title}
              </Text>
              {product.tag ? (
                <View style={{ alignSelf: 'flex-start', backgroundColor: colors.primarySubtle, paddingVertical: 4, paddingHorizontal: 10, borderRadius: 999 }}>
                  <Text size="xs" weight="semibold" color={colors.primaryStrong}>
                    {product.tag}
                  </Text>
                </View>
              ) : null}
            </View>
            <FavButton size={36} on={isFavorite(product.id)} onToggle={() => toggleFavorite(product.id)} style={{ position: 'relative' }} />
          </View>

          <PkgRadioList pkgs={product.pkgs} selected={p.selectedPkg} onSelect={p.selectPkg} />

          {/* Variante única: nada a escolher, a cor (e a versão) é informação; o pedido leva a variante. */}
          {!comVariacoes && product.variantes.length === 1 ? (
            <View testID="variante-unica" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <Swatch cor={product.variantes[0].cor} decorative />
              <Text size="md" color={colors.fgMuted}>
                {product.variantes[0].cor ? 'Cor' : 'Versão'}:{' '}
                <Text size="md" weight="semibold">
                  {rotuloDe(product.variantes[0])}
                </Text>
              </Text>
            </View>
          ) : null}

          {comVariacoes && precoVisivel ? (
            <VariacaoGrid
              grupos={grupos}
              variantes={product.variantes}
              quantidades={quantidades}
              onChange={(opcoes, v) =>
                // Funcional: toques rápidos em linhas diferentes não se sobrescrevem.
                setEditadas((prev) => ({ ...(prev ?? quantidadesDe(linha?.variacoes)), [chaveDe(opcoes)]: v }))
              }
            />
          ) : null}

          {product.description ? (
            <View style={{ gap: 6 }}>
              <Text size="md" weight="bold">
                Descrição
              </Text>
              <Text size="base" color={colors.fgMuted} leading="relaxed">
                {product.description}
              </Text>
            </View>
          ) : null}
        </ScrollView>
      )}

      {/* Footer: subtotal + adicionar */}
      {!p.isLoading && product && precoVisivel && comVariacoes ? (
        <View onLayout={(e) => setRodapeH(e.nativeEvent.layout.height)} style={{ backgroundColor: colors.surface, padding: 16, paddingBottom: 16 + insets.bottom, gap: 12, borderTopWidth: 1, borderTopColor: colors.separator }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <Text size="md" color={colors.fgMuted}>
              {totalVariacoes === 0
                ? 'Nenhuma opção escolhida'
                : `Subtotal · ${totalVariacoes} ${totalVariacoes === 1 ? 'unidade' : 'unidades'}`}
            </Text>
            <Text size="xl" weight="extrabold">
              R$ {brl((product.pkgs[p.selectedPkg]?.price ?? 0) * totalVariacoes)}
            </Text>
          </View>
          {totalVariacoes === 0 && !linha ? (
            <Text size="sm" color={colors.fgMuted}>
              Use os botões + ao lado de cada opção para informar a quantidade.
            </Text>
          ) : null}
          <View onLayout={(e) => setLarguraAdicionar(e.nativeEvent.layout.width)}>
            <Button
              testID="variacoes-confirmar"
              label={
                totalVariacoes === 0 && linha
                  ? 'Remover do carrinho'
                  : linha
                    ? 'Atualizar carrinho'
                    : totalVariacoes === 0
                      ? 'Adicionar'
                      : rotuloAdicionar(
                          product.pkgs[p.selectedPkg],
                          totalVariacoes,
                          'Adicionar',
                          larguraAdicionar && larguraTextoDoBotao(larguraAdicionar),
                        )
              }
              numberOfLines={2}
              icon="cart"
              block
              height={48}
              disabled={totalVariacoes === 0 && !linha}
              onPress={() => {
                if (totalVariacoes === 0) {
                  remove(product.id);
                } else {
                  add({
                    product: {
                      id: product.id,
                      title: product.title,
                      tag: product.tag,
                      pkgs: product.pkgs,
                      img: p.images[0],
                      variacoes: grupos,
                      ...(product.variantes.length ? { variantes: product.variantes } : {}),
                    },
                    quantidade_produto_id: product.pkgs[p.selectedPkg]?.id ?? 0,
                    variacoes: detalhamento,
                  });
                }
                setAviso(totalVariacoes === 0 ? 'Removido do carrinho' : linha ? '✓ Carrinho atualizado' : '✓ Adicionado ao carrinho');
              }}
            />
          </View>
        </View>
      ) : null}
      {!p.isLoading && product && precoVisivel && !comVariacoes ? (
        <View onLayout={(e) => setRodapeH(e.nativeEvent.layout.height)} style={{ backgroundColor: colors.surface, padding: 16, paddingBottom: 16 + insets.bottom, gap: 12, borderTopWidth: 1, borderTopColor: colors.separator }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <Text size="md" color={colors.fgMuted}>
              Subtotal
            </Text>
            <Text size="xl" weight="extrabold">
              R$ {p.subtotalLabel}
            </Text>
          </View>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
              <StepBtn icon="minus" onPress={p.decQty} />
              <Text size="lg" weight="bold" style={{ minWidth: 24, textAlign: 'center' }}>
                {p.qty}
              </Text>
              <StepBtn icon="plus" onPress={p.incQty} />
            </View>
            <View style={{ flex: 1 }} onLayout={(e) => setLarguraAdicionar(e.nativeEvent.layout.width)}>
              <Button
                testID="produto-adicionar"
                label={rotuloAdicionar(
                  product.pkgs[p.selectedPkg],
                  p.qty,
                  'Adicionar',
                  larguraAdicionar && larguraTextoDoBotao(larguraAdicionar),
                )}
                numberOfLines={2}
                icon="cart"
                block
                height={48}
                onPress={() => {
                  add({
                    product: {
                      id: product.id,
                      title: product.title,
                      tag: product.tag,
                      pkgs: product.pkgs,
                      img: p.images[0],
                    },
                    quantidade_produto_id: product.pkgs[p.selectedPkg]?.id ?? 0,
                    quantidade: p.qty,
                  });
                  setAviso('✓ Adicionado ao carrinho');
                }}
              />
            </View>
          </View>
        </View>
      ) : null}
      <Toast
        message={aviso}
        onHide={esconderAviso}
        duration={4000}
        style={{ bottom: rodapeH + 12 }}
        action={aviso && aviso !== 'Removido do carrinho' ? { label: 'Ver carrinho', onPress: () => irParaAba('/(tabs)/carrinho') } : undefined}
      />
      {/* Montado só aberto: cada abertura começa na foto ativa, sem estado da anterior. */}
      {product && fotosAbertas ? (
        <FotoViewer
          visible
          images={p.images}
          initialIndex={p.activeImage}
          title={product.title}
          onClose={() => setFotosAbertas(false)}
        />
      ) : null}
    </View>
  );
}

function StepBtn({ icon, onPress }: { icon: 'minus' | 'plus'; onPress: () => void }) {
  return (
    <Pressable
      testID={icon === 'minus' ? 'qty-minus' : 'qty-plus'}
      onPress={onPress}
      style={{
        width: 38,
        height: 38,
        borderRadius: 10,
        borderWidth: 1.5,
        borderColor: '#CCCCCC',
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Icon name={icon} size={20} color={colors.fg} />
    </Pressable>
  );
}

/**
 * Altura da foto: 10:9, a proporção em que o CMS grava as fotos (700×630), para a
 * foto caber inteira sem o corte/ampliação que variava por produto (#179). Limitada
 * a 40% da tela para as embalagens não sumirem da primeira dobra em tela baixa — a
 * sobra lateral some no fundo, que tem a cor do canvas da foto.
 */
function usePhotoHeight() {
  const { width, height } = useWindowDimensions();
  return Math.round(Math.min((width - 32) * 0.9, height * 0.4));
}

function ProdutoSkeleton() {
  const photoHeight = usePhotoHeight();
  return (
    <ScrollView contentContainerStyle={{ padding: 16, gap: 14 }}>
      <Skeleton width={70} height={11} />
      <Skeleton width="100%" height={photoHeight} radius={12} />
      <View style={{ flexDirection: 'row', gap: 8 }}>
        {[0, 1, 2, 3, 4, 5].map((i) => (
          <Skeleton key={i} width={44} height={44} radius={9} />
        ))}
      </View>
      <Skeleton width="82%" height={22} />
      <Skeleton width={96} height={22} radius={999} />
      {[0, 1, 2].map((i) => (
        <Skeleton key={i} width="100%" height={56} radius={12} />
      ))}
    </ScrollView>
  );
}
