import { act } from "react-dom/test-utils";
import { createRoot, Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const GRUPOS = [
    { chave: "1-1", label: "Unidade", produtos: 3, com_riscado: 2 },
    { chave: "2-5", label: "Embalagem com 5 unidades", produtos: 2, com_riscado: 0 },
];
// Com preço, a prévia diz que altera 3, em 2 páginas; `falhar` faz a próxima prévia dar erro.
const servidor = vi.hoisted(() => ({ falhar: false, alterar: 3, corpos: [] as any[] }));
vi.mock("@cms/api", () => ({
    default: {
        post: vi.fn(async (_url: string, corpo: any) => {
            servidor.corpos.push(corpo);
            if (servidor.falhar) throw new Error("rede");
            const base = { selecionados: 3, grupos: GRUPOS };
            if (corpo.preco === undefined) return { data: base };
            const pagina = corpo.pagina ?? 1;
            return {
                data: {
                    ...base,
                    alterar: servidor.alterar,
                    fora: { sem_embalagem: 3 - servidor.alterar, sem_mudanca: 0 },
                    itens: [{ produto_id: pagina, title: `Produto da página ${pagina}`, embalagem: "Unidade", antes: 20, depois: corpo.preco, riscado_antes: 25, riscado_depois: corpo.prev_price }],
                    paginacao: { pagina, ultima_pagina: 2, por_pagina: 10, total: 11 },
                },
            };
        }),
    },
}));

import Swal from "sweetalert2";
import { AlterarPreco } from "./AlterarPreco";

describe("<AlterarPreco /> (#166)", () => {
    let host: HTMLDivElement;
    let root: Root;

    beforeEach(async () => {
        servidor.falhar = false;
        servidor.corpos = [];
        host = document.createElement("div");
        document.body.appendChild(host);
        root = createRoot(host);
        await act(async () => {
            root.render(
                <MemoryRouter>
                    <AlterarPreco selecao={{ ids: [1, 2, 3] }} todosDoFiltro={false} filtros={[]} onFechar={vi.fn()} onAlterado={vi.fn()} />
                </MemoryRouter>
            );
        });
        await act(() => new Promise((r) => setTimeout(r, 10))); // a 1ª prévia (grupos)
    });
    afterEach(() => {
        act(() => root.unmount());
        host.remove();
    });

    const campo = (rotulo: string) => host.querySelector<HTMLInputElement>(`input[aria-label="${rotulo}"]`);
    const digitar = (rotulo: string, texto: string) =>
        act(() => {
            const c = campo(rotulo)!;
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, "value")!.set!.call(c, texto);
            c.dispatchEvent(new Event("input", { bubbles: true }));
        });
    const promocional = () => host.querySelector<HTMLInputElement>(".preco-massa__promocional input")!;
    const botaoAlterar = () => [...host.querySelectorAll<HTMLButtonElement>(".preco-massa__acoes button")].at(-1)!;
    const esperarPrevia = () => act(() => new Promise((r) => setTimeout(r, 350)));

    it("sem preço, a prévia não aparece; o promocional é um switch, sem aviso de riscado", () => {
        expect(host.querySelector(".preco-massa__previa")).toBeNull();
        expect(host.textContent).not.toContain("Preencha");
        expect(host.textContent).not.toContain("perde");
        expect(promocional().getAttribute("role")).toBe("switch");
        expect(promocional().checked).toBe(false);
        // O texto visível nomeia o switch: clicar nele alterna.
        act(() => host.querySelector<HTMLElement>(".preco-massa__promocional .switch__texto")!.click());
        expect(promocional().checked).toBe(true);
    });

    it("contagem numa linha só, com a seleção como base e o motivo de quem fica de fora", async () => {
        servidor.alterar = 2;
        digitar("Novo preço (R$)", "12");
        await esperarPrevia();
        expect(host.querySelector(".preco-massa__contagem")?.textContent).toBe("2 de 3 produtos serão alterados");
        expect(host.querySelector(".preco-massa__fora")?.textContent).toBe("1 não tem Unidade");
        servidor.alterar = 3;
    });

    it("o checkbox fica acima dos preços e abre o de/para na mesma linha", () => {
        const promo = host.querySelector(".preco-massa__promocional")!;
        const precos = host.querySelector(".preco-massa__precos")!;
        expect(promo.compareDocumentPosition(precos) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        expect(precos.textContent).toBe("Novo preçoR$");
        act(() => promocional().click());
        expect(host.querySelector(".preco-massa__precos")!.textContent).toBe("De R$por R$");
        expect(host.querySelectorAll(".preco-massa__precos input")).toHaveLength(2);
    });

    it("promocional abre o preço antigo no formato de/para e exige antigo > novo", async () => {
        expect(campo("Preço antigo (R$)")).toBeNull();
        act(() => promocional().click());
        expect(host.querySelector(".preco-massa__precos")!.textContent).toContain("De R$");
        expect(host.querySelector(".preco-massa__precos")!.textContent).toContain("por R$");

        digitar("Novo preço (R$)", "15,90");
        digitar("Preço antigo (R$)", "10");
        expect(host.textContent).toContain("O preço antigo tem de ser maior que o novo.");
        expect(host.querySelector(".preco-massa__previa")).toBeNull();

        digitar("Preço antigo (R$)", "29,90");
        await esperarPrevia();
        expect(servidor.corpos.at(-1)).toMatchObject({ embalagem: "1-1", preco: 15.9, prev_price: 29.9, pagina: 1 });
        expect(host.querySelector(".preco-massa__contagem")?.textContent).toBe("3 produtos serão alterados");
        expect(host.querySelector("td.preco-massa__depois")?.textContent).toContain("R$ 29,90");
    });

    it("pagina a lista no servidor", async () => {
        digitar("Novo preço (R$)", "12");
        await esperarPrevia();
        expect(host.querySelector(".preco-massa__paginacao")?.textContent).toContain("Página 1 de 2");
        expect(host.querySelector(".preco-massa__lista")?.textContent).toContain("Produto da página 1");

        const proxima = [...host.querySelectorAll<HTMLButtonElement>(".preco-massa__paginacao button")].at(-1)!;
        act(() => proxima.click());
        await esperarPrevia();
        expect(servidor.corpos.at(-1)).toMatchObject({ pagina: 2 });
        expect(host.querySelector(".preco-massa__lista")?.textContent).toContain("Produto da página 2");
        expect(botaoAlterar().disabled).toBe(false); // trocar de página não invalida a prévia
    });

    it("sem promoção, o Depois mostra só o preço novo", async () => {
        digitar("Novo preço (R$)", "12");
        await esperarPrevia();
        const depois = host.querySelector("td.preco-massa__depois")!;
        expect(depois.querySelector("s")).toBeNull();
        expect(depois.textContent?.trim()).toBe("R$ 12,00");
        expect(host.querySelector("td.preco-massa__antes s")?.textContent).toBe("R$ 25,00");
    });

    it("o botão só libera com a prévia do formulário atual, não com uma velha", async () => {
        digitar("Novo preço (R$)", "12");
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(false);
        expect(botaoAlterar().textContent).toBe("Alterar 3 produtos");

        // Mudou o preço: a prévia de 12 não vale para 120 até a nova chegar.
        digitar("Novo preço (R$)", "120");
        expect(botaoAlterar().disabled).toBe(true);
        expect(botaoAlterar().textContent).toBe("Calculando…");
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(false);

        // Mudou de novo e a prévia nova falhou: continua desabilitado.
        servidor.falhar = true;
        digitar("Novo preço (R$)", "130");
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(true);
        expect(host.textContent).toContain("Não foi possível calcular a prévia");
    });

    it("todos do filtro, sem filtro, mas só parte muda: a confirmação diz N, não a loja inteira", async () => {
        act(() => root.render(
            <MemoryRouter>
                <AlterarPreco selecao={{ todos: true }} todosDoFiltro filtros={[]} onFechar={vi.fn()} onAlterado={vi.fn()} />
            </MemoryRouter>
        ));
        digitar("Novo preço (R$)", "12");
        await esperarPrevia();
        // A prévia do mock: 3 selecionados, 3 mudam → loja inteira. Com 2 mudando, não pode dizer "todos".
        servidor.alterar = 2;
        digitar("Novo preço (R$)", "13");
        await esperarPrevia();
        const fire = vi.spyOn(Swal, "fire").mockReturnValue(new Promise(() => {}) as any);
        act(() => botaoAlterar().click());
        const opcoes = fire.mock.calls[0][0] as any;
        expect(opcoes.html.textContent).toBe('Vai modificar o preço de 2 produtos, na opção "Unidade".');
        expect(opcoes.inputPlaceholder).toBe("digite 2");
        fire.mockRestore();
        servidor.alterar = 3;
    });

    it("botões à direita, com o Cancelar no estilo cinza claro (default)", () => {
        const [cancelar] = host.querySelectorAll<HTMLButtonElement>(".preco-massa__acoes button");
        expect(cancelar.textContent).toBe("Cancelar");
        expect(cancelar.className).toContain("button--default");
    });
});
