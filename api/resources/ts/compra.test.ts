import { beforeEach, describe, expect, it, vi } from "vitest";
import { type Produto } from "./slices/carrinhoSlice";

const mocks = vi.hoisted(() => ({
    validate: vi.fn(),
    bindValidator: vi.fn(),
    reconciliarCarrinho: vi.fn(),
    swalFire: vi.fn(),
    axiosPost: vi.fn(),
    isAxiosError: vi.fn(),
    redirectTo: vi.fn(),
    toastShow: vi.fn(),
}));

vi.mock("./validators", () => ({
    bindValidator: mocks.bindValidator,
}));

vi.mock("./carrinhoSync", () => ({
    reconciliarCarrinho: mocks.reconciliarCarrinho,
}));

vi.mock("./navigation", () => ({
    redirectTo: mocks.redirectTo,
}));

vi.mock("sweetalert2", () => ({
    default: {
        fire: mocks.swalFire,
    },
}));

vi.mock("vanilla-toast/vanilla-toast", () => ({
    default: { show: mocks.toastShow },
}));

vi.mock("axios", () => ({
    default: {
        post: mocks.axiosPost,
        isAxiosError: mocks.isAxiosError,
    },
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

const flushPromises = async () => {
    // A cadeia de promises do checkout é longa; dois ticks fixos falhavam sob carga (flaky).
    for (let i = 0; i < 20; i++) await new Promise((resolve) => setTimeout(resolve, 0));
};

const renderCheckout = (options: { usuarioId?: string; itens?: Produto[] } = {}) => {
    localStorage.setItem("@universal:carrinho", JSON.stringify({
        itens: options.itens ?? [makeProduto()],
    }));

    document.body.innerHTML = `
        <form class="compra__form">
            ${options.usuarioId ? `<input name="usuario_id" value="${options.usuarioId}">` : ""}
            <input name="nome" value="Cliente Teste">
            <input name="telefone" value="123">
        </form>
        <button class="compra__action" type="button">Finalizar</button>
        <span class="compra__quantidade"></span>
        <span class="compra__total"></span>
    `;
};

const submitCheckout = async () => {
    document.querySelector<HTMLFormElement>(".compra__form")?.dispatchEvent(new Event("submit", {
        cancelable: true,
    }));
    await flushPromises();
};

beforeEach(() => {
    vi.resetModules();
    vi.restoreAllMocks();
    localStorage.clear();
    sessionStorage.clear();
    mocks.toastShow.mockReset();
    document.body.innerHTML = "";
    mocks.validate.mockReset();
    mocks.bindValidator.mockReset();
    mocks.reconciliarCarrinho.mockReset();
    mocks.swalFire.mockReset();
    mocks.axiosPost.mockReset();
    mocks.isAxiosError.mockReset();
    mocks.redirectTo.mockReset();
    mocks.validate.mockReturnValue(true);
    mocks.bindValidator.mockReturnValue({ validate: mocks.validate });
    mocks.reconciliarCarrinho.mockResolvedValue(0);
    mocks.swalFire.mockResolvedValue({ isConfirmed: true });
    mocks.axiosPost.mockResolvedValue({});
    mocks.isAxiosError.mockReturnValue(false);
});

describe("compra checkout flow", () => {
    it("stops before confirmation when form validation fails", async () => {
        renderCheckout();
        mocks.validate.mockReturnValue(false);
        await import("./compra");

        await submitCheckout();

        expect(mocks.swalFire).not.toHaveBeenCalled();
        expect(mocks.axiosPost).not.toHaveBeenCalled();
    });

    it("stops checkout when confirmation is cancelled", async () => {
        renderCheckout();
        mocks.swalFire.mockResolvedValueOnce({ isConfirmed: false });
        await import("./compra");

        await submitCheckout();

        expect(mocks.reconciliarCarrinho).toHaveBeenCalledTimes(1);
        expect(mocks.axiosPost).not.toHaveBeenCalled();
    });

    it("posts a confirmed guest checkout with latest store items and clears the cart", async () => {
        renderCheckout();
        const { default: store } = await import("./store");
        await import("./compra");

        await submitCheckout();

        expect(mocks.reconciliarCarrinho).toHaveBeenCalled();
        expect(mocks.axiosPost).toHaveBeenCalledWith("/api/pedidos", {
            produtos: [makeProduto()],
            nome: "Cliente Teste",
            telefone: "123",
        }, {
            withCredentials: true,
        });
        expect(store.getState().itens).toEqual([]);
        expect(mocks.redirectTo).toHaveBeenCalledWith("/pedido-realizado");
        expect(document.querySelector(".compra__action")?.classList.contains("button--loading")).toBe(false);
    });

    it("posts usuario_id for authenticated checkout", async () => {
        renderCheckout({ usuarioId: "42" });
        await import("./compra");

        await submitCheckout();

        expect(mocks.axiosPost).toHaveBeenCalledWith("/api/pedidos", {
            produtos: [makeProduto()],
            usuario_id: "42",
        }, {
            withCredentials: true,
        });
    });

    it("reconciles again and warns without clearing or redirecting on stale 422", async () => {
        renderCheckout();
        const staleError = {
            response: {
                status: 422,
                data: {
                    code: "CART_ITEM_STALE_QUANTIDADE",
                    message: "Produto desatualizado",
                },
            },
        };
        mocks.axiosPost.mockRejectedValueOnce(staleError);
        mocks.isAxiosError.mockReturnValue(true);
        const { default: store } = await import("./store");
        await import("./compra");

        await submitCheckout();

        expect(mocks.reconciliarCarrinho).toHaveBeenCalledTimes(3);
        expect(mocks.swalFire).toHaveBeenLastCalledWith({
            icon: "warning",
            title: "Produtos atualizados",
            text: "Produto desatualizado",
            confirmButtonText: "Entendi",
        });
        expect(store.getState().itens).toHaveLength(1);
        expect(mocks.redirectTo).not.toHaveBeenCalled();
        expect(document.querySelector(".compra__action")?.classList.contains("button--loading")).toBe(false);
    });

    it("logs generic API errors and removes loading state", async () => {
        renderCheckout();
        const error = new Error("api");
        const logSpy = vi.spyOn(console, "log").mockImplementation(() => undefined);
        mocks.axiosPost.mockRejectedValueOnce(error);
        await import("./compra");

        await submitCheckout();

        expect(logSpy).toHaveBeenCalledWith(error);
        expect(document.querySelector(".compra__action")?.classList.contains("button--loading")).toBe(false);
    });

    it("clicking the action dispatches form submit", async () => {
        renderCheckout();
        mocks.validate.mockReturnValue(false);
        await import("./compra");

        document.querySelector<HTMLButtonElement>(".compra__action")?.click();
        await flushPromises();

        expect(mocks.validate).toHaveBeenCalled();
    });

    it("updates the summary using item quantity and treats missing packages as zero", async () => {
        renderCheckout({
            itens: [
                makeProduto({ quantidade: 3 }),
                makeProduto({ id: 2, quantidade: 10, quantidade_produto: undefined as any }),
            ],
        });

        await import("./compra");

        expect(document.querySelector(".compra__quantidade")?.textContent).toBe("Quantidade de itens: 2");
        expect(document.querySelector(".compra__total")?.textContent).toMatch(/37,50/);
    });
});

describe("aviso de brinde esgotado", () => {
    const brinde = { brinde_id: 1, nome: "Regra interna", produto: { id: 98, title: "Grampo 8/6" }, quantidade: 1 };
    const aviso = "O brinde Grampo 8/6 não está mais disponível e não entrou no seu pedido. O pedido foi registrado normalmente.";

    it("guarda o aviso quando o store tinha brinde e o pedido veio sem", async () => {
        renderCheckout();
        mocks.axiosPost.mockResolvedValue({ data: { id: 5, brinde: null } });
        const { default: store } = await import("./store");
        const { default: carrinhoSlice } = await import("./slices/carrinhoSlice");
        store.dispatch(carrinhoSlice.actions.setBrinde({ brinde }));
        await import("./compra");

        await submitCheckout();

        expect(mocks.redirectTo).toHaveBeenCalledWith("/pedido-realizado");
        expect(sessionStorage.getItem("@universal:aviso-brinde")).toBe(aviso);
    });

    it.each([1, 2])("não avisa quando veio brinde (brinde_id %i)", async (brindeId) => {
        renderCheckout();
        mocks.axiosPost.mockResolvedValue({ data: { id: 5, brinde: { brinde_id: brindeId } } });
        const { default: store } = await import("./store");
        const { default: carrinhoSlice } = await import("./slices/carrinhoSlice");
        store.dispatch(carrinhoSlice.actions.setBrinde({ brinde }));
        await import("./compra");

        await submitCheckout();

        expect(sessionStorage.getItem("@universal:aviso-brinde")).toBeNull();
    });

    it("mostra o aviso guardado na página seguinte e o consome", async () => {
        sessionStorage.setItem("@universal:aviso-brinde", aviso);
        await import("./compra");

        expect(mocks.toastShow).toHaveBeenCalledWith(aviso, expect.objectContaining({ className: "warning" }));
        expect(sessionStorage.getItem("@universal:aviso-brinde")).toBeNull();
    });
});
