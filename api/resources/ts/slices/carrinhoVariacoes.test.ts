import { describe, expect, it } from "vitest";
import carrinhoSlice, { somarVariacoes, type Produto } from "./carrinhoSlice";

// Variações (#180): a linha do carrinho detalha a quantidade por combinação.

const quantidade = { id: 10, prev_price: null, price: 12.5, quantidade: 5, quantidade_tipo: 1, label: "5 unidades" };

const makeProduto = (overrides: Partial<Produto> = {}): Produto => ({
    id: 1,
    title: "Adesivo Titan",
    categoria_id: 1,
    status: "ativo",
    foto: null,
    quantidade: 1,
    quantidade_produto: quantidade,
    ...overrides,
});

const { addItem, changeQuantidade, changeVariacao } = carrinhoSlice.actions;

describe("carrinhoSlice — variações", () => {
    it("soma combinações repetidas e descarta quantidade inválida", () => {
        expect(
            somarVariacoes(
                [{ opcoes: ["KS", "Azul"], quantidade: 2 }],
                [
                    { opcoes: ["KS", "Azul"], quantidade: 1 },
                    { opcoes: ["ES", "Preto"], quantidade: 0 },
                ]
            )
        ).toEqual([{ opcoes: ["KS", "Azul"], quantidade: 3 }]);
    });

    it("adiciona com detalhamento: a quantidade da linha é a soma", () => {
        const state = carrinhoSlice.reducer(
            { itens: [] },
            addItem(
                makeProduto({
                    quantidade: 99,
                    variacoes: [
                        { opcoes: ["KS", "Azul"], quantidade: 2 },
                        { opcoes: ["ES", "Preto"], quantidade: 1 },
                    ],
                })
            )
        );

        expect(state.itens).toHaveLength(1);
        expect(state.itens[0].quantidade).toBe(3);
    });

    it("adicionar de novo o mesmo produto soma por combinação na mesma linha", () => {
        const um = carrinhoSlice.reducer(
            { itens: [] },
            addItem(makeProduto({ variacoes: [{ opcoes: ["KS", "Azul"], quantidade: 2 }] }))
        );
        const dois = carrinhoSlice.reducer(
            um,
            addItem(
                makeProduto({
                    variacoes: [
                        { opcoes: ["KS", "Azul"], quantidade: 1 },
                        { opcoes: ["KS", "Preto"], quantidade: 4 },
                    ],
                })
            )
        );

        expect(dois.itens).toHaveLength(1);
        expect(dois.itens[0].variacoes).toEqual([
            { opcoes: ["KS", "Azul"], quantidade: 3 },
            { opcoes: ["KS", "Preto"], quantidade: 4 },
        ]);
        expect(dois.itens[0].quantidade).toBe(7);
    });

    it("muda a quantidade de uma combinação e remove o item ao zerar a última", () => {
        const base = carrinhoSlice.reducer(
            { itens: [] },
            addItem(
                makeProduto({
                    variacoes: [
                        { opcoes: ["KS", "Azul"], quantidade: 2 },
                        { opcoes: ["ES", "Preto"], quantidade: 1 },
                    ],
                })
            )
        );

        const menos = carrinhoSlice.reducer(base, changeVariacao({ index: 0, variacaoIndex: 1, quantidade: 0 }));
        expect(menos.itens[0].variacoes).toEqual([{ opcoes: ["KS", "Azul"], quantidade: 2 }]);
        expect(menos.itens[0].quantidade).toBe(2);

        const vazio = carrinhoSlice.reducer(menos, changeVariacao({ index: 0, variacaoIndex: 0, quantidade: 0 }));
        expect(vazio.itens).toEqual([]);
    });

    it("o total de uma linha detalhada não muda solto, mas a linha pode ser removida", () => {
        const base = carrinhoSlice.reducer(
            { itens: [] },
            addItem(makeProduto({ variacoes: [{ opcoes: ["KS", "Azul"], quantidade: 2 }] }))
        );

        expect(carrinhoSlice.reducer(base, changeQuantidade({ index: 0, quantidade: 9 })).itens[0].quantidade).toBe(2);
        expect(carrinhoSlice.reducer(base, changeQuantidade({ index: 0, quantidade: 0 })).itens).toEqual([]);
    });
});
