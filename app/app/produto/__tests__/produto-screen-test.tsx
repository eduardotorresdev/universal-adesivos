/**
 * Tela de produto testada fim-a-fim (presenter + logic + query reais, service e
 * navegação mockados). Cobre o wiring que as units não veem: os condicionais de
 * render (galeria escondida com 1 foto, descrição/tag ausentes, "não encontrado")
 * e os efeitos de toque (favoritar via `useFavorites`, adicionar → navega).
 *
 * `expo-router` não é mockado no jest-setup — mockado aqui: `id` da rota controlável
 * por teste e `router` espionável. O service segue o padrão do `useProductDetail-test`.
 */
import React from 'react';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, fireEvent } from '@testing-library/react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { useFavorites } from '@/modules/favorites';
import { Text } from '@/components/ui';
import type { Produto } from '@/types/catalog';

jest.mock('expo-router', () => ({
  __esModule: true,
  useLocalSearchParams: jest.fn(() => ({ id: '764' })),
  useFocusEffect: jest.fn(),
  router: { push: jest.fn(), back: jest.fn(), replace: jest.fn(), dismissTo: jest.fn(), canGoBack: jest.fn(() => true) },
}));

const mockSetStatusBarStyle = jest.fn();
jest.mock('expo-status-bar', () => ({
  setStatusBarStyle: (st: string) => mockSetStatusBarStyle(st),
  StatusBar: () => null,
}));

const mockGetProductDetail = jest.fn();
jest.mock('@/modules/product/services/produto', () => ({
  getProductDetail: (id: number) => mockGetProductDetail(id),
}));

// O carrinho real (`useCart`) lê o login; aqui a tela roda como convidado (buffer
// local), sem precisar do AuthProvider.
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ isAuthenticated: false }),
}));

import { router, useLocalSearchParams } from 'expo-router';
import ProdutoScreen from '@/app/produto/[id]';

const mockRouter = router as jest.Mocked<typeof router>;
const setRouteId = (id: string) => (useLocalSearchParams as jest.Mock).mockReturnValue({ id });

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  description: 'Adesivo refletivo de alta durabilidade.',
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [
    { id: 1, url: 'https://img/1.png' },
    { id: 2, url: 'https://img/2.png' },
  ],
  quantidades: [
    { id: 10, price: 24.9, prev_price: 29.0, quantidade: 10, label: 'Embalagem c/ 10' },
    { id: 11, price: 2.9, quantidade: 1, label: 'Unidade' },
  ],
  ...overrides,
});

/** Sonda do estado compartilhado: revela se o produto 764 está favoritado. */
function FavProbe() {
  const { isFavorite } = useFavorites();
  return <Text testID="fav-probe">{isFavorite(764) ? 'yes' : 'no'}</Text>;
}

// Insets síncronos para o Header (`useSafeAreaInsets`) renderizar sob jest.
const safeAreaMetrics = {
  frame: { x: 0, y: 0, width: 390, height: 844 },
  insets: { top: 47, left: 0, right: 0, bottom: 34 },
};

let client: QueryClient;

function renderScreen() {
  // O clear no afterEach descarta o cache de cada teste.
  client = criarQueryClientDeTeste();
  return render(
    <SafeAreaProvider initialMetrics={safeAreaMetrics}>
      <QueryClientProvider client={client}>
        <ProdutoScreen />
        <FavProbe />
      </QueryClientProvider>
    </SafeAreaProvider>,
  );
}

beforeEach(async () => {
  await AsyncStorage.clear();
  setRouteId('764');
  mockRouter.push.mockReset();
  mockRouter.back.mockReset();
  mockGetProductDetail.mockReset();
  mockGetProductDetail.mockResolvedValue(produto());
});

afterEach(() => client?.clear());

