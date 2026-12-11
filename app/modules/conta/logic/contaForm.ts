/**
 * Lógica pura do formulário de edição da Conta (perfil + endereço + email).
 *
 * Espelha o `Site\ClienteRequest` do backend (full-object): `toUpdateInput`
 * sempre devolve TODOS os campos — vazios como `''`, nunca `undefined` — porque o
 * controller lê `$dados['whatsapp']` etc. direto e estoura em campo ausente.
 * Senha NÃO entra aqui (fluxo separado "Alterar senha" — ver useAlterarSenhaForm).
 */
import { ClienteProfile, UpdateClienteProfileInput } from '@/types/customer';
import { CepEndereco } from '@/types/location';
import { formatCpfCnpj } from '@/lib/documento';
import { maskTelefone } from '@/lib/telefone';

export const PESSOA_FISICA = 1;
export const PESSOA_JURIDICA = 2;

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export type ContaFormState = {
  tipo_pessoa: number;
  nome: string;
  email: string;
  cpf_cnpj: string;
  rg_ie: string;
  contato: string;
  telefone: string;
  whatsapp: string;
  cep: string;
  logradouro: string;
  numero: string;
  bairro: string;
  complemento: string;
  /** Derivado do endereço para alimentar o dropdown de cidade; não vai no payload. */
  estado_id?: number;
  cidade_id?: number;
};

export type ContaField =
  | 'nome'
  | 'email'
  | 'cpf_cnpj'
  | 'logradouro'
  | 'bairro'
  | 'cidade_id';

export type ContaFieldErrors = Partial<Record<ContaField, string>>;

const str = (v: string | number | null | undefined) => (v == null ? '' : String(v));

/** Estado inicial do form a partir do Cliente logado. Pura/testável. */
export function initContaForm(cliente: ClienteProfile): ContaFormState {
  const dados = cliente.dados;
  const endereco = cliente.endereco;

  return {
    tipo_pessoa: dados?.tipo_pessoa ?? PESSOA_FISICA,
    nome: str(cliente.nome),
    email: str(cliente.email),
    cpf_cnpj: formatCpfCnpj(str(dados?.cpf_cnpj)),
    rg_ie: str(dados?.rg_ie),
    contato: str(dados?.contato),
    telefone: maskTelefone(str(dados?.telefone)),
    whatsapp: maskTelefone(str(dados?.whatsapp)),
    cep: str(endereco?.cep),
    logradouro: str(endereco?.logradouro),
    numero: str(endereco?.numero),
    bairro: str(endereco?.bairro),
    complemento: str(endereco?.complemento),
    estado_id: endereco?.cidade?.estado?.id ?? endereco?.cidade?.estado_id,
    cidade_id: endereco?.cidade_id ?? endereco?.cidade?.id,
  };
}

/** Validação espelhando os `required` do `Site\ClienteRequest`. */
export function validateContaForm(state: ContaFormState): ContaFieldErrors {
  const errors: ContaFieldErrors = {};

  if (!state.nome.trim()) {
    errors.nome = 'Informe seu nome.';
  }
  if (!state.email.trim()) {
    errors.email = 'Informe seu e-mail.';
  } else if (!EMAIL_RE.test(state.email.trim())) {
    errors.email = 'E-mail inválido.';
  }
  if (!state.cpf_cnpj.trim()) {
    errors.cpf_cnpj = state.tipo_pessoa === PESSOA_JURIDICA ? 'Informe o CNPJ.' : 'Informe o CPF.';
  }
  if (!state.logradouro.trim()) {
    errors.logradouro = 'Informe o logradouro.';
  }
  if (!state.bairro.trim()) {
    errors.bairro = 'Informe o bairro.';
  }
  if (!state.cidade_id) {
    errors.cidade_id = 'Selecione a cidade.';
  }

  return errors;
}

export function isContaFormValid(state: ContaFormState): boolean {
  return Object.keys(validateContaForm(state)).length === 0;
}

/**
 * Mapeia o estado do form → payload completo do `PUT /api/perfis`.
 * TODOS os campos presentes (vazios como `''`) para não quebrar o controller
 * full-object. `cidade_id` numérico; senha nunca incluída.
 */
export function toUpdateInput(state: ContaFormState): UpdateClienteProfileInput {
  return {
    tipo_pessoa: state.tipo_pessoa,
    nome: state.nome.trim(),
    email: state.email.trim(),
    cpf_cnpj: state.cpf_cnpj,
    rg_ie: state.rg_ie,
    contato: state.contato,
    telefone: state.telefone,
    whatsapp: state.whatsapp,
    cep: state.cep,
    logradouro: state.logradouro,
    numero: state.numero,
    bairro: state.bairro,
    complemento: state.complemento,
    cidade_id: state.cidade_id ?? 0,
  };
}

/**
 * Autofill de CEP: preenche endereço a partir do resultado do ViaCEP e casa
 * estado/cidade. Campos seguem editáveis. `logradouro`/`bairro` só sobrescrevem
 * quando o CEP os traz (CEPs de cidade inteira vêm sem eles → mantém o manual).
 */
export function applyCepEndereco(state: ContaFormState, cep: CepEndereco): ContaFormState {
  return {
    ...state,
    logradouro: cep.logradouro?.trim() ? cep.logradouro : state.logradouro,
    bairro: cep.bairro?.trim() ? cep.bairro : state.bairro,
    complemento: cep.complemento?.trim() ? cep.complemento : state.complemento,
    estado_id: cep.estado_id ?? state.estado_id,
    cidade_id: cep.cidade_id ?? state.cidade_id,
  };
}

/** Troca de estado zera a cidade pendente (a lista de cidades vai recarregar). */
export function selectEstado(state: ContaFormState, estadoId: number): ContaFormState {
  if (state.estado_id === estadoId) return state;
  return { ...state, estado_id: estadoId, cidade_id: undefined };
}
