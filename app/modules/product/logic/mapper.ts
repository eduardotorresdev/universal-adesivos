/**
 * Mapeamento forma-da-API → forma-da-view do detalhe: `Produto` (recurso de
 * `GET /api/produtos/{id}`) vira `ProductDetail` (o que a tela interna renderiza).
 *
 * Nasce no módulo (não em `lib/`) porque só esta tela o consome — ver
 * `docs/adr/0003-detalhe-produto-modulo-proprio.md`. Reusa a forma `Pkg` e o `brl`
 * de `@/mocks` p/ manter compat com `PkgRadioList`. O detalhe tem galeria
 * (`images`) e `description`, que o card de listagem (`Product`) não tem.
 */
import { ImageSourcePropType } from 'react-native';

import type { Pkg } from '@/mocks';
import type { Produto } from '@/types/catalog';
import { gruposDeVariantes, limparGrupos, limparVariantes, type Variante, type VariacaoGrupo } from '@/lib/variacoes';

export type ProductDetail = {
  id: number;
  title: string;
  /** Categoria (chip). `''` quando o payload não traz categoria. */
  tag: string;
  /** Embalagens (forma `Pkg`, compat `PkgRadioList`). */
  pkgs: Pkg[];
  /** Galeria — uma entrada por foto com url. Vazia se não houver foto. */
  images: ImageSourcePropType[];
  /** Texto da seção de descrição; `undefined` quando vazio/null (seção é omitida). */
  description?: string;
  /** Exclusividade (ADR 0015/#121) — ausente/`false` = produto aberto (comportamento atual). */
  exclusivo?: boolean;
  /** Variações (#180): grupos de opção; `[]` = produto sem variação. */
  variacoes: VariacaoGrupo[];
  /** Variantes versão + cor (ADR 0022); `[]` = API sem a migração. */
  variantes: Variante[];
};

export function mapProdutoToProductDetail(produto: Produto): ProductDetail {
  const quantidades = produto.quantidades ?? [];

  const pkgs: Pkg[] = quantidades.map((q) => ({
    id: q.id,
    label: q.label,
    price: q.price,
    prev: q.prev_price ?? undefined,
    quantidade: q.quantidade,
    ...(q.unidade ? { unidade: q.unidade } : {}),
  }));

  const images: ImageSourcePropType[] = (produto.fotos ?? [])
    .map((foto) => foto.url)
    .filter((url): url is string => !!url)
    .map((uri) => ({ uri }));

  const description = produto.description?.trim() ? produto.description : undefined;

  const variantes = limparVariantes(produto.variantes);
  const grupos = limparGrupos(produto.variacoes);

  return {
    id: produto.id,
    title: produto.title,
    tag: produto.categoria?.title ?? '',
    pkgs,
    images,
    description,
    exclusivo: produto.exclusivo === true,
    variacoes: grupos.length ? grupos : gruposDeVariantes(variantes),
    variantes,
  };
}
