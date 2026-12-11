import {
  GoogleSignin,
  isErrorWithCode,
  isSuccessResponse,
  statusCodes,
} from '@react-native-google-signin/google-signin';

import { GOOGLE_IOS_CLIENT_ID, GOOGLE_WEB_CLIENT_ID } from '@/lib/googleConfig';

let configurado = false;

function configurar() {
  if (configurado) return;
  GoogleSignin.configure({ webClientId: GOOGLE_WEB_CLIENT_ID, iosClientId: GOOGLE_IOS_CLIENT_ID });
  configurado = true;
}

/**
 * Abre o seletor de conta do Google (nativo) e devolve o ID token, ou `null` se o
 * usuário cancelou. O token é efêmero: vai direto para a API e não é guardado.
 */
export async function obterIdTokenGoogle(): Promise<string | null> {
  configurar();
  await GoogleSignin.hasPlayServices({ showPlayServicesUpdateDialog: true });

  try {
    const response = await GoogleSignin.signIn();
    if (!isSuccessResponse(response)) return null;
    if (!response.data.idToken) throw new Error('O Google não devolveu o ID token.');
    return response.data.idToken;
  } catch (e) {
    if (
      isErrorWithCode(e) &&
      (e.code === statusCodes.SIGN_IN_CANCELLED || e.code === statusCodes.IN_PROGRESS)
    ) {
      return null;
    }
    throw e;
  } finally {
    // A sessão do app é a do Sanctum; não mantemos a do Google. Sair aqui faz o
    // seletor de conta aparecer de novo no próximo toque.
    await GoogleSignin.signOut().catch(() => undefined);
  }
}
