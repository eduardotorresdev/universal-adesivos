import { combinacoes, detalhar, limparGrupos, quantidadesDe, resumoDe, totalDe } from '@/lib/variacoes';

const grupos = [
  { nome: 'Modelo', valores: ['KS', 'ES'] },
  { nome: 'Cor', valores: ['Azul', 'Preto'] },
];

describe('variacoes', () => {
  it('gera as combinações na ordem dos grupos', () => {
    expect(combinacoes(grupos)).toEqual([
      ['KS', 'Azul'],
      ['KS', 'Preto'],
      ['ES', 'Azul'],
      ['ES', 'Preto'],
    ]);
    expect(combinacoes([])).toEqual([]);
  });

  it('detalha só as combinações com quantidade, e volta ao mapa', () => {
    const detalhe = detalhar(grupos, { '["ES","Preto"]': 1, '["KS","Azul"]': 2, '["KS","Preto"]': 0 });
    expect(detalhe).toEqual([
      { opcoes: ['KS', 'Azul'], quantidade: 2 },
      { opcoes: ['ES', 'Preto'], quantidade: 1 },
    ]);
    expect(totalDe(detalhe)).toBe(3);
    expect(quantidadesDe(detalhe)).toEqual({ '["KS","Azul"]': 2, '["ES","Preto"]': 1 });
    expect(resumoDe(detalhe)).toBe('2× KS / Azul · 1× ES / Preto');
  });

  it('tolera payload sem variações', () => {
    expect(limparGrupos(null)).toEqual([]);
    expect(limparGrupos([{ nome: 'Cor', valores: [] }])).toEqual([]);
    expect(resumoDe(null)).toBeNull();
    expect(totalDe(undefined)).toBe(0);
  });
});
