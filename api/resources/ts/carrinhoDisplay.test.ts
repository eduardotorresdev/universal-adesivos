import { beforeEach, describe, expect, it, vi } from "vitest";
import { type Produto } from "./slices/carrinhoSlice";

const mocks = vi.hoisted(() => ({
    createApp: vi.fn(),
    mount: vi.fn(),
    reconciliarCarrinho: vi.fn(),
}));

vi.mock("vue", () => ({
    createApp: mocks.createApp,
}));

vi.mock("lodash", () => ({
    debounce: (callback: (...args: any[]) => any) => callback,
}));

vi.mock("./carrinhoSync", () => ({
    reconciliarCarrinho: mocks.reconciliarCarrinho,
}));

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
    quantidade: 2,
    quantidade_produto: quantidade,
    ...overrides,
});

beforeEach(() => {
    vi.resetModules();
    localStorage.clear();
    document.body.innerHTML = "";
    mocks.createApp.mockReset();
    mocks.mount.mockReset();
    mocks.reconciliarCarrinho.mockReset();
    mocks.reconciliarCarrinho.mockResolvedValue(0);
    mocks.createApp.mockReturnValue({ mount: mocks.mount });
});

describe("cart display totals", () => {
    it("calculates cart total by multiplying price by quantity and starts reconciliation", async () => {
        document.body.innerHTML = `<div id="carrinho"></div>`;
        await import("./carrinho");

        const options = mocks.createApp.mock.calls[0][0];
        const total = options.computed.total.call({
            carrinho: {
                itens: [
                    makeProduto({ quantidade: 2 }),
                    makeProduto({ id: 2, quantidade: 3, quantidade_produto: undefined as any }),
                ],
            },
        });

        expect(total).toMatch(/25,00/);
        expect(mocks.mount).toHaveBeenCalledWith(document.querySelector("#carrinho"));
        expect(mocks.reconciliarCarrinho).toHaveBeenCalled();
    });

    it("calculates cart button total by multiplying price by quantity", async () => {
        document.body.innerHTML = `
            <div class="button-carrinho__count">1</div>
            <div class="button-carrinho__price">1</div>
            <div id="carrinho__button"></div>
        `;
        await import("./carrinhoButton");

        const options = mocks.createApp.mock.calls[0][0];
        const total = options.computed.total.call({
            carrinho: {
                itens: [
                    makeProduto({ quantidade: 4 }),
                    makeProduto({ id: 2, quantidade: 3, quantidade_produto: undefined as any }),
                ],
            },
        });

        expect(total).toMatch(/50,00/);
        expect(mocks.mount).toHaveBeenCalledWith(document.querySelector("#carrinho__button"));
    });
});
