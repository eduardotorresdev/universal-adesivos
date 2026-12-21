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

/** 202 do login social com e-mail sem Cliente: o app abre o cadastro da loja e reenvia o mesmo token. */
export type CadastroNecessarioResponse = {
  message: string;
  code: 'cadastro_necessario';
  email: string;
  nome: string;
};

export type LoginSocialResult =
  | { status: 'sessao'; session: ClienteSession }
  | { status: 'confirmacao_pendente'; message: string }
  | { status: 'cadastro_necessario'; email: string; nome: string };

/** POST /api/cadastros (cadastro com aprovação). Pelo login social vai o token no lugar da senha. */
export type CadastroInput = {
  nome_loja: string;
  cpf_cnpj: string;
  nome: string;
  whatsapp: string;
  cidade_id: number;
  email: string;
  senha?: string;
} & Partial<LoginSocialInput>;
