import { useState } from 'react';

import { goBack } from '@/lib/navigation';
import { useAuth } from '@/providers/AuthProvider';

import { extractApiError } from './apiError';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const SENHA_MIN = 8;

type FieldErrors = {
  email?: string;
  senha?: string;
};

/**
 * Logic da tela de login: estado dos campos, validação e submit via `useAuth().login`.
 * Mantém o presenter (`app/login.tsx`) só renderizando.
 */
export function useLoginForm() {
  const { login } = useAuth();

  const [email, setEmail] = useState('');
  const [senha, setSenha] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  function validate(): FieldErrors {
    const next: FieldErrors = {};
    if (!email.trim()) {
      next.email = 'Informe seu e-mail.';
    } else if (!EMAIL_RE.test(email.trim())) {
      next.email = 'E-mail inválido.';
    }
    if (!senha) {
      next.senha = 'Informe sua senha.';
    } else if (senha.length < SENHA_MIN) {
      next.senha = `A senha deve ter ao menos ${SENHA_MIN} caracteres.`;
    }
    return next;
  }

  async function submit() {
    if (isSubmitting) return;

    setError(null);
    const errors = validate();
    setFieldErrors(errors);
    if (Object.keys(errors).length > 0) return;

    setIsSubmitting(true);
    try {
      await login({ email: email.trim(), senha });
      // Volta para onde o login foi aberto (Pedidos, avatar…); sem histórico, catálogo.
      goBack('/(tabs)');
    } catch (e) {
      setError(extractApiError(e, 'Não foi possível entrar. Tente novamente.'));
    } finally {
      setIsSubmitting(false);
    }
  }

  return {
    email,
    senha,
    setEmail: (v: string) => {
      setEmail(v);
      if (fieldErrors.email) setFieldErrors((p) => ({ ...p, email: undefined }));
    },
    setSenha: (v: string) => {
      setSenha(v);
      if (fieldErrors.senha) setFieldErrors((p) => ({ ...p, senha: undefined }));
    },
    submit,
    isSubmitting,
    error,
    fieldErrors,
  };
}
