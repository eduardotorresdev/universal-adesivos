import { describe, expect, it, vi } from "vitest";

vi.mock("./store", () => ({ default: { getState: () => ({ itens: [] }), subscribe: vi.fn() } }));

import { avisarAdicionado, marcarCards, quantidadeNoCarrinho } from "./noCarrinho";

describe("Adicionar sem sair da lista", () => {
    it("soma a quantidade das linhas do mesmo produto (uma por embalagem)", () => {
        expect(quantidadeNoCarrinho([{ id: 7, quantidade: 2 }, { id: 9, quantidade: 5 }, { id: 7, quantidade: 1 }], 7)).toBe(3);
        expect(quantidadeNoCarrinho([], 7)).toBe(0);
    });

    it("o card no carrinho mostra ✓ No carrinho (n); fora dele, volta ao Adicionar", () => {
        document.body.innerHTML = `<ul><li class="produtos__item" data-produto-id="7"><button class="produto__action"><span class="produto__action-no-carrinho"></span></button></li>
            <li class="produtos__item" data-produto-id="8"><button class="produto__action"><span class="produto__action-no-carrinho"></span></button></li></ul>`;
        marcarCards([{ id: 7, quantidade: 2 }]);
        const [a, b] = document.querySelectorAll<HTMLElement>(".produtos__item");
        expect(a.classList.contains("produto--no-carrinho")).toBe(true);
        expect(a.textContent!.trim()).toBe("✓ No carrinho (2)");
        expect(b.classList.contains("produto--no-carrinho")).toBe(false);

        marcarCards([]);
        expect(a.classList.contains("produto--no-carrinho")).toBe(false);
        expect(a.textContent!.trim()).toBe("");
    });

    it("o aviso anuncia a inclusão, Ver carrinho abre o painel, e some sozinho", () => {
        vi.useFakeTimers();
        document.body.innerHTML = `<aside class="carrinho"></aside>`;
        avisarAdicionado();
        const aviso = document.querySelector<HTMLElement>(".aviso-carrinho")!;
        expect(aviso.getAttribute("role")).toBe("status");
        expect(aviso.textContent).toContain("✓ Adicionado ao carrinho");
        aviso.querySelector("button")!.click();
        expect(document.querySelector(".carrinho")!.classList.contains("carrinho--open")).toBe(true);
        expect(aviso.hidden).toBe(true);

        avisarAdicionado();
        expect(document.querySelectorAll(".aviso-carrinho")).toHaveLength(1);
        vi.advanceTimersByTime(5000);
        expect(aviso.hidden).toBe(true);
    });
});
