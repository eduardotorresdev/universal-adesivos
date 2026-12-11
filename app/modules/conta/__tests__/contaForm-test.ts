import {
  applyCepEndereco,
  initContaForm,
  selectEstado,
  toUpdateInput,
  validateContaForm,
  type ContaFormState,
} from '@/modules/conta';
import { ClienteProfile } from '@/types/customer';
import { CepEndereco } from '@/types/location';

const cliente: ClienteProfile = {
  id: 1,
  nome: 'João da Silva',
  email: 'joao@example.test',
  dados: { tipo_pessoa: 1, cpf_cnpj: '123.456.789-00', rg_ie: '12.345', telefone: '(99) 1234-5678' },
  endereco: {
    cep: '65900-000',
    logradouro: 'Rua A',
    numero: '100',
    bairro: 'Centro',
    cidade_id: 7,
    cidade: { id: 7, nome: 'Imperatriz', estado_id: 3, estado: { id: 3, nome: 'Maranhão', uf: 'MA' } },
  },
};

function baseState(overrides: Partial<ContaFormState> = {}): ContaFormState {
  return { ...initContaForm(cliente), ...overrides };
}

describe('initContaForm', () => {
  it('deriva estado_id e cidade_id do endereço para os dropdowns', () => {
    const state = initContaForm(cliente);
    expect(state.estado_id).toBe(3);
    expect(state.cidade_id).toBe(7);
    expect(state.nome).toBe('João da Silva');
    // Campos ausentes viram string vazia, nunca undefined.
    expect(state.contato).toBe('');
    expect(state.complemento).toBe('');
  });

  it('reformata telefone/whatsapp salvos com máscara errada', () => {
    const state = initContaForm({
      ...cliente,
      dados: { ...cliente.dados!, telefone: '(99) 9912-36976', whatsapp: '99991236976' },
    });
    expect(state.telefone).toBe('(99) 99123-6976');
    expect(state.whatsapp).toBe('(99) 99123-6976');
  });
});

describe('toUpdateInput', () => {
  it('sempre inclui todos os campos, mesmo vazios (protege o PUT full-object)', () => {
    const state = baseState({ contato: '', whatsapp: '', complemento: '' });
    const input = toUpdateInput(state);

    for (const key of [
      'tipo_pessoa', 'nome', 'email', 'cpf_cnpj', 'rg_ie', 'contato', 'telefone',
      'whatsapp', 'cep', 'logradouro', 'numero', 'bairro', 'complemento', 'cidade_id',
    ]) {
      expect(input).toHaveProperty(key);
      expect((input as Record<string, unknown>)[key]).not.toBeUndefined();
    }
    expect(input.contato).toBe('');
    expect(input.whatsapp).toBe('');
  });

  it('não inclui senha no payload de perfil', () => {
    const input = toUpdateInput(baseState());
    expect(input).not.toHaveProperty('senha');
    expect(input).not.toHaveProperty('senha_confirmation');
  });

  it('envia cidade_id numérico', () => {
    expect(toUpdateInput(baseState({ cidade_id: 42 })).cidade_id).toBe(42);
  });
});

describe('validateContaForm', () => {
  it('reprova quando nome vazio', () => {
    expect(validateContaForm(baseState({ nome: '  ' })).nome).toBeDefined();
  });

  it('reprova quando email inválido', () => {
    expect(validateContaForm(baseState({ email: 'sem-arroba' })).email).toBeDefined();
  });

  it('reprova quando cidade não selecionada', () => {
    expect(validateContaForm(baseState({ cidade_id: undefined })).cidade_id).toBeDefined();
  });

  it('aprova quando todos os obrigatórios preenchidos', () => {
    expect(validateContaForm(baseState())).toEqual({});
  });
});

describe('applyCepEndereco', () => {
  const cep: CepEndereco = {
    cep: '01001-000',
    logradouro: 'Praça da Sé',
    bairro: 'Sé',
    localidade: 'São Paulo',
    uf: 'SP',
    estado_id: 25,
    cidade_id: 900,
  };

  it('cep resolvido preenche logradouro, bairro e cidade', () => {
    const next = applyCepEndereco(baseState({ logradouro: '', bairro: '' }), cep);
    expect(next.logradouro).toBe('Praça da Sé');
    expect(next.bairro).toBe('Sé');
    expect(next.estado_id).toBe(25);
    expect(next.cidade_id).toBe(900);
  });

  it('cep sem logradouro (cidade inteira) mantém o que o usuário digitou', () => {
    const cepCidade: CepEndereco = { ...cep, logradouro: '', bairro: '' };
    const next = applyCepEndereco(baseState({ logradouro: 'Rua Manual', bairro: 'Bairro Manual' }), cepCidade);
    expect(next.logradouro).toBe('Rua Manual');
    expect(next.bairro).toBe('Bairro Manual');
    // Estado/cidade ainda são atualizados pelo CEP.
    expect(next.cidade_id).toBe(900);
  });
});

describe('selectEstado', () => {
  it('estado selecionado reseta a cidade pendente', () => {
    const next = selectEstado(baseState({ estado_id: 3, cidade_id: 7 }), 99);
    expect(next.estado_id).toBe(99);
    expect(next.cidade_id).toBeUndefined();
  });

  it('reeleger o mesmo estado não mexe na cidade', () => {
    const state = baseState({ estado_id: 3, cidade_id: 7 });
    expect(selectEstado(state, 3)).toBe(state);
  });
});
