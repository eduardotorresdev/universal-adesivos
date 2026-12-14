/**
 * Helper de scan de cache testado em isolamento: seed das infinite caches de
 * catálogo/busca e busca do Produto cru por id. Cobre hit (catálogo e busca),
 * cache frio e id inválido.
 */
import { QueryClient } from '@tanstack/react-query';

import { findProdutoInCache } from '@/lib/findProdutoInCache';
import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { searchKeys } from '@/modules/search/queries/searchKeys';
import type { PaginationMeta } from '@/types/api';
import type { Produto, ProdutosPage, ProdutosParams } from '@/types/catalog';

const meta: PaginationMeta = { current_page: 1, last_page: 1, per_page: 24, total: 1 };

const produto = (id: number): Produto => ({
  id,
  title: `Produto ${id}`,
  categoria_id: 1,
  fotos: [{ id, url: `https://img/${id}.png` }],
  quantidades: [{ id, price: 9.9, quantidade: 1, label: 'Unidade' }],
});

/** Seed de uma infinite cache (catálogo/busca) com uma página contendo `produtos`. */
function seedPage(client: QueryClient, key: readonly unknown[], produtos: Produto[]) {
  const page: ProdutosPage = { data: produtos, meta };
  client.setQueryData(key, { pages: [page], pageParams: [1] });
}

const params: ProdutosParams = { categoriaId: 1 };

describe('findProdutoInCache', () => {
  it('acha o Produto cru no cache do catálogo', () => {
    const client = criarQueryClientDeTeste();
    seedPage(client, catalogKeys.produtos(params), [produto(764), produto(765)]);

    expect(findProdutoInCache(client, 765)?.title).toBe('Produto 765');
  });

  it('acha o Produto cru no cache da busca', () => {
    const client = criarQueryClientDeTeste();
    seedPage(client, searchKeys.produtos({ search: 'aranha' }), [produto(900)]);

    expect(findProdutoInCache(client, 900)?.id).toBe(900);
  });

  it('cache frio (id não carregado em nenhuma listagem) → undefined', () => {
    const client = criarQueryClientDeTeste();
    seedPage(client, catalogKeys.produtos(params), [produto(764)]);

    expect(findProdutoInCache(client, 999999)).toBeUndefined();
  });

  it('id inválido (NaN / ≤0) → undefined sem varrer', () => {
    const client = criarQueryClientDeTeste();
    seedPage(client, catalogKeys.produtos(params), [produto(764)]);

    expect(findProdutoInCache(client, Number('abc'))).toBeUndefined();
    expect(findProdutoInCache(client, 0)).toBeUndefined();
    expect(findProdutoInCache(client, -1)).toBeUndefined();
  });
});
