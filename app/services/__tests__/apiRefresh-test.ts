import { api, rawApi } from '@/services/api';

let mockSaved = 'access';
const mockClearSession = jest.fn();
jest.mock('@/lib/session', () => ({
  getAccessToken: async () => mockSaved,
  getRefreshToken: async () => 'refresh',
  setAccessToken: jest.fn(),
  clearSession: () => mockClearSession(),
}));

/** Request que sempre volta 401, forçando o interceptor a tentar o refresh. */
const unauthorized = async (config: any) =>
  Promise.reject(Object.assign(new Error('401'), { config, response: { status: 401, data: {} } }));

describe('refresh do access token', () => {
  beforeEach(() => {
    mockClearSession.mockReset();
    mockSaved = 'access';
    api.defaults.adapter = unauthorized;
  });

  it('queda de rede no refresh não desloga', async () => {
    rawApi.defaults.adapter = async () => Promise.reject(new Error('Network Error'));
    await expect(api.get('/api/perfis')).rejects.toThrow();
    expect(mockClearSession).not.toHaveBeenCalled();
  });

  it('refresh com 429 (throttle) não desloga', async () => {
    rawApi.defaults.adapter = async (config: any) =>
      Promise.reject(Object.assign(new Error('429'), { config, response: { status: 429, data: {} } }));
    await expect(api.get('/api/perfis')).rejects.toThrow();
    expect(mockClearSession).not.toHaveBeenCalled();
  });

  it('refresh recusado pelo servidor (4xx) desloga', async () => {
    rawApi.defaults.adapter = async (config: any) =>
      Promise.reject(Object.assign(new Error('400'), { config, response: { status: 400, data: {} } }));
    await expect(api.get('/api/perfis')).rejects.toThrow();
    expect(mockClearSession).toHaveBeenCalledTimes(1);
  });

  it('401 com token já trocado por outro refresh reenvia com o salvo, sem novo refresh', async () => {
    mockSaved = 'velho';
    const refresh = jest.fn();
    rawApi.defaults.adapter = refresh;
    const sent: string[] = [];
    api.defaults.adapter = async (config: any) => {
      sent.push(config.headers.Authorization);
      if (sent.length === 1) {
        mockSaved = 'novo'; // outro refresh concluiu enquanto esta request estava em voo
        return unauthorized(config);
      }
      return { data: {}, status: 200, statusText: 'OK', headers: {}, config };
    };
    await api.get('/api/perfis');
    expect(refresh).not.toHaveBeenCalled();
    expect(sent).toEqual(['Bearer velho', 'Bearer novo']);
  });
});
