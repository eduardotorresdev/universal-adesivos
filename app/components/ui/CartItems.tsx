/** Itens do carrinho — CartRow, GiftRow, CrossSellItem.
 *  Portado de `screens-b.jsx`. Separadores borda a borda (regra do projeto). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';
import { ProductImage } from './ProductImage';
import { PackageSelector } from './PackageSelector';
import { CartStepper } from './Stepper';
import { BadgeCorner } from './Badge';
import { Progress } from './Progress';
import { SwatchRow } from './Swatch';
import { confirmRemoveFromCart } from './feedback';
import { Product, brl } from '@/mocks/products';
import { embalagemPadrao, precoUnitario, textosDaUnidade } from '@/lib/precoUnitario';

export function Thumb({ product, size = 64 }: { product: Product; size?: number }) {
  return (
    <View style={{ width: size, alignItems: 'center', gap: 4 }}>
      <ProductImage source={product.img} radius={8} style={{ width: size, height: size }} />
    </View>
  );
}

/** Linha de item do carrinho (com stepper e seletor de embalagem). */
export function CartRow({
  product,
  qty,
  pkgIndex,
  onQty,
  onSelectPkg,
  onOpenDrawer,
  changedPkg,
  detalhe,
  hexes,
  onEditVariacoes,
  last,
}: {
  product: Product;
  qty: number;
  pkgIndex: number;
  onQty: (v: number) => void;
  onSelectPkg: (i: number) => void;
  onOpenDrawer?: () => void;
  /** Repetir pedido (#77): embalagem congelada sumiu, foi substituída pela mais próxima. */
  changedPkg?: boolean;
  /** Variações escolhidas (#180), ex. "2× KS / Azul · 1× ES / Preto". */
  detalhe?: string | null;
  /** Cores (hex) das variantes escolhidas — bolinhas ao lado do detalhe. */
  hexes?: string[];
  /** Linha com variações: a quantidade é editada na grade do produto, não no stepper. */
  onEditVariacoes?: () => void;
  last?: boolean;
}) {
  const pk = product.pkgs[pkgIndex];
  const unidade = precoUnitario(product.pkgs, pkgIndex);
  return (
    <View
      testID={`cart-row-${product.id}`}
      style={{
        flexDirection: 'row',
        gap: 12,
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <Thumb product={product} />
      <View style={{ flex: 1, gap: 8 }}>
        <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 8 }}>
          <Text size="md" weight="bold" leading="snug" style={{ flex: 1 }} numberOfLines={2}>
            {product.title}
          </Text>
          {detalhe && onEditVariacoes ? (
            <Pressable
              testID={`cart-remove-${product.id}`}
              accessibilityRole="button"
              accessibilityLabel={`Remover ${product.title} do carrinho`}
              hitSlop={10}
              onPress={() => confirmRemoveFromCart(() => onQty(0))}
              style={{ width: 32, height: 32, alignItems: 'center', justifyContent: 'center' }}
            >
              <Icon name="trash" size={18} color={colors.fgMuted} />
            </Pressable>
          ) : (
            <CartStepper value={qty} onChange={onQty} testID={`cart-stepper-${product.id}`} />
          )}
        </View>
        {detalhe ? (
          <Pressable
            testID={`cart-variacoes-${product.id}`}
            accessibilityRole="button"
            accessibilityLabel={`Alterar opções de ${product.title}`}
            onPress={onEditVariacoes}
            style={{ gap: 2 }}
          >
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
              <SwatchRow hexes={hexes} />
              <Text size="sm" color={colors.fgMuted} leading="snug" style={{ flex: 1 }}>
                {detalhe}
              </Text>
            </View>
            {onEditVariacoes ? (
              <Text size="sm" weight="semibold" color={colors.primaryStrong}>
                {qty} {qty === 1 ? 'unidade' : 'unidades'} · Alterar opções
              </Text>
            ) : null}
          </Pressable>
        ) : null}
        {changedPkg ? <BadgeCorner label="Qtd. mudou" bg={colors.warning} /> : null}
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          {/* Embalagem encolhe (e vira dropdown se os chips não cabem); o preço nunca sai da tela (#107). */}
          <View testID={`cart-embalagem-${product.id}`} style={{ flexShrink: 1, flexGrow: 1, minWidth: 0 }}>
            <PackageSelector
              pkgs={product.pkgs}
              selected={pkgIndex}
              onSelect={onSelectPkg}
              onOpenDrawer={onOpenDrawer}
              adaptavel
            />
          </View>
          <View testID={`cart-preco-${product.id}`} style={{ alignItems: 'flex-end', flexShrink: 0, marginLeft: 8 }}>
            {pk.prev ? (
              <Text size="xs" color={colors.fgSubtle} style={{ textDecorationLine: 'line-through' }}>
                R$ {brl(pk.prev * qty)}
              </Text>
            ) : null}
            <Text size="base" weight="extrabold">
              R$ {brl(pk.price * qty)}
            </Text>
            {unidade ? (
              <Text testID={`cart-unitario-${product.id}`} size="xs" color={colors.fgMuted}>
                R$ {brl(unidade.unitario)}
                {textosDaUnidade(unidade.unidade).barra}
              </Text>
            ) : null}
          </View>
        </View>
      </View>
    </View>
  );
}

