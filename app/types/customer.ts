import { Cidade } from '@/types/location';

export type ClienteDados = {
  tipo_pessoa: number;
  cpf_cnpj: string;
  rg_ie?: string | null;
  contato?: string | null;
  telefone?: string | null;
  whatsapp?: string | null;
};

export type ClienteEndereco = {
  cep?: string | null;
  logradouro: string;
  bairro: string;
  numero?: string | null;
  complemento?: string | null;
  cidade_id: number;
  cidade?: Cidade | null;
};

export type ClienteProfile = {
  id: number;
  nome: string;
  nome_curto?: string;
  email: string;
  /** Cadastro pelo login social não tem senha: "Alterar senha" vira "Criar senha" (recuperação). */
  tem_senha?: boolean;
  /** Cadastro com aprovação: só `aprovado` vê preço quando a trava está ligada. */
  aprovacao?: 'pendente' | 'aprovado' | 'recusado';
  dados?: ClienteDados | null;
  endereco?: ClienteEndereco | null;
};

export type AlterarSenhaClienteInput = {
  senha_atual: string;
  senha: string;
  senha_confirmation: string;
};

export type UpdateClienteProfileInput = {
  tipo_pessoa: number;
  nome: string;
  email: string;
  senha?: string;
  senha_confirmation?: string;
  cpf_cnpj: string;
  rg_ie?: string;
  contato?: string;
  telefone?: string;
  whatsapp?: string;
  cep?: string;
  logradouro: string;
  numero?: string;
  bairro: string;
  complemento?: string;
  cidade_id: number;
};
