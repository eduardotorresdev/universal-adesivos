import { api, rawApi } from '@/services/api';
import { clearSession, getAccessToken, setSession } from '@/lib/session';
import { ApiMessageResponse } from '@/types/api';
import {
  AtualizarSenhaInput,
  ClienteSession,
  ClienteSessionResponse,
  ConfirmacaoPendenteResponse,
  LoginInput,
  LoginSocialInput,
  LoginSocialResult,
  RecuperarSenhaInput,
} from '@/types/auth';

function normalizeSession(response: ClienteSessionResponse): ClienteSession {
  return {
    user: response.user,
    token: response.token,
    refreshToken: response.refresh_token,
  };
}

export async function loginCliente(input: LoginInput) {
  const response = await rawApi.post<ClienteSessionResponse>('/api/clientes/sessoes', {
    ...input,
    lembrar_senha: input.lembrar_senha ?? true,
  });

  const session = normalizeSession(response.data);
  await setSession(session);

  return session;
}

/**
 * Login social (ADR 0005): mesma sessão do e-mail/senha. No 1º uso a API responde
 * 202 e manda o link de confirmação ao e-mail do Cliente (ADR 0004).
 */
export async function loginClienteSocial(input: LoginSocialInput): Promise<LoginSocialResult> {
  const response = await rawApi.post<ClienteSessionResponse | ConfirmacaoPendenteResponse>(
    '/api/clientes/sessoes',
    input,
  );

  if ('confirmacao_pendente' in response.data) {
    return { status: 'confirmacao_pendente', message: response.data.message };
  }

  const session = normalizeSession(response.data);
  await setSession(session);

  return { status: 'sessao', session };
}

export async function logoutCliente() {
  try {
    // Só chama o backend se houver sessão de fato — um visitante (sem token) não
    // tem o que revogar, então evitamos um DELETE inútil.
    if (await getAccessToken()) {
      await api.delete('/api/clientes/sessoes');
    }
  } finally {
    await clearSession();
  }
}

/** "Esqueci a senha" do Cliente: o e-mail traz o link da página web do site (`/recuperar-conta`). */
export async function recuperarSenha(input: RecuperarSenhaInput) {
  const response = await rawApi.post<ApiMessageResponse>('/api/clientes/senhas/recuperacoes', input);
  return response.data;
}

export async function atualizarSenha(input: AtualizarSenhaInput) {
  const response = await rawApi.patch<ApiMessageResponse>('/api/usuarios/senhas', input);
  return response.data;
}