/**
 * Barra de progresso do próximo brinde por `valor_total` (#90). `ratio` (0..1) e
 * `falta` vêm derivados dos totais do servidor — sem meta local (ADR 0011).
 */
export function GiftProgressBar({
  nome,
  falta,
  ratio,
  testID,
}: {
  nome: string;
  falta: number;
  ratio: number;
  testID?: string;
}) {
  return (
    <View
      testID={testID}
      style={{
        gap: 9,
        paddingVertical: 12,
        paddingHorizontal: 16,
        backgroundColor: colors.successSubtle,
        borderRadius: 12,
      }}
    >
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 7 }}>
        <Icon name="gift" size={16} color={colors.successStrong} />
        <Text size={13} weight="bold" color={colors.successStrong} style={{ flex: 1 }}>
          Faltam R$ {brl(falta)} para ganhar {nome}
        </Text>
      </View>
      <Progress value={ratio * 100} done={ratio >= 1} />
    </View>
  );
}

/** Linha de brinde ganho. */
export function GiftRow({
  product,
  size = 64,
  qtyBadge,
  last,
  testID,
}: {
  product: Product;
  size?: number;
  qtyBadge?: number;
  last?: boolean;
  testID?: string;
}) {
  return (
    <View
      testID={testID}
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View>
        <ProductImage source={product.img} radius={8} style={{ width: size, height: size }} />
        {qtyBadge ? (
          <View
            style={{
              position: 'absolute',
              top: -7,
              right: -7,
              minWidth: 20,
              height: 20,
              paddingHorizontal: 5,
              borderRadius: 10,
              backgroundColor: colors.secondary,
              borderWidth: 2,
              borderColor: colors.surface,
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <Text size={11.5} weight="extrabold" color="#fff">
              {qtyBadge}
            </Text>
          </View>
        ) : null}
      </View>
      <View style={{ flex: 1 }}>
        <Text size="md" weight="bold" numberOfLines={1}>
          {product.title}
        </Text>
        <Text size="xs" color={colors.fgMuted} style={{ marginTop: 2 }}>
          {product.pkgs[0]?.label ?? 'Brinde'}
        </Text>
      </View>
      <View style={{ paddingVertical: 3, paddingHorizontal: 9, borderRadius: 999, backgroundColor: colors.successSubtle }}>
        <Text size={11} weight="extrabold" color={colors.successStrong}>
          BRINDE
        </Text>
      </View>
    </View>
  );
}

/** Item de cross-sell ("clientes também compraram"). */
export function CrossSellItem({
  product,
  added,
  onAdd,
  testID,
}: {
  product: Product;
  added?: boolean;
  onAdd?: () => void;
  testID?: string;
}) {
  const pkgIndex = embalagemPadrao(product.pkgs); // a mesma que o Adicionar usa (#156)
  const pk = product.pkgs[pkgIndex];
  const unidade = precoUnitario(product.pkgs, pkgIndex);
  // Recomendação sem embalagem não tem preço nem como ser adicionada (#114).
  if (!pk) return null;
  const off = pk.prev && pk.prev > pk.price ? Math.round((1 - pk.price / pk.prev) * 100) : 0;
  return (
    <View testID={testID} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 4 }}>
      <ProductImage source={product.img} radius={8} style={{ width: 46, height: 46 }} />
      <View style={{ flex: 1 }}>
        <Text size={13} weight="semibold" leading="snug" numberOfLines={1}>
          {product.title}
        </Text>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 7, marginTop: 3 }}>
          {off > 0 ? (
            <Text size={11.5} color={colors.fgSubtle} style={{ textDecorationLine: 'line-through' }}>
              R$ {brl(pk.prev!)}
            </Text>
          ) : null}
          <Text size={14} weight="extrabold" color={off > 0 ? colors.primary : colors.fg}>
            R$ {brl(pk.price)}
          </Text>
          {unidade ? (
            <Text size={11.5} color={colors.fgMuted}>
              R$ {brl(unidade.unitario)}
              {textosDaUnidade(unidade.unidade).barra}
            </Text>
          ) : null}
          {off > 0 ? (
            <View
              style={{
                paddingVertical: 2,
                paddingHorizontal: 6,
                borderRadius: 5,
                backgroundColor: colors.successSubtle,
              }}
            >
              <Text size={11} weight="extrabold" color={colors.successStrong}>
                -{off}%
              </Text>
            </View>
          ) : null}
        </View>
      </View>
      {added ? (
        <View
          testID={testID ? `${testID}-added` : undefined}
          style={{
            flexDirection: 'row',
            alignItems: 'center',
            gap: 5,
            height: 32,
            paddingHorizontal: 11,
            borderRadius: 9,
            backgroundColor: colors.successSubtle,
          }}
        >
          <Icon name="check" size={15} stroke={3} color={colors.success} />
          <Text size={12.5} weight="bold" color={colors.successStrong}>
            Adicionado
          </Text>
        </View>
      ) : (
        <Pressable
          testID={testID ? `${testID}-add` : undefined}
          onPress={onAdd}
          style={{
            width: 32,
            height: 32,
            borderRadius: 9,
            backgroundColor: colors.primary,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Icon name="plus" size={17} color="#fff" />
        </Pressable>
      )}
    </View>
  );
}
