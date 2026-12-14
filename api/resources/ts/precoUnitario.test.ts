import { describe, expect, it } from "vitest";
import { embalagemPadrao, precoUnitario, rotuloAdicionar, rotulosCurtosEmbalagem } from './precoUnitario';

const un = { price: 16, quantidade: 1 };
const pacote50 = { price: 700, quantidade: 50 };

describe('precoUnitario (#156)', () => {
  it('pacote de 50 a R$ 700 contra a unidade a R$ 16: R$ 14 cada, economiza R$ 2/un (-12%)', () => {
    expect(precoUnitario([un, pacote50], 1)).toEqual({ unitario: 14, quantidade: 50, unidade: 'un', economia: { pct: 12, porUnidade: 2 } });
  });

  it('a própria unidade, quantidade 1 ou sem quantidade: nada muda', () => {
    expect(precoUnitario([un, pacote50], 0)).toBeNull();
    expect(precoUnitario([{ price: 10 }], 0)).toBeNull();
    expect(precoUnitario([], 0)).toBeNull();
  });

  it('pacote mais caro por unidade que a unidade: mostra o unitário, sem selo de economia', () => {
    expect(precoUnitario([un, { price: 900, quantidade: 50 }], 1)).toEqual({ unitario: 18, quantidade: 50, unidade: 'un', economia: null });
  });

  it('só pacotes (sem unidade avulsa): o menor pacote é a referência; arredonda em centavos', () => {
    const pkgs = [{ price: 100, quantidade: 10 }, { price: 270, quantidade: 30 }];
    expect(precoUnitario(pkgs, 0)).toEqual({ unitario: 10, quantidade: 10, unidade: 'un', economia: null });
    expect(precoUnitario(pkgs, 1)).toEqual({ unitario: 9, quantidade: 30, unidade: 'un', economia: { pct: 10, porUnidade: 1 } });
    expect(precoUnitario([{ price: 10, quantidade: 1 }, { price: 29.99, quantidade: 3 }], 1)?.unitario).toBe(10);
  });

  it('economia menor que 1%: sem selo', () => {
    expect(precoUnitario([{ price: 100, quantidade: 1 }, { price: 9950, quantidade: 100 }], 1)?.economia).toBeNull();
  });
});

describe('embalagemPadrao (#156)', () => {
  it('pré-seleciona a de menor preço por unidade', () => {
    expect(embalagemPadrao([un, { price: 75, quantidade: 5 }, pacote50])).toBe(2);
  });

  it('empate no unitário: a de menor quantidade', () => {
    expect(embalagemPadrao([un, { price: 1400, quantidade: 100 }, pacote50])).toBe(2);
  });

  it('sem economia, fica a primeira; o pacote com unitário mais caro (caso de prod) não é escolhido', () => {
    expect(embalagemPadrao([un, { price: 900, quantidade: 50 }])).toBe(0);
    expect(embalagemPadrao([{ price: 5 }, { price: 9 }])).toBe(0);
    expect(embalagemPadrao([])).toBe(0);
  });
});

describe("site/CMS: decimal e quantidade como string do Eloquent", () => {
    it("aceita \"700.00\" e \"50\"", () => {
        expect(precoUnitario([{ price: "16.00", quantidade: 1 }, { price: "700.00", quantidade: "50" }], 1)).toEqual({
            unitario: 14,
            quantidade: 50,
            unidade: "un",
            economia: { pct: 12, porUnidade: 2 },
        });
    });
});

describe('par e unidade não se comparam (#156, review)', () => {
  it('"1 par" a R$ 20 e "10 unidades" a R$ 100: sem selo nem pré-seleção do pacote', () => {
    const pkgs = [{ price: 20, quantidade: 1, unidade: 'par' }, { price: 100, quantidade: 10, unidade: 'un' }];
    expect(precoUnitario(pkgs, 1)).toEqual({ unitario: 10, quantidade: 10, unidade: 'un', economia: null });
    expect(embalagemPadrao(pkgs)).toBe(0);
  });

  it('pacote de 10 pares a R$ 50 contra 1 par a R$ 7: R$ 5,00 o par, -28%', () => {
    const pkgs = [{ price: 7, quantidade: 1, unidade: 'par' }, { price: 50, quantidade: 10, unidade: 'par' }];
    expect(precoUnitario(pkgs, 1)).toEqual({ unitario: 5, quantidade: 10, unidade: 'par', economia: { pct: 28, porUnidade: 2 } });
    expect(embalagemPadrao(pkgs)).toBe(1);
  });
});

describe("rotuloAdicionar (botão com o total do pacote)", () => {
    it("pacote: total = preço × quantidade, sem quebra no valor; unidade: só o rótulo", () => {
        expect(rotuloAdicionar({ price: "229.00", quantidade: 10 })).toBe("Adicionar\u00a0· R$\u00a0229,00");
        expect(rotuloAdicionar({ price: 229, quantidade: 10 }, 10)).toBe("Adicionar\u00a0· R$\u00a02.290,00");
        expect(rotuloAdicionar({ price: 29.9, quantidade: 1 }, 3)).toBe("Adicionar");
        expect(rotuloAdicionar(undefined)).toBe("Adicionar");
    });
});

describe("rotulosCurtosEmbalagem (select do modal em tela estreita)", () => {
    it("mesmos rótulos do app: Pacote/Cartela N un., 1 un., pares", () => {
        expect(
            rotulosCurtosEmbalagem([
                { quantidade: 1, label: "unidade" },
                { quantidade: "5", label: "embalagem com 5 unidades" },
                { quantidade: 10, label: "cartela com 10 unidades" },
                { quantidade: 10, unidade: "par", label: "embalagem com 10 pares" },
            ])
        ).toEqual(["1 un.", "Pacote 5 un.", "Cartela 10 un.", "Pacote 10 pares"]);
    });

    it("sem quantidade ou com rótulos repetidos: undefined (fica o completo)", () => {
        expect(rotulosCurtosEmbalagem([{ quantidade: null, label: "x" }])).toBeUndefined();
        expect(rotulosCurtosEmbalagem([{ quantidade: 1, label: "unidade" }, { quantidade: 1, label: "cartela com 1 unidade" }])).toBeUndefined();
    });
});
