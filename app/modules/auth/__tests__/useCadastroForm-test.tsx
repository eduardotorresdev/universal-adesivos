import { act, renderHook } from '@testing-library/react-native';

import { errosDaApi, useCadastroForm, validarCadastro } from '@/modules/auth';
import { guardarIdentidadeSocial } from '@/modules/auth/logic/identidadeSocial';

const mockCadastrar = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ cadastrar: mockCadastrar }),
}));

const mockReplace = jest.fn();
jest.mock('expo-router', () => ({
  router: { replace: (...args: unknown[]) => mockReplace(...args) },
}));

const preenchido = {
  nome_loja: 'Moto Peças Horizonte',
  cpf_cnpj: '11.222.333/0001-81',
  nome: 'Nina Souza',
  whatsapp: '(99) 90000-0000',
  estado_id: 1,
  cidade_id: 10,
  email: 'nina@example.test',
  senha: 'segredo1',
};

function erro422(errors: Record<string, string[]>) {
  return Object.assign(new Error('422'), { response: { status: 422, data: { message: 'x', errors } } });
}

async function preencher(form: { current: ReturnType<typeof useCadastroForm> }, sem: string[] = []) {
  await act(async () => {
    for (const [k, v] of Object.entries(preenchido)) {
      if (!sem.includes(k)) form.current.setCampo(k as keyof typeof preenchido, v as never);
    }
  });
}

beforeEach(() => {
  mockCadastrar.mockReset();
  mockReplace.mockReset();
  guardarIdentidadeSocial(null);
});

describe('validarCadastro', () => {
  it('aceita o formulário completo e aponta o que falta', () => {
    expect(validarCadastro(preenchido, false)).toEqual({});
    const e = validarCadastro({ ...preenchido, cpf_cnpj: '123', whatsapp: '9999', cidade_id: undefined, senha: '1' }, false);
    expect(Object.keys(e).sort()).toEqual(['cidade_id', 'cpf_cnpj', 'senha', 'whatsapp']);
  });

  it('pelo login social não pede e-mail nem senha (vêm do Google/Apple)', () => {
    expect(validarCadastro({ ...preenchido, email: '', senha: '' }, true)).toEqual({});
  });
});

it('errosDaApi: 1ª mensagem por campo só no 422', () => {
  expect(errosDaApi(erro422({ cpf_cnpj: ['CPF/CNPJ inválido.', 'outra'] }))).toEqual({ cpf_cnpj: 'CPF/CNPJ inválido.' });
  expect(errosDaApi({ response: { status: 500 } })).toBeNull();
});

it('envia com senha e abre a tela de enviado', async () => {
  mockCadastrar.mockResolvedValue(undefined);
  const { result } = renderHook(() => useCadastroForm());
  await preencher(result);
  await act(async () => result.current.enviar());

  const enviado = mockCadastrar.mock.calls[0][0];
  expect(enviado).toMatchObject({ nome_loja: 'Moto Peças Horizonte', cidade_id: 10, email: 'nina@example.test', senha: 'segredo1' });
  expect(enviado).not.toHaveProperty('estado_id');
  expect(enviado).not.toHaveProperty('id_token');
  expect(mockReplace).toHaveBeenCalledWith({ pathname: '/cadastro-enviado', params: { nome: 'Nina', email: 'nina@example.test' } });
});

it('vindo do login social: e-mail e nome preenchidos, manda o token no lugar da senha', async () => {
  guardarIdentidadeSocial({ provedor: 'apple', id_token: 'tok', authorization_code: 'code', email: 'nina@example.test', nome: 'Nina Souza' });
  mockCadastrar.mockResolvedValue(undefined);
  const { result } = renderHook(() => useCadastroForm());
  expect(result.current.campos.email).toBe('nina@example.test');
  expect(result.current.campos.nome).toBe('Nina Souza');

  await preencher(result, ['email', 'nome', 'senha']);
  await act(async () => result.current.enviar());

  const enviado = mockCadastrar.mock.calls[0][0];
  expect(enviado).toMatchObject({ provedor: 'apple', id_token: 'tok', authorization_code: 'code', email: 'nina@example.test' });
  expect(enviado).not.toHaveProperty('senha');
});

it('token vencido (422 em id_token): mostra a mensagem e pede para entrar de novo', async () => {
  guardarIdentidadeSocial({ provedor: 'apple', id_token: 'velho', email: 'nina@example.test', nome: 'Nina' });
  mockCadastrar.mockRejectedValue(erro422({ id_token: ['O login expirou. Entre de novo.'] }));
  const { result } = renderHook(() => useCadastroForm());
  await preencher(result, ['email', 'nome', 'senha']);
  await act(async () => result.current.enviar());

  expect(result.current.tokenVencido).toBe(true);
  expect(result.current.erro).toBe('O login expirou. Entre de novo.');
  expect(mockReplace).not.toHaveBeenCalled();
});

it('erro do servidor por campo (CPF/CNPJ) aparece no campo', async () => {
  mockCadastrar.mockRejectedValue(erro422({ cpf_cnpj: ['CPF/CNPJ inválido.'] }));
  const { result } = renderHook(() => useCadastroForm());
  await preencher(result);
  await act(async () => result.current.enviar());

  expect(result.current.erros.cpf_cnpj).toBe('CPF/CNPJ inválido.');
  expect(result.current.tokenVencido).toBe(false);
});
