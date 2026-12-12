import { ClienteProfile } from '@/types/customer';

export type LoginInput = {
  email: string;
  senha: string;
  lembrar_senha?: boolean;
};

export type RecuperarSenhaInput = {
  email: string;
};

export type AtualizarSenhaInput = {
  token: string;
  senha: string;
  senha_confirmation: string;
};

export type ClienteSession = {
  user: ClienteProfile;
  token: string;
  refreshToken: string;
};

export type ClienteSessionResponse = {
  user: ClienteProfile;
  token: string;
  refresh_token: string;
};

/** Login social (ADR 0005): o app manda o ID token do provedor. */
export type LoginSocialInput = {
  provedor: 'google' | 'apple';
  id_token: string;
  /** Só Apple: a API troca por um refresh token para revogar na exclusão de conta. */
  authorization_code?: string;
};

/** 202 do 1º login social: a Conta social só nasce depois de confirmar pelo e-mail (ADR 0004). */
export type ConfirmacaoPendenteResponse = {
  message: string;
  confirmacao_pendente: true;
};

export type LoginSocialResult =
  | { status: 'sessao'; session: ClienteSession }
  | { status: 'confirmacao_pendente'; message: string };
