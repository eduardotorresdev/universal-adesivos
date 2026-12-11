import { renderHook } from '@testing-library/react-native';

import { buildContaProfile, useContaProfile } from '@/modules/conta';
import { ClienteProfile } from '@/types/customer';

const mockUseAuth = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => mockUseAuth(),
}));

const clientePF: ClienteProfile = {
  id: 1,
  nome: 'João da Silva',
  nome_curto: 'João',
  email: 'joao@example.test',
  dados: { tipo_pessoa: 1, cpf_cnpj: '123.456.789-00', rg_ie: '12.345', telefone: '(99) 1234-5678' },
  endereco: {
    logradouro: 'Rua A',
    numero: '100',
    bairro: 'Centro',
    cidade_id: 1,
    cidade: { id: 1, nome: 'Imperatriz', estado_id: 1, estado: { id: 1, nome: 'Maranhão', uf: 'MA' } },
  },
};

const clientePJ: ClienteProfile = {
  ...clientePF,
  nome: 'Moto Peças LTDA',
  dados: { tipo_pessoa: 2, cpf_cnpj: '12.345.678/0001-90', rg_ie: '13.456.789-0' },
};

function sectionByTitle(p: ReturnType<typeof buildContaProfile>, title: string) {
  return p.sections.find((s) => s.title === title);
}

describe('buildContaProfile (pure)', () => {
  it('Pessoa Física: badge + rótulos CPF/RG e endereço composto', () => {
    const p = buildContaProfile(clientePF);

    expect(p.identidade).toEqual({
      nome: 'João da Silva',
      badge: 'Pessoa Física',
      email: 'joao@example.test',
    });

    const cadastrais = sectionByTitle(p, 'Dados cadastrais');
    expect(cadastrais?.rows).toContainEqual({ label: 'CPF', value: '123.456.789-00' });
    expect(cadastrais?.rows).toContainEqual({ label: 'RG', value: '12.345' });

    const endereco = sectionByTitle(p, 'Endereço');
    expect(endereco?.rows).toContainEqual({ label: 'Endereço', value: 'Rua A, 100' });
    expect(endereco?.rows).toContainEqual({ label: 'Cidade', value: 'Imperatriz · MA' });
  });

  it('Pessoa Jurídica: badge + rótulos CNPJ/Inscrição Estadual', () => {
    const p = buildContaProfile(clientePJ);

    expect(p.identidade.badge).toBe('Pessoa Jurídica');
    const cadastrais = sectionByTitle(p, 'Dados cadastrais');
    expect(cadastrais?.rows).toContainEqual({ label: 'CNPJ', value: '12.345.678/0001-90' });
    expect(cadastrais?.rows).toContainEqual({ label: 'Inscrição Estadual', value: '13.456.789-0' });
  });

  it('omite linhas vazias e seções sem linhas', () => {
    const minimal: ClienteProfile = {
      id: 2,
      nome: 'Sem Dados',
      email: 'x@y.test',
      dados: { tipo_pessoa: 1, cpf_cnpj: '000' },
    };
    const p = buildContaProfile(minimal);

    // Sem endereço → seção Endereço não existe; Contato (telefone/whatsapp vazios) também não.
    expect(sectionByTitle(p, 'Endereço')).toBeUndefined();
    expect(sectionByTitle(p, 'Contato')).toBeUndefined();
    // Acesso sempre presente (e-mail + senha mascarada).
    expect(sectionByTitle(p, 'Acesso')?.rows).toContainEqual({ label: 'E-mail', value: 'x@y.test' });
  });

  it('formata telefone/whatsapp como (xx) xxxxx-xxxx mesmo salvos com máscara errada', () => {
    const p = buildContaProfile({
      ...clientePF,
      dados: { ...clientePF.dados!, telefone: '(99) 9912-36976', whatsapp: '99991236976' },
    });

    const contato = sectionByTitle(p, 'Contato');
    expect(contato?.rows).toContainEqual({ label: 'Telefone', value: '(99) 99123-6976' });
    expect(contato?.rows).toContainEqual({ label: 'WhatsApp', value: '(99) 99123-6976' });
  });
});

describe('useContaProfile', () => {
  beforeEach(() => mockUseAuth.mockReset());

  it('guest quando não autenticado', () => {
    mockUseAuth.mockReturnValue({ isAuthenticated: false, cliente: null });
    const { result } = renderHook(() => useContaProfile());
    expect(result.current).toEqual({ guest: true });
  });

  it('mapeia o cliente logado', () => {
    mockUseAuth.mockReturnValue({ isAuthenticated: true, cliente: clientePF });
    const { result } = renderHook(() => useContaProfile());
    expect(result.current.guest).toBe(false);
    if (!result.current.guest) {
      expect(result.current.identidade.nome).toBe('João da Silva');
    }
  });
});
