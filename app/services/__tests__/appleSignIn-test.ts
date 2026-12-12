import * as AppleAuthentication from 'expo-apple-authentication';
import { Platform } from 'react-native';

import { appleDisponivel, obterCredencialApple } from '@/services/appleSignIn';

// A lib nativa está mockada no jest-setup; aqui controlamos `signInAsync`/`isAvailableAsync`.
const signInAsync = AppleAuthentication.signInAsync as jest.Mock;
const isAvailableAsync = AppleAuthentication.isAvailableAsync as jest.Mock;

beforeEach(() => {
  signInAsync.mockReset();
  isAvailableAsync.mockReset().mockResolvedValue(true);
});

describe('appleDisponivel', () => {
  it('iOS com suporte: true', async () => {
    jest.replaceProperty(Platform, 'OS', 'ios');
    await expect(appleDisponivel()).resolves.toBe(true);
  });

  it('Android nem pergunta à lib: false', async () => {
    jest.replaceProperty(Platform, 'OS', 'android');
    await expect(appleDisponivel()).resolves.toBe(false);
    expect(isAvailableAsync).not.toHaveBeenCalled();
  });

  it('erro da lib vira false (sem botão)', async () => {
    jest.replaceProperty(Platform, 'OS', 'ios');
    isAvailableAsync.mockRejectedValue(new Error('x'));
    await expect(appleDisponivel()).resolves.toBe(false);
  });
});

describe('obterCredencialApple', () => {
  it('devolve identityToken e authorizationCode, pedindo só o e-mail', async () => {
    signInAsync.mockResolvedValue({ identityToken: 'jwt', authorizationCode: 'code' });

    await expect(obterCredencialApple()).resolves.toEqual({ idToken: 'jwt', authorizationCode: 'code' });
    expect(signInAsync).toHaveBeenCalledWith({
      requestedScopes: [AppleAuthentication.AppleAuthenticationScope.EMAIL],
    });
  });

  it('cancelado devolve null', async () => {
    signInAsync.mockRejectedValue({ code: 'ERR_REQUEST_CANCELED' });
    await expect(obterCredencialApple()).resolves.toBeNull();
  });

  it('sem identityToken ou erro nativo propaga', async () => {
    signInAsync.mockResolvedValueOnce({ identityToken: null, authorizationCode: null });
    await expect(obterCredencialApple()).rejects.toThrow('identityToken');

    signInAsync.mockRejectedValueOnce({ code: 'ERR_REQUEST_FAILED' });
    await expect(obterCredencialApple()).rejects.toEqual({ code: 'ERR_REQUEST_FAILED' });
  });
});
