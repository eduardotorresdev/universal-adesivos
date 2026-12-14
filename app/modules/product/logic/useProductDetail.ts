/**
 * Logic do detalhe de produto: a regra de negócio da tela interna, isolada do
 * presenter.
 *
 * Busca o produto via React Query, mapeia `Produto → ProductDetail` (o presenter
 * nunca vê `Produto`) e é dona da seleção que afeta o cálculo — embalagem e
 * quantidade — recalculando o subtotal. Entrega dados PRONTOS (inclusive o
 * `subtotalLabel` já formatado) para o presenter só renderizar. Estado que afeta
 * dados mora aqui, não no presenter (mesmo princípio de `modules/search`).
 */
import { embalagemPadrao } from '@/lib/precoUnitario';
import { useCallback, useMemo, useState } from 'react';
import { ImageSourcePropType } from 'react-native';

import { brl } from '@/mocks';
import { mapProdutoToProductDetail, type ProductDetail } from '@/modules/product/logic/mapper';
import { useProductDetailQuery } from '@/modules/product/queries/produto';

export type ProductDetailLogic = {
  /** Produto na forma da view; `undefined` enquanto carrega ou em "não encontrado". */
  product?: ProductDetail;
  /** Galeria pronta (atalho de `product.images`); `[]` antes de carregar. */
  images: ImageSourcePropType[];
  isLoading: boolean;
  /** id inválido (NaN), 404 ou erro de rede — todos caem em "não encontrado". */
  notFound: boolean;
  /** Índice da embalagem selecionada (default = primeira). */
  selectedPkg: number;
  selectPkg: (i: number) => void;
  /** Índice da foto ativa na galeria. */
  activeImage: number;
  setActiveImage: (i: number) => void;
  qty: number;
  incQty: () => void;
  decQty: () => void;
  /** Subtotal já formatado em BRL (ex.: "29,80"). */
  subtotalLabel: string;
};

export function useProductDetail(id: string | number): ProductDetailLogic {
  const numericId = Number(id);
  const validId = Number.isInteger(numericId) && numericId > 0;

  const query = useProductDetailQuery(numericId, validId);

  const product = useMemo(
    () => (query.data ? mapProdutoToProductDetail(query.data) : undefined),
    [query.data],
  );

  // Sem escolha do cliente, vem a embalagem mais econômica (#156).
  const [escolhida, setSelectedPkg] = useState<number | null>(null);
  const selectedPkg = escolhida ?? (product ? embalagemPadrao(product.pkgs) : 0);
  const [activeImage, setActiveImage] = useState(0);
  const [qty, setQty] = useState(1);

  const selectPkg = useCallback((i: number) => setSelectedPkg(i), []);
  const incQty = useCallback(() => setQty((q) => q + 1), []);
  const decQty = useCallback(() => setQty((q) => Math.max(1, q - 1)), []);

  const subtotal = (product?.pkgs[selectedPkg]?.price ?? 0) * qty;

  return {
    product,
    images: product?.images ?? [],
    isLoading: validId && query.isPending,
    notFound: !validId || query.isError,
    selectedPkg,
    selectPkg,
    activeImage,
    setActiveImage,
    qty,
    incQty,
    decQty,
    subtotalLabel: brl(subtotal),
  };
}
