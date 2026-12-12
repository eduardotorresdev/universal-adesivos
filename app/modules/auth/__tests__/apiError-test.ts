import { extractApiError } from '../logic/apiError';

const FALLBACK = 'Não foi possível entrar. Tente novamente.';

describe('extractApiError', () => {
  it('4xx com message: mostra a mensagem da API', () => {
    expect(extractApiError({ response: { status: 422, data: { message: 'E-mail inválido' } } }, FALLBACK)).toBe('E-mail inválido');
    expect(extractApiError({ response: { status: 429, data: { message: 'Muitas tentativas.' } } }, FALLBACK)).toBe('Muitas tentativas.');
  });

  it('falha de rede (axios "Network Error", sem response): fallback', () => {
    const erroDeRede = Object.assign(new Error('Network Error'), { isAxiosError: true });
    expect(extractApiError(erroDeRede, FALLBACK)).toBe(FALLBACK);
  });

  it('5xx: fallback mesmo com message (texto cru do servidor)', () => {
    const erro = Object.assign(new Error('Request failed with status code 500'), {
      response: { status: 500, data: { message: 'SQLSTATE[42S22]: Column not found' } },
    });
    expect(extractApiError(erro, FALLBACK)).toBe(FALLBACK);
  });

  it('4xx sem message e erro de SDK: fallback', () => {
    expect(extractApiError({ response: { status: 404, data: {} } }, FALLBACK)).toBe(FALLBACK);
    expect(extractApiError(new Error('DEVELOPER_ERROR'), FALLBACK)).toBe(FALLBACK);
  });
});
