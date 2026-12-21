import { useAuth } from '@/providers/AuthProvider';
import { ClienteProfile } from '@/types/customer';
import { formatCpfCnpj } from '@/lib/documento';
import { maskTelefone } from '@/lib/telefone';

export type ContaRow = { label: string; value: string };
export type ContaSection = { title: string; rows: ContaRow[] };

export type ContaProfile =
  | { guest: true }
  | {
      guest: false;
      identidade: { nome: string; badge: string; email: string };
      sections: ContaSection[];
    };

const PESSOA_JURIDICA = 2;

function push(rows: ContaRow[], label: string, value: string | null | undefined) {
  const v = value?.toString().trim();
  if (v) rows.push({ label, value: v });
}

/** Monta identidade + seções da Conta a partir do Cliente logado. Pura/testável. */
export function buildContaProfile(cliente: ClienteProfile): Extract<ContaProfile, { guest: false }> {
  const dados = cliente.dados;
  const endereco = cliente.endereco;
  const pj = dados?.tipo_pessoa === PESSOA_JURIDICA;

  const cadastrais: ContaRow[] = [];
  push(cadastrais, pj ? 'CNPJ' : 'CPF', dados?.cpf_cnpj ? formatCpfCnpj(dados.cpf_cnpj) : null);
  push(cadastrais, pj ? 'Inscrição Estadual' : 'RG', dados?.rg_ie);
  push(cadastrais, 'Pessoa de contato', dados?.contato);

  const contato: ContaRow[] = [];
  push(contato, 'Telefone', dados?.telefone ? maskTelefone(dados.telefone) : null);
  push(contato, 'WhatsApp', dados?.whatsapp ? maskTelefone(dados.whatsapp) : null);

  const enderecoRows: ContaRow[] = [];
  if (endereco) {
    push(enderecoRows, 'CEP', endereco.cep);
    const logradouro = [endereco.logradouro, endereco.numero].filter(Boolean).join(', ');
    push(enderecoRows, 'Endereço', logradouro);
    push(enderecoRows, 'Complemento', endereco.complemento);
    push(enderecoRows, 'Bairro', endereco.bairro);
    const cidade = endereco.cidade;
    const cidadeLabel = cidade
      ? [cidade.nome, cidade.estado?.uf].filter(Boolean).join(' · ')
      : null;
    push(enderecoRows, 'Cidade', cidadeLabel);
  }

  const acesso: ContaRow[] = [
    { label: 'E-mail', value: cliente.email },
    // Cadastro pelo login social não tem senha (a troca exige a atual): cria pela recuperação.
    { label: 'Senha', value: cliente.tem_senha === false ? 'Não criada' : '••••••••' },
  ];

  const sections: ContaSection[] = [
    { title: 'Dados cadastrais', rows: cadastrais },
    { title: 'Contato', rows: contato },
    { title: 'Endereço', rows: enderecoRows },
    { title: 'Acesso', rows: acesso },
  ].filter((s) => s.rows.length > 0);

  return {
    guest: false,
    identidade: {
      nome: cliente.nome,
      badge: pj ? 'Pessoa Jurídica' : 'Pessoa Física',
      email: cliente.email,
    },
    sections,
  };
}

/** Logic da tela Minha Conta: identidade real do Cliente logado (ou guest). */
export function useContaProfile(): ContaProfile {
  const { cliente, isAuthenticated } = useAuth();

  if (!isAuthenticated || !cliente) {
    return { guest: true };
  }

  return buildContaProfile(cliente);
}
