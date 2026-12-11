/**
 * Estado + submit da confirmação "Excluir conta". Só libera o botão com a palavra
 * de confirmação digitada; no sucesso a sessão local já foi encerrada pelo
 * `AuthProvider` e levamos ao login com o aviso de conta excluída.
 */
import { useCallback, useState } from 'react';
import { router } from 'expo-router';

import { useAuth } from '@/providers/AuthProvider';
import { isConfirmacaoExclusaoValida } from './excluirContaForm';

const ERRO_GENERICO = 'Não foi possível excluir sua conta. Tente novamente.';

export function useExcluirContaForm() {
  const { excluirConta } = useAuth();

  const [confirmacao, setConfirmacaoState] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const podeExcluir = isConfirmacaoExclusaoValida(confirmacao);

  const setConfirmacao = useCallback((texto: string) => {
    setConfirmacaoState(texto);
    setError(null);
  }, []);

  const reset = useCallback(() => {
    setConfirmacaoState('');
    setError(null);
  }, []);

  const submit = useCallback(async () => {
    if (isSubmitting || !podeExcluir) return;

    setError(null);
    setIsSubmitting(true);
    try {
      await excluirConta();
    } catch {
      setError(ERRO_GENERICO);
      setIsSubmitting(false);
      return;
    }
    router.replace('/login?variant=excluida');
  }, [isSubmitting, podeExcluir, excluirConta]);

  return { confirmacao, setConfirmacao, podeExcluir, submit, reset, error, isSubmitting };
}
