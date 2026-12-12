import { useEffect, useState } from 'react';

import { appleDisponivel, obterCredencialApple } from '@/services/appleSignIn';

import { useSocialLogin } from './useSocialLogin';

async function credencialApple() {
  const c = await obterCredencialApple();
  if (!c) return null;
  return {
    provedor: 'apple' as const,
    id_token: c.idToken,
    ...(c.authorizationCode ? { authorization_code: c.authorizationCode } : {}),
  };
}

/** Logic do "Continuar com a Apple" (só iOS): `disponivel` decide se o botão aparece. */
export function useAppleLogin() {
  const [disponivel, setDisponivel] = useState(false);

  useEffect(() => {
    let ativo = true;
    appleDisponivel().then((ok) => ativo && setDisponivel(ok));
    return () => {
      ativo = false;
    };
  }, []);

  return { disponivel, ...useSocialLogin(credencialApple, 'Não foi possível entrar com a Apple. Tente novamente.') };
}
