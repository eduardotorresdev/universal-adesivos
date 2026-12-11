import { GoogleSignin } from '@react-native-google-signin/google-signin';

import { obterIdTokenGoogle } from '@/services/googleSignIn';

// A lib nativa está mockada no jest-setup; aqui controlamos o `signIn`.
const signIn = GoogleSignin.signIn as jest.Mock;
const signOut = GoogleSignin.signOut as jest.Mock;

beforeEach(() => {
  signIn.mockReset();
  signOut.mockClear();
});

describe('obterIdTokenGoogle', () => {
  it('devolve o ID token e sai da sessão do Google', async () => {
    signIn.mockResolvedValue({ type: 'success', data: { idToken: 'jwt' } });

    await expect(obterIdTokenGoogle()).resolves.toBe('jwt');
    expect(GoogleSignin.configure).toHaveBeenCalledWith(
      expect.objectContaining({ webClientId: expect.any(String) }),
    );
    expect(signOut).toHaveBeenCalled();
  });

  it('cancelado (resposta ou código) devolve null', async () => {
    signIn.mockResolvedValueOnce({ type: 'cancelled', data: null });
    await expect(obterIdTokenGoogle()).resolves.toBeNull();

    signIn.mockRejectedValueOnce({ code: 'SIGN_IN_CANCELLED' });
    await expect(obterIdTokenGoogle()).resolves.toBeNull();
  });

  it('sem idToken ou erro nativo propaga', async () => {
    signIn.mockResolvedValueOnce({ type: 'success', data: { idToken: null } });
    await expect(obterIdTokenGoogle()).rejects.toThrow('ID token');

    signIn.mockRejectedValueOnce({ code: 'DEVELOPER_ERROR' });
    await expect(obterIdTokenGoogle()).rejects.toEqual({ code: 'DEVELOPER_ERROR' });
  });
});
