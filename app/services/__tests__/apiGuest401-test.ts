import AsyncStorage from '@react-native-async-storage/async-storage';

import { api, rawApi } from '@/services/api';
import { getArvores } from '@/services/catalog';
import { readCartBuffer, writeCartBuffer } from '@/lib/cartStorage';
import { clearSession, setSession } from '@/lib/session';

declare const globalThis: { clearSecureStoreMock?: () => void };

const linha = {
  produto_id: 1,
  quantidade_produto_id: 10,
  quantidade: 2,
  title: 'Adesivo',
  label: 'Un',
  price: 9.9,
  embalagens: [],
};

const unauthorized = async (config: any) =>
  Promise.reject(Object.assign(new Error('401'), { config, response: { status: 401, data: {} } }));

beforeEach(async () => {
  await clearSession();
  await AsyncStorage.clear();
  globalThis.clearSecureStoreMock?.();
  api.defaults.adapter = unauthorized;
});

describe('401 e a sessão', () => {
  it('convidado (sem token): 401 em /categorias/arvores não apaga o carrinho nem tenta refresh', async () => {
    const refresh = jest.fn();
    rawApi.defaults.adapter = refresh;
    await writeCartBuffer([linha]);

    await expect(getArvores()).resolves.toBeNull();

    expect(refresh).not.toHaveBeenCalled();
    await expect(readCartBuffer()).resolves.toHaveLength(1);
  });

  it('com token: 401 continua tentando refresh e limpa a sessão se o refresh é recusado', async () => {
    await setSession({
      user: { id: 1, nome: 'C', nome_curto: 'C', email: 'c@example.test', dados: { tipo_pessoa: 1, cpf_cnpj: '1' }, endereco: { logradouro: 'R', bairro: 'B', cidade_id: 1 } },
      token: 'access',
      refreshToken: 'refresh',
    } as any);
    const refresh = jest.fn(async (config: any) =>
      Promise.reject(Object.assign(new Error('400'), { config, response: { status: 400, data: {} } })),
    );
    rawApi.defaults.adapter = refresh;
    await writeCartBuffer([linha]);

    await expect(api.get('/api/perfis')).rejects.toThrow();

    expect(refresh).toHaveBeenCalledTimes(1);
    await expect(readCartBuffer()).resolves.toEqual([]);
  });
});
