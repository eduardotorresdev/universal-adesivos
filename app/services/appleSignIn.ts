import * as AppleAuthentication from 'expo-apple-authentication';
import { Platform } from 'react-native';

/** Sign in with Apple só existe no iOS (diretriz 4.8 da App Store); no Android o botão some. */
export async function appleDisponivel(): Promise<boolean> {
  if (Platform.OS !== 'ios') return false;
  return AppleAuthentication.isAvailableAsync().catch(() => false);
}

export type CredencialApple = { idToken: string; authorizationCode: string | null };

/**
 * Abre a folha nativa da Apple e devolve o identityToken (validado na API pelo JWKS da
 * Apple) e o authorizationCode (a API troca por um refresh token, para revogar na
 * exclusão de conta), ou `null` se o usuário cancelou. Só pede o e-mail: é ele que casa
 * com o Cliente; o nome vem do cadastro (ADR 0004).
 */
export async function obterCredencialApple(): Promise<CredencialApple | null> {
  try {
    const credencial = await AppleAuthentication.signInAsync({
      requestedScopes: [AppleAuthentication.AppleAuthenticationScope.EMAIL],
    });
    if (!credencial.identityToken) throw new Error('A Apple não devolveu o identityToken.');
    return { idToken: credencial.identityToken, authorizationCode: credencial.authorizationCode };
  } catch (e) {
    if ((e as { code?: string } | null)?.code === 'ERR_REQUEST_CANCELED') return null;
    throw e;
  }
}
