import { obterIdTokenGoogle } from '@/services/googleSignIn';

import { useSocialLogin } from './useSocialLogin';

async function credencialGoogle() {
  const idToken = await obterIdTokenGoogle();
  return idToken ? { provedor: 'google' as const, id_token: idToken } : null;
}

/** Logic do "Continuar com Google": sign-in nativo → ID token → sessão na API. */
export function useGoogleLogin() {
  return useSocialLogin(credencialGoogle, 'Não foi possível entrar com o Google. Tente novamente.');
}
