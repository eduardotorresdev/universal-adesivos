import { mockCount, activeFilterCount, emptyFilterState } from '@/mocks/filters';
import { brl, productById, products } from '@/mocks/products';

describe('mockCount (contagem de filtros)', () => {
  it('retorna a base 596 sem filtros', () => {
    expect(mockCount(emptyFilterState)).toBe(596);
  });

  it('estreita pela soma das motos selecionadas', () => {
    // "CG 160 / CBR 250" tem 18 produtos
    expect(mockCount({ ...emptyFilterState, motos: ['CG 160 / CBR 250'] })).toBe(18);
  });

  it('aplica o multiplicador de promoções (0.42) sobre a base', () => {
    expect(mockCount({ ...emptyFilterState, ofertas: ['promo'] })).toBe(Math.round(596 * 0.42));
  });

  it('nunca retorna negativo', () => {
    expect(mockCount({ ...emptyFilterState, pmin: 120, pmax: 0 })).toBeGreaterThanOrEqual(0);
  });
});

describe('activeFilterCount', () => {
  it('é 0 no estado vazio', () => {
    expect(activeFilterCount(emptyFilterState)).toBe(0);
  });

  it('conta a faixa de preço como 1 quando alterada', () => {
    expect(activeFilterCount({ ...emptyFilterState, pmax: 30 })).toBe(1);
  });

  it('soma dimensões independentes', () => {
    expect(
      activeFilterCount({ ...emptyFilterState, tipos: ['Manetes'], motos: ['Titan 150'], ofertas: ['promo'] }),
    ).toBe(3);
  });
});

describe('brl + catálogo', () => {
  it('formata moeda no padrão pt-BR', () => {
    expect(brl(24.9)).toBe('24,90');
    expect(brl(0.25)).toBe('0,25');
  });

  it('productById encontra produtos do catálogo', () => {
    expect(productById(764)?.title).toBe('Adesivo Aranha G Preta');
    expect(productById(999999)).toBeUndefined();
  });

  it('todo produto tem ao menos uma embalagem com preço', () => {
    expect(products.length).toBeGreaterThan(0);
    products.forEach((p) => {
      expect(p.pkgs.length).toBeGreaterThan(0);
      p.pkgs.forEach((pk) => expect(typeof pk.price).toBe('number'));
    });
  });
});
