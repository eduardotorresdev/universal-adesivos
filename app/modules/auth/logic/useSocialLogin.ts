import { useState } from 'react';
import { router } from 'expo-router';

import { goBack } from '@/lib/navigation';
import { useAuth } from '@/providers/AuthProvider';
import type { LoginSocialInput } from '@/types/auth';

import { extractApiError } from './apiError';
import { guardarIdentidadeSocial } from './identidadeSocial';

/**
 * Logic comum do login social: credencial nativa → sessão na API. Com Conta social já
 * criada, entra; no 1º uso a API manda o link de confirmação ao e-mail do Cliente e
 * devolvemos a mensagem como `info` (ADR 0004).
 */
export function useSocialLogin(
  obterCredencial: () => Promise<LoginSocialInput | null>,
  erroPadrao: string,
) {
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
      const input = await obterCredencial();
      if (!input) return; // cancelou a folha/seletor nativo

      const result = await loginSocial(input);
      if (result.status === 'confirmacao_pendente') {
        setInfo(result.message);
        return;
      }
      if (result.status === 'cadastro_necessario') {
        // E-mail sem Cliente: completa o cadastro da loja com a mesma credencial (sem senha).
        guardarIdentidadeSocial({ ...input, email: result.email, nome: result.nome });
        router.push('/cadastro');
        return;
      }
      // Volta para onde o login foi aberto (Pedidos, avatar…); sem histórico, catálogo.
      goBack('/(tabs)');
    } catch (e) {
      setError(extractApiError(e, erroPadrao));
    } finally {
      setIsLoading(false);
    }
  }

  return { entrar, isLoading, error, info };
}
