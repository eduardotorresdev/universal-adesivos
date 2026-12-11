import { useState } from 'react';

import { goBack } from '@/lib/navigation';
import { useAuth } from '@/providers/AuthProvider';
import { obterIdTokenGoogle } from '@/services/googleSignIn';

import { extractApiError } from './apiError';

/**
 * Logic do "Continuar com Google": sign-in nativo → ID token → sessão na API.
 * Com Conta social já criada, entra; no 1º uso a API manda o link de confirmação
 * ao e-mail do Cliente e devolvemos a mensagem como `info` (ADR 0004).
 */
export function useGoogleLogin() {
  const { loginSocial } = useAuth();

  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);

  async function entrar() {
    if (isLoading) return;

    setError(null);
    setInfo(null);
    setIsLoading(true);
    try {
      const idToken = await obterIdTokenGoogle();
      if (!idToken) return; // cancelou o seletor de conta

      const result = await loginSocial({ provedor: 'google', id_token: idToken });
      if (result.status === 'confirmacao_pendente') {
        setInfo(result.message);
        return;
      }
      // Volta para onde o login foi aberto (Pedidos, avatar…); sem histórico, catálogo.
      goBack('/(tabs)');
    } catch (e) {
      setError(extractApiError(e, 'Não foi possível entrar com o Google. Tente novamente.'));
    } finally {
      setIsLoading(false);
    }
  }

  return { entrar, isLoading, error, info };
}
