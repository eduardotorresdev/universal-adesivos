import axios from "axios";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { type Produto } from "./slices/carrinhoSlice";

vi.mock("axios", () => ({
    default: {
        post: vi.fn(),
    },
}));

vi.mock("vanilla-toast/vanilla-toast", () => ({
    default: {
        show: vi.fn(),
    },
}));

const postMock = vi.mocked(axios.post);
const getToastShowMock = async () => {
    const toast = await import("vanilla-toast/vanilla-toast");

    return vi.mocked(toast.default.show);
};

const quantidade = {
    id: 10,
    prev_price: null,
    price: 12.5,
    quantidade: 5,
    quantidade_tipo: 1,
    label: "5 unidades",
};

const resolvedQuantidade = {
    id: 20,
    prev_price: 20,
    price: 15,
    quantidade: 10,
    quantidade_tipo: 1,
    label: "10 unidades",
};

const makeProduto = (overrides: Partial<Produto> = {}): Produto => ({
    id: 1,
    title: "Produto Teste",
    categoria_id: 2,
    status: "ativo",
    foto: null,
    quantidade: 2,
    quantidade_produto: quantidade,
    ...overrides,
});

const loadCartSync = async (itens: Produto[] = []) => {
    vi.resetModules();
    localStorage.setItem("@universal:carrinho", JSON.stringify({ itens }));

    const [{ default: store }, { default: carrinhoSlice }, { reconciliarCarrinho }] = await Promise.all([
        import("./store"),
        import("./slices/carrinhoSlice"),
        import("./carrinhoSync"),
    ]);

    return { store, carrinhoSlice, reconciliarCarrinho };
};

beforeEach(() => {
    localStorage.clear();
    vi.clearAllMocks();
    postMock.mockReset();
});

describe("reconciliarCarrinho", () => {
    it("stores brinde and proximo_brinde from the validation response", async () => {
        const brinde = { brinde_id: 1, nome: "Compre e ganhe", produto: { id: 98, title: "Grampo" }, quantidade: 1 };
        const proximo = { ...brinde, brinde_id: 2, meta: 100, falta: 30 };
        postMock.mockResolvedValue({ data: { code: "CART_VALIDATION_OK", items: [], brinde, proximo_brinde: proximo } });
        const { store, reconciliarCarrinho } = await loadCartSync([makeProduto()]);

        await reconciliarCarrinho();

        expect(store.getState().brinde).toEqual(brinde);
        expect(store.getState().proximo_brinde).toEqual(proximo);
    });

    it("stores brinde_ja_ganho_no_mes (limite mensal, #154)", async () => {
        const jaGanho = { brinde_id: 3, nome: "Caixa de grampo", produto: { id: 98, title: "Grampo" } };
        postMock.mockResolvedValue({ data: { code: "CART_VALIDATION_OK", items: [], brinde: null, brinde_ja_ganho_no_mes: jaGanho } });
        const { store, reconciliarCarrinho } = await loadCartSync([makeProduto()]);

        await reconciliarCarrinho();

        expect(store.getState().brinde_ja_ganho_no_mes).toEqual(jaGanho);
    });

    it("stores brinde also when items are stale, and clears it for an empty cart", async () => {
        const brinde = { brinde_id: 1, nome: "Compre e ganhe", produto: null, quantidade: 1 };
        postMock.mockResolvedValue({
            data: { code: "CART_ITEM_STALE_QUANTIDADE", items: [{ index: 0, resolved_quantidade: resolvedQuantidade }], brinde },
        });
        const { store, carrinhoSlice, reconciliarCarrinho } = await loadCartSync([makeProduto()]);

        await reconciliarCarrinho();
        expect(store.getState().brinde).toEqual(brinde);
        expect(store.getState().proximo_brinde).toBeNull();

        store.dispatch(carrinhoSlice.actions.setItens({ itens: [] }));
        await reconciliarCarrinho();
        expect(store.getState().brinde).toBeNull();
    });

    it("returns zero and skips the API when the cart is empty", async () => {
        const { reconciliarCarrinho } = await loadCartSync();

        await expect(reconciliarCarrinho()).resolves.toBe(0);
        expect(postMock).not.toHaveBeenCalled();
    });

    it("posts current cart items to the REST validation resource", async () => {
        const item = makeProduto();
        postMock.mockResolvedValueOnce({ data: { items: [] } });
        const { reconciliarCarrinho } = await loadCartSync([item]);

        await reconciliarCarrinho();

        expect(postMock).toHaveBeenCalledWith("/api/carrinhos/validacoes", {
            produtos: [item],
        });
    });

    it("normalizes valid items as non stale", async () => {
        postMock.mockResolvedValueOnce({ data: { items: [] } });
        const { store, reconciliarCarrinho } = await loadCartSync([
            makeProduto({ desatualizado: true, desatualizado_motivo: "stale" }),
        ]);

        await expect(reconciliarCarrinho()).resolves.toBe(0);

        expect(store.getState().itens[0].desatualizado).toBe(false);
        expect(store.getState().itens[0].desatualizado_motivo).toBeUndefined();
    });

    it("updates resolved stale quantities and clears stale flags", async () => {
        postMock.mockResolvedValueOnce({
            data: {
                items: [{
                    index: 1,
                    resolved_quantidade: resolvedQuantidade,
                }],
            },
        });
        const first = makeProduto({ id: 1 });
        const second = makeProduto({ id: 2, quantidade_produto: { ...quantidade, id: 11 } });
        const { store, reconciliarCarrinho } = await loadCartSync([first, second]);

        await expect(reconciliarCarrinho()).resolves.toBe(1);

        expect(store.getState().itens[0].desatualizado).toBe(false);
        expect(store.getState().itens[1].quantidade_produto).toEqual(resolvedQuantidade);
        expect(store.getState().itens[1].desatualizado).toBe(false);
        expect(store.getState().itens[1].desatualizado_motivo).toBeUndefined();
    });

    it("removes stale items that cannot be resolved", async () => {
        postMock.mockResolvedValueOnce({
            data: {
                items: [{
                    index: 0,
                    resolved_quantidade: null,
                }],
            },
        });
        const item = makeProduto();
        const { store, reconciliarCarrinho } = await loadCartSync([item]);

        await expect(reconciliarCarrinho()).resolves.toBe(1);

        expect(store.getState().itens).toEqual([]);
    });

    it("notifies removed unavailable products in pt-br with a compact list", async () => {
        postMock.mockResolvedValueOnce({
            data: {
                items: [
                    { index: 0, resolved_quantidade: null },
                    { index: 1, resolved_quantidade: null },
                    { index: 2, resolved_quantidade: null },
                    { index: 3, resolved_quantidade: null },
                    { index: 4, resolved_quantidade: null },
                ],
            },
        });
        const toastShow = await getToastShowMock();
        const { reconciliarCarrinho } = await loadCartSync([
            makeProduto({ id: 1, title: "Produto A" }),
            makeProduto({ id: 2, title: "Produto B" }),
            makeProduto({ id: 3, title: "Produto C" }),
            makeProduto({ id: 4, title: "Produto D" }),
            makeProduto({ id: 5, title: "Produto E" }),
        ]);

        await reconciliarCarrinho();

        expect(toastShow).toHaveBeenCalledWith(
            "Produto A, Produto B, Produto C e mais 2 itens foram removidos do carrinho porque estão indisponíveis.",
            {
                className: "warning",
                duration: 5000,
                fadeDuration: 300,
            },
        );
    });

    it("sends the resolved package on the next reconciliation", async () => {
        postMock
            .mockResolvedValueOnce({
                data: {
                    items: [{
                        index: 0,
                        resolved_quantidade: resolvedQuantidade,
                    }],
                },
            })
            .mockResolvedValueOnce({ data: { items: [] } });
        const item = makeProduto({ quantidade_produto: { ...quantidade, id: 11 } });
        const { store, reconciliarCarrinho } = await loadCartSync([item]);

        await expect(reconciliarCarrinho()).resolves.toBe(1);
        await expect(reconciliarCarrinho()).resolves.toBe(0);

        expect(postMock).toHaveBeenLastCalledWith("/api/carrinhos/validacoes", {
            produtos: [{
                ...item,
                quantidade_produto: resolvedQuantidade,
                desatualizado: false,
                desatualizado_motivo: undefined,
            }],
        });
        expect(store.getState().itens[0].desatualizado).toBe(false);
    });

    it("propagates axios errors", async () => {
        postMock.mockRejectedValueOnce(new Error("network"));
        const { reconciliarCarrinho } = await loadCartSync([makeProduto()]);

        await expect(reconciliarCarrinho()).rejects.toThrow("network");
    });
});

