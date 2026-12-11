/**
 * Regra pura do builder do payload de registro do device token. Sem render,
 * sem mocks — só a transformação (token, plataforma) → payload | null.
 */
import { buildRegistrationPayload } from '@/modules/notifications/logic/buildRegistrationPayload';

describe('buildRegistrationPayload', () => {
  it('monta o payload para ios', () => {
    expect(buildRegistrationPayload('ExponentPushToken[abc]', 'ios')).toEqual({
      token: 'ExponentPushToken[abc]',
      plataforma: 'ios',
    });
  });

  it('monta o payload para android', () => {
    expect(buildRegistrationPayload('ExponentPushToken[xyz]', 'android')).toEqual({
      token: 'ExponentPushToken[xyz]',
      plataforma: 'android',
    });
  });

  it('apara espaços do token', () => {
    expect(buildRegistrationPayload('  tok  ', 'ios')).toEqual({
      token: 'tok',
      plataforma: 'ios',
    });
  });

  it('devolve null quando o token é nulo, indefinido ou vazio', () => {
    expect(buildRegistrationPayload(null, 'ios')).toBeNull();
    expect(buildRegistrationPayload(undefined, 'ios')).toBeNull();
    expect(buildRegistrationPayload('', 'ios')).toBeNull();
    expect(buildRegistrationPayload('   ', 'ios')).toBeNull();
  });

  it('devolve null para plataforma não suportada (ex.: web)', () => {
    expect(buildRegistrationPayload('tok', 'web')).toBeNull();
    expect(buildRegistrationPayload('tok', 'windows')).toBeNull();
  });
});
