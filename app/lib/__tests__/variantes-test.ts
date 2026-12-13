import { mapProdutoToProduct } from '@/lib/produtoMapper';
import {
  corDaLinha,
  detalhar,
  gruposDeVariantes,
  hexesDe,
  limparVariantes,
  paraPayload,
  rotuloDe,
} from '@/lib/variacoes';
import type { Produto } from '@/types/catalog';

const api = [
  { versao: 'KSS', cor: { nome: 'Vermelho', hex: '#d92828' } },
  { versao: 'S', cor: { nome: 'Azul', hex: 'azul' } },
  { versao: null, cor: { nome: 'Preto', hex: '#000000' } },
  { versao: 'Única', cor: null },
];

describe('variantes (ADR 0022)', () => {
  it('rotulo = versão / cor, igual ao da API', () => {
    expect(limparVariantes(api).map(rotuloDe)).toEqual(['KSS / Vermelho', 'S / Azul', 'Preto', 'Única']);
  });

  it('hex inválido vira null e variante vazia/lixo é descartada', () => {
    const v = limparVariantes([...api, null, {}, { versao: ' ', cor: { nome: '' } }]);
    expect(v).toHaveLength(4);
    expect(v[1].cor).toEqual({ nome: 'Azul', hex: null });
  });

  it('API sem a migração (campo ausente/null) não gera variantes', () => {
    expect(limparVariantes(undefined)).toEqual([]);
    expect(limparVariantes(null)).toEqual([]);
    expect(gruposDeVariantes([])).toEqual([]);
  });

  it('variante única não vira grade (nada a escolher)', () => {
    expect(gruposDeVariantes([{ versao: null, cor: { nome: 'Preto', hex: '#111111' } }])).toEqual([]);
  });

  it('seleção: a cor da linha vem da variante do produto pelo rótulo; o snapshot do pedido tem prioridade', () => {
    const v = limparVariantes(api);
    expect(corDaLinha({ opcoes: ['KSS / Vermelho'], quantidade: 2 }, v)).toEqual({ nome: 'Vermelho', hex: '#d92828' });
    expect(corDaLinha({ opcoes: ['Única'], quantidade: 1 }, v)).toBeNull();
    expect(corDaLinha({ opcoes: ['X'], quantidade: 1, variante: { cor: { nome: 'Verde', hex: '#00ff00' } } }, v)).toEqual({ nome: 'Verde', hex: '#00ff00' });
    expect(hexesDe([{ opcoes: ['KSS / Vermelho'], quantidade: 1 }, { opcoes: ['Preto'], quantidade: 3 }, { opcoes: ['S / Azul'], quantidade: 1 }], v)).toEqual(['#d92828', '#000000']);
  });

  it('detalhamento da grade de variantes usa o rótulo como única opção', () => {
    const grupos = gruposDeVariantes(limparVariantes(api));
    expect(detalhar(grupos, { [JSON.stringify(['S / Azul'])]: 2 })).toEqual([{ opcoes: ['S / Azul'], quantidade: 2 }]);
  });

  it('payload do carrinho/pedido é o contrato legado: só opcoes e quantidade', () => {
    expect(paraPayload([{ opcoes: ['KSS / Vermelho'], quantidade: 2, variante: { versao: 'KSS' } }])).toEqual([
      { opcoes: ['KSS / Vermelho'], quantidade: 2 },
    ]);
  });

  describe('mapProdutoToProduct', () => {
    const base: Produto = { id: 1, title: 'Faixa', categoria_id: 1, fotos: [], quantidades: [] };

    it('com variantes e sem variacoes deriva o grupo "Opção"', () => {
      const p = mapProdutoToProduct({ ...base, variantes: api });
      expect(p.variantes).toHaveLength(4);
      expect(p.variacoes).toEqual([{ nome: 'Opção', valores: ['KSS / Vermelho', 'S / Azul', 'Preto', 'Única'] }]);
    });

    it('variacoes legadas (cópia derivada da API) são mantidas', () => {
      const p = mapProdutoToProduct({ ...base, variantes: api, variacoes: [{ nome: 'Opção', valores: ['KSS / Vermelho'] }] });
      expect(p.variacoes).toEqual([{ nome: 'Opção', valores: ['KSS / Vermelho'] }]);
    });

    it('sem os campos novos volta ao comportamento atual', () => {
      const p = mapProdutoToProduct(base);
      expect(p.variantes).toBeUndefined();
      expect(p.variacoes).toEqual([]);
    });
  });
});