describe("store listener (re-preview após mudanças)", () => {
    const settle = async () => {
        await vi.advanceTimersByTimeAsync(500);
        await vi.dynamicImportSettled();
        await vi.advanceTimersByTimeAsync(0);
    };

    it("debounces 3 changeQuantidade into 1 POST", async () => {
        postMock.mockResolvedValue({ data: { code: "CART_VALIDATION_OK", items: [] } });
        const { store, carrinhoSlice } = await loadCartSync([makeProduto()]);
        vi.useFakeTimers();
        try {
            for (const q of [3, 4, 5]) {
                store.dispatch(carrinhoSlice.actions.changeQuantidade({ index: 0, quantidade: q }));
            }
            await settle();
            expect(postMock).toHaveBeenCalledTimes(1);
        } finally {
            vi.useRealTimers();
        }
    });

    it("does not POST on setItens nor on an empty cart", async () => {
        const { store, carrinhoSlice } = await loadCartSync([makeProduto()]);
        vi.useFakeTimers();
        try {
            store.dispatch(carrinhoSlice.actions.setItens({ itens: [makeProduto()] }));
            await settle();
            store.dispatch(carrinhoSlice.actions.removeItem({ index: 0 }));
            await settle();
            expect(postMock).not.toHaveBeenCalled();
        } finally {
            vi.useRealTimers();
        }
    });

    it("clears brinde and rethrows when the validation request fails", async () => {
        postMock.mockRejectedValue(new Error("network"));
        const { store, carrinhoSlice, reconciliarCarrinho } = await loadCartSync([makeProduto()]);
        store.dispatch(carrinhoSlice.actions.setBrinde({ brinde: { brinde_id: 1, nome: "x", produto: null, quantidade: 1 } }));

        await expect(reconciliarCarrinho()).rejects.toThrow("network");
        expect(store.getState().brinde).toBeNull();
    });

    it("persists only the items to localStorage", async () => {
        const { store, carrinhoSlice } = await loadCartSync([makeProduto()]);
        store.dispatch(carrinhoSlice.actions.setBrinde({ brinde: { brinde_id: 1, nome: "x", produto: null, quantidade: 1 } }));
        store.dispatch(carrinhoSlice.actions.setItens({ itens: [makeProduto()] }));

        expect(Object.keys(JSON.parse(localStorage.getItem("@universal:carrinho") || "{}"))).toEqual(["itens"]);
    });
});
