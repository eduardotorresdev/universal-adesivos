import { describe, expect, it, beforeEach, vi } from "vitest";
import carrinhoSlice, { type Produto } from "./carrinhoSlice";

const quantidade = {
    id: 10,
    prev_price: null,
    price: 12.5,
    quantidade: 5,
    quantidade_tipo: 1,
    label: "5 unidades",
};

const makeProduto = (overrides: Partial<Produto> = {}): Produto => ({
    id: 1,
    title: "Produto Teste",
    categoria_id: 2,
    status: "ativo",
    foto: null,
    quantidade: 1,
    quantidade_produto: quantidade,
    ...overrides,
});

beforeEach(() => {
    localStorage.clear();
    vi.resetModules();
});

describe("carrinhoSlice", () => {
    it("adds a new item with stale flags cleared", () => {
        const state = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto({
            desatualizado: true,
            desatualizado_motivo: "antigo",
        })));

        expect(state.itens).toHaveLength(1);
        expect(state.itens[0].desatualizado).toBe(false);
        expect(state.itens[0].desatualizado_motivo).toBeUndefined();
    });

    it("increments an existing item and clears stale flags", () => {
        const firstState = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto()));
        const staleState = {
            itens: [{
                ...firstState.itens[0],
                desatualizado: true,
                desatualizado_motivo: "stale",
            }],
        };

        const state = carrinhoSlice.reducer(staleState, carrinhoSlice.actions.addItem(makeProduto()));

        expect(state.itens).toHaveLength(1);
        expect(state.itens[0].quantidade).toBe(2);
        expect(state.itens[0].desatualizado).toBe(false);
        expect(state.itens[0].desatualizado_motivo).toBeUndefined();
    });

    it("sums the typed quantity when merging an existing item", () => {
        const firstState = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto({ quantidade: 1 })));

        const state = carrinhoSlice.reducer(firstState, carrinhoSlice.actions.addItem(makeProduto({ quantidade: 2 })));

        expect(state.itens).toHaveLength(1);
        expect(state.itens[0].quantidade).toBe(3);
    });

    it("keeps separate lines for the same product with a different package", () => {
        const firstState = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto()));

        const state = carrinhoSlice.reducer(firstState, carrinhoSlice.actions.addItem(makeProduto({
            quantidade_produto: { ...quantidade, id: 99 },
        })));

        expect(state.itens).toHaveLength(2);
    });

    it("does not crash when the payload has no quantidade_produto", () => {
        const state = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto({
            quantidade_produto: undefined as unknown as Produto["quantidade_produto"],
        })));

        expect(state.itens).toHaveLength(1);
    });

    it("respects the payload quantity for a brand new item", () => {
        const state = carrinhoSlice.reducer(undefined, carrinhoSlice.actions.addItem(makeProduto({ quantidade: 3 })));

        expect(state.itens[0].quantidade).toBe(3);
    });

    it("ignores NaN quantity and keeps the previous value", () => {
        const initialState = { itens: [makeProduto({ quantidade: 4 })] };

        const state = carrinhoSlice.reducer(initialState, carrinhoSlice.actions.changeQuantidade({
            index: 0,
            quantidade: NaN,
        }));

        expect(state.itens).toHaveLength(1);
        expect(state.itens[0].quantidade).toBe(4);
    });

    it("changes quantity and removes the item when quantity is lower than one", () => {
        const initialState = { itens: [makeProduto()] };

        const changed = carrinhoSlice.reducer(initialState, carrinhoSlice.actions.changeQuantidade({
            index: 0,
            quantidade: 4,
        }));
        expect(changed.itens[0].quantidade).toBe(4);

        const removed = carrinhoSlice.reducer(changed, carrinhoSlice.actions.changeQuantidade({
            index: 0,
            quantidade: 0,
        }));
        expect(removed.itens).toHaveLength(0);
    });

    it("removes, replaces, and clears items", () => {
        const first = makeProduto({ id: 1 });
        const second = makeProduto({ id: 2, quantidade_produto: { ...quantidade, id: 20 } });
        const initialState = { itens: [first, second] };

        const removed = carrinhoSlice.reducer(initialState, carrinhoSlice.actions.removeItem({ index: 0 }));
        expect(removed.itens).toEqual([second]);

        const replaced = carrinhoSlice.reducer(removed, carrinhoSlice.actions.setItens({ itens: [first] }));
        expect(replaced.itens).toEqual([first]);

        const cleared = carrinhoSlice.reducer(replaced, carrinhoSlice.actions.limpar({}));
        expect(cleared.itens).toEqual([]);
    });

    it("persists cart changes in localStorage through the store listener", async () => {
        const { default: store } = await import("../store");

        store.dispatch(carrinhoSlice.actions.addItem(makeProduto()));
        expect(JSON.parse(localStorage.getItem("@universal:carrinho") || "{}").itens).toHaveLength(1);

        store.dispatch(carrinhoSlice.actions.setItens({ itens: [makeProduto({ id: 3 })] }));
        expect(JSON.parse(localStorage.getItem("@universal:carrinho") || "{}").itens[0].id).toBe(3);

        store.dispatch(carrinhoSlice.actions.limpar({}));
        expect(JSON.parse(localStorage.getItem("@universal:carrinho") || "{}").itens).toEqual([]);
    });
});
