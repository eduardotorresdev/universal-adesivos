/** Linha de favorito — mesmo layout do `CartRow` (thumb + título + preço)
 *  p/ consistência visual, trocando stepper/embalagem pelas ações remover/adicionar.
 *  O título NÃO é truncado (o nome completo importa na lista de salvos). */
import { embalagemPadrao, precoUnitario, textosDaUnidade } from '@/lib/precoUnitario';
import React from 'react';
import { Pressable, View } from 'react-native';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { colors } from '@/theme';
import { Text } from './Text';
import { AddToCart } from './Stepper';
import { Thumb } from './CartItems';
import { Product, brl } from '@/mocks/products';

export function FavRow({
  product,
  onPress,
  onRemove,
  qty,
  onQtyChange,
  last,
}: {
  product: Product;
  onPress?: () => void;
  onRemove?: () => void;
  qty?: number;
  onQtyChange?: (v: number) => void;
  last?: boolean;
}) {
  const i = embalagemPadrao(product.pkgs); // a mesma que o Adicionar põe no carrinho (#156)
  const pk = product.pkgs[i];
  const unidade = precoUnitario(product.pkgs, i);
  const precoVisivel = usePrecoVisivel();
  return (
    <Pressable
      onPress={onPress}
      style={{
        gap: 8,
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View style={{ flexDirection: 'row', gap: 12 }}>
        <Thumb product={product} />
        <View style={{ flex: 1, gap: 6 }}>
          <Text size="md" weight="bold" leading="snug">
            {product.title}
          </Text>
          {precoVisivel ? (
          <Text size="lg" weight="extrabold">
            R$ {brl(pk.price)}
          </Text>
          ) : null}
          {precoVisivel && unidade ? (
            <Text size="xs" color={colors.fgMuted}>
              R$ {brl(unidade.unitario)} {textosDaUnidade(unidade.unidade).cada}
              {unidade.economia ? ` · -${unidade.economia.pct}% ${textosDaUnidade(unidade.unidade).por}` : ''}
            </Text>
          ) : null}
        </View>
      </View>
      {/* Rodapé em largura total: Remover na borda esquerda do card, Adicionar na
          direita; ambos alinhados ao bottom. */}
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
        <Pressable onPress={onRemove} hitSlop={6}>
          <Text size="sm" weight="semibold" color={colors.fgMuted}>
            Remover
          </Text>
        </Pressable>
        {precoVisivel ? (
        <View style={{ width: 150 }}>
          <AddToCart
            value={qty ?? 0}
            onChange={onQtyChange ?? (() => {})}
            height={40}
            total={(pk.quantidade ?? 1) > 1 ? `R$ ${brl(pk.price)}` : undefined}
          />
        </View>
        ) : null}
      </View>
    </Pressable>
  );
}

export default FavRow;