describe('ProdutoScreen', () => {
  it('produto com dados renderiza título, descrição e a galeria (2 fotos)', async () => {
    const { findByText, getByText, getByTestId } = renderScreen();

    expect(await findByText('Adesivo Aranha G Preta')).toBeTruthy();
    expect(getByText('Descrição')).toBeTruthy();
    expect(getByText('Adesivo refletivo de alta durabilidade.')).toBeTruthy();
    // 2 fotos → carousel visível (uma thumb por foto).
    expect(getByTestId('thumb-0')).toBeTruthy();
    expect(getByTestId('thumb-1')).toBeTruthy();
  });

  it('galeria com uma única imagem não renderiza o carousel', async () => {
    mockGetProductDetail.mockResolvedValue(produto({ fotos: [{ id: 1, url: 'https://img/1.png' }] }));
    const { findByText, queryByTestId } = renderScreen();

    await findByText('Adesivo Aranha G Preta');
    expect(queryByTestId('thumb-0')).toBeNull();
  });

  // #111: tocar na foto não abria nada.
  it('tocar na foto abre as fotos em tela cheia na foto ativa, e o botão fecha', async () => {
    const { findByText, getByTestId, getByText, getByLabelText, queryByTestId } = renderScreen();
    await findByText('Adesivo Aranha G Preta');

    fireEvent.press(getByTestId('thumb-1'));
    const foto = getByLabelText('Ampliar foto de Adesivo Aranha G Preta');
    expect(foto.props.accessibilityRole).toBe('button');
    fireEvent.press(foto);

    expect(getByTestId('foto-viewer').props.initialScrollIndex).toBe(1);
    expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('light'); // fundo preto (#108)
    expect(getByText('2 / 2')).toBeTruthy();

    fireEvent.press(getByLabelText('Fechar fotos'));
    expect(queryByTestId('foto-viewer')).toBeNull();
    expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('dark');
  });

  it('produto sem descrição omite a seção Descrição', async () => {
    mockGetProductDetail.mockResolvedValue(produto({ description: null }));
    const { findByText, queryByText } = renderScreen();

    await findByText('Adesivo Aranha G Preta');
    expect(queryByText('Descrição')).toBeNull();
  });

  it('produto sem categoria não renderiza o chip de tag', async () => {
    mockGetProductDetail.mockResolvedValue(produto({ categoria: undefined }));
    const { findByText, queryByText } = renderScreen();

    await findByText('Adesivo Aranha G Preta');
    expect(queryByText('Adesivos diversos')).toBeNull();
  });

  it('tocar em favoritar alterna o favorito do convidado (buffer local)', async () => {
    const { findByTestId, getByTestId, findByText } = renderScreen();

    await findByTestId('fav-toggle');
    // Convidado começa com o buffer vazio → 764 não favoritado.
    expect(getByTestId('fav-probe').props.children).toBe('no');

    // pressOut com on=false ATIVA o favorito (grava no buffer do convidado).
    fireEvent(getByTestId('fav-toggle'), 'pressOut');
    // setQueryData do React Query propaga p/ a sonda de forma assíncrona.
    await findByText('yes');
    expect(getByTestId('fav-probe').props.children).toBe('yes');
  });

  it('tocar em Adicionar fica na tela com o aviso; "Ver carrinho" volta às abas que já existem (não empilha outras)', async () => {
    const { findByTestId, findByText, getByText } = renderScreen();

    fireEvent.press(await findByTestId('produto-adicionar'));
    expect(await findByText('✓ Adicionado ao carrinho')).toBeTruthy();
    expect(mockRouter.push).not.toHaveBeenCalled();

    fireEvent.press(getByText('Ver carrinho'));
    expect(mockRouter.dismissTo).toHaveBeenCalledWith('/(tabs)/carrinho');
  });

  it('pacote selecionado: o botão mostra o total, preço × quantidade; unidade fica só "Adicionar"', async () => {
    const { findByTestId, getByTestId, getByText } = renderScreen();

    // Pré-seleção: o pacote de 10 (R$ 2,49 cada contra R$ 2,90).
    expect(await findByTestId('produto-adicionar')).toHaveTextContent('Adicionar\u00a0· R$\u00a024,90');
    fireEvent.press(getByTestId('qty-plus'));
    expect(getByTestId('produto-adicionar')).toHaveTextContent('Adicionar\u00a0· R$\u00a049,80');

    // Botão estreito (celular pequeno): 2 linhas, sem o "·" pendurado no fim da 1ª.
    fireEvent(getByTestId('produto-adicionar').parent!, 'layout', { nativeEvent: { layout: { width: 150, height: 48, x: 0, y: 0 } } });
    expect(getByTestId('produto-adicionar')).toHaveTextContent('Adicionar\nR$\u00a049,80');

    fireEvent.press(getByText('Unidade'));
    expect(getByTestId('produto-adicionar')).toHaveTextContent(/^Adicionar$/);
    expect(getByText('Adicionar')).toBeTruthy();
  });

  it('variante única: sem grade, a cor aparece como informação e o "Adicionar" é o comum', async () => {
    mockGetProductDetail.mockResolvedValue(produto({ variantes: [{ versao: null, cor: { nome: 'Preto', hex: '#111111' } }], variacoes: null }));
    const { findByTestId, queryByTestId, getByTestId } = renderScreen();

    expect(await findByTestId('variante-unica')).toHaveTextContent('Cor: Preto');
    expect(queryByTestId('variacao-grid')).toBeNull();
    fireEvent.press(getByTestId('produto-adicionar'));
    expect(mockRouter.push).not.toHaveBeenCalled();
  });

  it('duas variantes ou mais: segue a grade de quantidade por opção', async () => {
    mockGetProductDetail.mockResolvedValue(
      produto({
        variantes: [
          { versao: null, cor: { nome: 'Preto', hex: '#111111' } },
          { versao: null, cor: { nome: 'Branco', hex: '#ffffff' } },
        ],
        variacoes: null,
      }),
    );
    const { findByTestId, queryByTestId } = renderScreen();

    expect(await findByTestId('variacao-grid')).toBeTruthy();
    expect(queryByTestId('variante-unica')).toBeNull();
  });

  it('produto exclusivo renderiza a tag "Exclusivo"', async () => {
    mockGetProductDetail.mockResolvedValue(produto({ exclusivo: true }));
    const { findByText } = renderScreen();

    expect(await findByText('Exclusivo')).toBeTruthy();
  });

  it('produto sem exclusividade não renderiza a tag "Exclusivo"', async () => {
    const { findByText, queryByText } = renderScreen();

    await findByText('Adesivo Aranha G Preta');
    expect(queryByText('Exclusivo')).toBeNull();
  });

  it('id inválido renderiza o estado "Produto não encontrado" com saída para o catálogo', () => {
    setRouteId('abc');
    const { getByText } = renderScreen();

    expect(getByText('Produto não encontrado')).toBeTruthy();
    expect(mockGetProductDetail).not.toHaveBeenCalled();

    fireEvent.press(getByText('Ver catálogo'));
    expect(router.dismissTo).toHaveBeenCalledWith('/(tabs)');
  });
});
