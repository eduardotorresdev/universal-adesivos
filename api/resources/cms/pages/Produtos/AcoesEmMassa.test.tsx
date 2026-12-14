import { act } from "react-dom/test-utils";
import { createRoot, Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AcoesEmMassa } from "./AcoesEmMassa";

describe("<AcoesEmMassa /> (#97)", () => {
    let host: HTMLDivElement;
    let root: Root;
    const handlers = () => ({
        onSelecionarTodos: vi.fn(), onAtivar: vi.fn(), onDesativar: vi.fn(), onAlterarPreco: vi.fn(), onLimpar: vi.fn(),
    });

    const render = (props: Parameters<typeof AcoesEmMassa>[0]) =>
        act(() => root.render(<MemoryRouter><AcoesEmMassa {...props} /></MemoryRouter>));
    const botao = (texto: string) =>
        [...host.querySelectorAll("button")].find((b) => b.textContent?.includes(texto));

    beforeEach(() => {
        host = document.createElement("div");
        document.body.appendChild(host);
        root = createRoot(host);
    });
    afterEach(() => {
        act(() => root.unmount());
        host.remove();
    });

    it("não aparece sem seleção", () => {
        render({ selecionados: 0, totalDoFiltro: 30, todosDoFiltro: false, ...handlers() });
        expect(host.textContent).toBe("");
    });

    it("mostra quantos estão selecionados e dispara as ações", () => {
        const h = handlers();
        render({ selecionados: 3, totalDoFiltro: 30, todosDoFiltro: false, ...h });

        expect(host.textContent).toContain("3 produtos selecionados");
        act(() => botao("Selecionar todos os 30 do filtro")!.click());
        act(() => botao("Desativar")!.click());
        act(() => botao("Ativar")!.click());
        act(() => botao("Alterar preço")!.click());
        act(() => botao("Limpar seleção")!.click());

        expect(h.onSelecionarTodos).toHaveBeenCalledOnce();
        expect(h.onDesativar).toHaveBeenCalledOnce();
        expect(h.onAtivar).toHaveBeenCalledOnce();
        expect(h.onAlterarPreco).toHaveBeenCalledOnce();
        expect(h.onLimpar).toHaveBeenCalledOnce();
    });

    it("com todos do filtro já marcados, não oferece selecionar todos de novo", () => {
        render({ selecionados: 30, totalDoFiltro: 30, todosDoFiltro: true, ...handlers() });
        expect(host.textContent).toContain("30 produtos selecionados");
        expect(botao("Selecionar todos")).toBeUndefined();
    });
});
