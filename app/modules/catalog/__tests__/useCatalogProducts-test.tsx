/**
 * Logic do catálogo testada em isolamento — sem renderizar a tela.
 * O service (fetch) é mockado; exercita o pattern: a regra de negócio (montar
 * params + mapear Produto→Product) roda só com a query por baixo.
 */
import React from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useCatalogProducts } from '@/modules/catalog';
import type { Barra, Produto, ProdutosPage } from '@/types/catalog';

const mockGetCatalogProdutos = jest.fn();
const mockGetBarras = jest.fn();
jest.mock('@/modules/catalog/services/produtos', () => ({
  getCatalogProdutos: (params: unknown) => mockGetCatalogProdutos(params),
  getBarras: (params: unknown) => mockGetBarras(params),
}));

const produto = (id: number, overrides: Partial<Produto> = {}): Produto => ({
  id,
  title: `Produto ${id}`,
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos', slug: 'adesivos', status_id: 1 },
  fotos: [{ id: id * 10, url: `https://img/${id}.png` }],
  quantidades: [
    { id: id * 100, price: 10, prev_price: 12, quantidade: 1, label: 'Unidade' },
  ],
  ...overrides,
});

const page = (data: Produto[], total = data.length): ProdutosPage => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 20, total },
});

function wrapper({ children }: { children: React.ReactNode }) {
  const client = criarQueryClientDeTeste();
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  mockGetCatalogProdutos.mockReset();
  mockGetCatalogProdutos.mockResolvedValue(page([produto(1), produto(2)], 596));
});

describe('useCatalogProducts', () => {
  it('mapeia Produto (API) → Product (view) e expõe meta.total como count', async () => {
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });

    expect(result.current.isLoading).toBe(true);
    expect(result.current.products).toEqual([]);

    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    expect(result.current.products).toHaveLength(2);
    const [first] = result.current.products;
    expect(first.tag).toBe('Adesivos');
    expect(first.pkgs).toEqual([{ id: 100, label: 'Unidade', price: 10, prev: 12, quantidade: 1 }]);
    expect(first.img).toEqual({ uri: 'https://img/1.png' });
    expect(first.promo).toBe(true);
    expect(result.current.count).toBe(596); // total do meta, não products.length
  });

  it('applyFiltros comete a seleção e deriva filterCount', async () => {
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    act(() => result.current.applyFiltros({ tipo_produto: ['protetores', 'capas'] }));
    expect(result.current.filterCount).toBe(2);

    await waitFor(() =>
      expect(mockGetCatalogProdutos).toHaveBeenLastCalledWith(
        expect.objectContaining({ filtros: { tipo_produto: ['protetores', 'capas'] } }),
      ),
    );
  });

  // #106: a ordenação por preço chega à API, e trocar a opção refaz a busca.
  it('Menor preço manda sort=preco e refaz a busca', async () => {
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });
    expect(mockGetCatalogProdutos).toHaveBeenLastCalledWith(expect.objectContaining({ sort: undefined }));

    act(() => result.current.setSortLabel('Menor preço'));

    await waitFor(() => expect(mockGetCatalogProdutos).toHaveBeenLastCalledWith(expect.objectContaining({ sort: 'preco' })));
  });

  it('barra em "Todos tipos" e dentro do tipo, na mesma base da listagem; a aba troca o nível e limpa os de baixo', async () => {
    const todos: Barra = { linhas: [{ faceta: 'marca_moto', rotulo: 'Marca', opcoes: [{ slug: null, label: 'Todas', total: 9, ativo: true }] }], caminho: [], filtros_extras: true };
    const barra: Barra = { linhas: [{ faceta: 'marca_moto', rotulo: 'Marca', opcoes: [{ slug: null, label: 'Todas', total: 3, ativo: true }] }], caminho: [], filtros_extras: false };
    mockGetBarras.mockResolvedValue(todos);
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });
    // "Todos tipos": a barra também aparece (o filtro por moto nunca vai para o drawer).
    await waitFor(() => expect(result.current.barra).toEqual(todos), { timeout: 5000 });
    expect(mockGetBarras).toHaveBeenLastCalledWith(expect.objectContaining({ filtros: {} }));
    expect(result.current.temFiltros).toBe(true);

    mockGetBarras.mockResolvedValue(barra);

    act(() => result.current.applyFiltros({ tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'], cor: ['preto'] }));
    await waitFor(() => expect(result.current.barra).toEqual(barra));
    expect(mockGetBarras).toHaveBeenLastCalledWith(expect.objectContaining({ filtros: { tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'], cor: ['preto'] } }));
    // Sem cilindrada, cor, acabamento nem tema no tipo: sem botão Filtros. Badge: só a cor (tipo, marca e modelo estão nas barras).
    expect(result.current.temFiltros).toBe(false);
    expect(result.current.filterCount).toBe(1);

    act(() => result.current.escolherNaBarra('marca_moto', 'yamaha'));
    expect(result.current.filtros).toEqual({ tipo_produto: ['protetores'], cor: ['preto'], marca_moto: ['yamaha'] });
  });
});

