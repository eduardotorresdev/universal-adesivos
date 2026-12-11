import { clearSession, getAccessToken } from '@/lib/session';
import { api, rawApi } from '@/services/api';
import { ApiMessageResponse, ApiResourceResponse } from '@/types/api';
import {
  AlterarSenhaClienteInput,
  ClienteProfile,
  UpdateClienteProfileInput,
} from '@/types/customer';

export async function getClienteMe() {
  const response = await api.get<ApiResourceResponse<ClienteProfile>>('/api/perfis');
  return response.data.data;
}

export async function updateClienteMe(input: UpdateClienteProfileInput) {
  const response = await api.put<ApiMessageResponse & ApiResourceResponse<ClienteProfile>>(
    '/api/perfis',
    input,
  );

  return response.data.data;
}

/**
 * Troca a senha do Cliente logado (exige a senha atual). Usa `rawApi` + token
 * manual para **preservar** os `errors` do 422 (o interceptor do `api` os
 * colapsa em `message`), permitindo destacar o campo `senha_atual`.
 */
export async function alterarSenhaCliente(input: AlterarSenhaClienteInput) {
  const token = await getAccessToken();
  const response = await rawApi.put<ApiMessageResponse>('/api/perfis/senhas', input, {
    headers: token ? { Authorization: `Bearer ${token}` } : undefined,
  });

  return response.data;
}

/**
 * Exclui a conta do Cliente logado (`DELETE /api/perfis`, issue #167). A API apaga os
 * dados pessoais e revoga **todas** as sessões; por isso aqui só limpamos a sessão
 * local, sem o `DELETE /api/clientes/sessoes` do logout (o token já não vale).
 * Se a chamada falhar mas a sessão local já tiver sido invalidada, a conta é dada
 * como excluída (ver o `catch`).
 */
export async function excluirConta(): Promise<ApiMessageResponse> {
  try {
    const response = await api.delete<ApiMessageResponse>('/api/perfis');
    await clearSession();
    return response.data;
  } catch (error) {
    // Resposta perdida (timeout, rede) depois de a API já ter excluído: na nova tentativa
    // o token revogado dá 401, o refresh também falha e o interceptor apaga a sessão.
    // Sem sessão não há conta a excluir — tratamos como excluída para o app sair do
    // estado logado em vez de repetir o erro para sempre.
    if ((await getAccessToken()) === null) {
      return { message: 'Conta excluída com sucesso' };
    }
    throw error;
  }
}
