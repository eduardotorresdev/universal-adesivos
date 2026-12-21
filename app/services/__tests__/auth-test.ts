import { loginClienteSocial, logoutCliente } from '@/services/auth';

// `logoutCliente` toca duas fronteiras: o cliente HTTP autenticado (`api.delete`)
// e a sessão local (`getAccessToken`/`clearSession`). Mockamos as duas.
const mockDelete = jest.fn();
const mockPost = jest.fn();
jest.mock('@/services/api', () => ({
  api: { delete: (...args: unknown[]) => mockDelete(...args) },
  rawApi: { post: (...args: unknown[]) => mockPost(...args), patch: jest.fn() },
}));

const mockGetAccessToken = jest.fn();
const mockClearSession = jest.fn();
jest.mock('@/lib/session', () => ({
  getAccessToken: () => mockGetAccessToken(),
  clearSession: () => mockClearSession(),
  setSession: (...args: unknown[]) => mockSetSession(...args),
}));
const mockSetSession = jest.fn();

beforeEach(() => {
  mockDelete.mockReset().mockResolvedValue({ data: {} });
  mockGetAccessToken.mockReset();
  mockClearSession.mockReset().mockResolvedValue(undefined);
});

describe('logoutCliente', () => {
  it('com token: revoga a sessão no servidor e limpa a sessão local', async () => {
    mockGetAccessToken.mockResolvedValue('access-token-1');

    await logoutCliente();

    expect(mockDelete).toHaveBeenCalledWith('/api/clientes/sessoes');
    expect(mockClearSession).toHaveBeenCalledTimes(1);
  });

  it('sem token (guest): não chama o servidor, mas ainda limpa a sessão local', async () => {
    mockGetAccessToken.mockResolvedValue(null);

    await logoutCliente();

    expect(mockDelete).not.toHaveBeenCalled();
    expect(mockClearSession).toHaveBeenCalledTimes(1);
  });

  it('limpa a sessão local mesmo se o DELETE do servidor falhar (finally)', async () => {
    mockGetAccessToken.mockResolvedValue('access-token-1');
    mockDelete.mockRejectedValue(new Error('rede caiu'));

    await expect(logoutCliente()).rejects.toThrow('rede caiu');
    expect(mockClearSession).toHaveBeenCalledTimes(1);
  });
});

describe('loginClienteSocial', () => {
  beforeEach(() => {
    mockPost.mockReset();
    mockSetSession.mockReset().mockResolvedValue(undefined);
  });

  it('com Conta social: grava e devolve a sessão', async () => {
    const user = { id: 1, nome: 'Maria', nome_curto: 'Maria', email: 'maria@example.test' };
    mockPost.mockResolvedValue({ status: 200, data: { user, token: 't', refresh_token: 'r' } });

    const result = await loginClienteSocial({ provedor: 'google', id_token: 'jwt' });

    expect(mockPost).toHaveBeenCalledWith('/api/clientes/sessoes', { provedor: 'google', id_token: 'jwt' });
    expect(result).toEqual({ status: 'sessao', session: { user, token: 't', refreshToken: 'r' } });
    expect(mockSetSession).toHaveBeenCalledWith({ user, token: 't', refreshToken: 'r' });
  });

  it('1º uso (202): devolve a mensagem e não grava sessão', async () => {
    mockPost.mockResolvedValue({
      status: 202,
      data: { message: 'Se houver uma conta…', confirmacao_pendente: true },
    });

    const result = await loginClienteSocial({ provedor: 'google', id_token: 'jwt' });

    expect(result).toEqual({ status: 'confirmacao_pendente', message: 'Se houver uma conta…' });
    expect(mockSetSession).not.toHaveBeenCalled();
  });
  it('e-mail sem cadastro (202 com code e confirmacao_pendente, que o app antigo usa): abre o cadastro, sem sessão', async () => {
    mockPost.mockResolvedValue({
      status: 202,
      data: { message: 'Ainda não há cadastro…', code: 'cadastro_necessario', confirmacao_pendente: true, email: 'nina@example.test', nome: 'Nina' },
    });

    const result = await loginClienteSocial({ provedor: 'google', id_token: 'jwt' });

    expect(result).toEqual({ status: 'cadastro_necessario', email: 'nina@example.test', nome: 'Nina' });
    expect(mockSetSession).not.toHaveBeenCalled();
  });
});
