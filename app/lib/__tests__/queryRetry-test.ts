import { shouldRetryQuery } from '@/lib/queryRetry';

const http = (status: number) => ({ response: { status } });

describe('shouldRetryQuery', () => {
  it('não repete 4xx', () => {
    expect(shouldRetryQuery(0, http(404))).toBe(false);
    expect(shouldRetryQuery(0, http(401))).toBe(false);
  });

  it('repete uma vez falha de rede ou 5xx', () => {
    expect(shouldRetryQuery(0, new Error('Network Error'))).toBe(true);
    expect(shouldRetryQuery(0, http(503))).toBe(true);
    expect(shouldRetryQuery(1, http(503))).toBe(false);
  });
});
