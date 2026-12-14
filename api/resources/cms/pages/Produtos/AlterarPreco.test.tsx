import { act } from "react-dom/test-utils";
import { createRoot, Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const GRUPOS = [
    { chave: "1-1", label: "Unidade", produtos: 3 },
    { chave: "2-5", label: "Embalagem com 5 unidades", produtos: 2 },
];
// Com valor, a prévia diz que altera 3; `falhar` faz a próxima prévia dar erro.
const servidor = vi.hoisted(() => ({ falhar: false }));
vi.mock("@cms/api", () => ({
    default: {
        post: vi.fn(async (_url: string, corpo: any) => {
            if (servidor.falhar) throw new Error("rede");
            const base = { selecionados: 3, grupos: GRUPOS };
            return { data: corpo.valor === undefined ? base : { ...base, alterar: 3, fora: { sem_embalagem: 0, nao_positivo: 0, acima_do_maximo: 0, sem_mudanca: 0 }, exemplos: [] } };
        }),
    },
}));

import { AlterarPreco } from "./AlterarPreco";

describe("<AlterarPreco /> (#166)", () => {
    let host: HTMLDivElement;
    let root: Root;

    beforeEach(async () => {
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

    const radio = (valor: string) => host.querySelector<HTMLInputElement>(`input[name="modo"][value="${valor}"]`)!;
    const select = () => host.querySelector<HTMLSelectElement>("select")!;
    const escolher = (valor: string) =>
        act(() => {
            const s = select();
            Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, "value")!.set!.call(s, valor);
            s.dispatchEvent(new Event("change", { bubbles: true }));
        });

    const digitar = (texto: string) =>
        act(() => {
            const campo = host.querySelector<HTMLInputElement>(".preco-massa__valor input")!;
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, "value")!.set!.call(campo, texto);
            campo.dispatchEvent(new Event("input", { bubbles: true }));
        });
    const botaoAlterar = () => [...host.querySelectorAll<HTMLButtonElement>(".preco-massa__acoes button")].at(-1)!;
    const esperarPrevia = () => act(() => new Promise((r) => setTimeout(r, 350)));

    it("o botão só libera com a prévia do formulário atual, não com uma velha", async () => {
        servidor.falhar = false;
        digitar("12");
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(false);
        expect(botaoAlterar().textContent).toBe("Alterar 3 produtos");

        // Mudou o valor: a prévia de 12 não vale para 120 até a nova chegar.
        digitar("120");
        expect(botaoAlterar().disabled).toBe(true);
        expect(botaoAlterar().textContent).toBe("Calculando…");
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(false);

        // Mudou o modo e a prévia nova falhou: continua desabilitado.
        servidor.falhar = true;
        act(() => radio("valor").click());
        expect(botaoAlterar().disabled).toBe(true);
        await esperarPrevia();
        expect(botaoAlterar().disabled).toBe(true);
        expect(host.textContent).toContain("Não foi possível calcular a prévia");
        servidor.falhar = false;
    });

    it("\"Todas as embalagens\" só aparece no ± %", () => {
        const opcoes = () => [...select().options].map((o) => o.value);
        expect(opcoes()).toEqual(["1-1", "2-5"]);

        act(() => radio("percentual").click());
        expect(opcoes()).toEqual(["1-1", "2-5", "todas"]);
    });

    it("com \"Todas as embalagens\", Definir e ± R$ ficam desabilitados e o ± % fica marcado", () => {
        act(() => radio("percentual").click());
        escolher("todas");

        expect(select().value).toBe("todas");
        expect(radio("percentual").checked).toBe(true);
        expect(radio("definir").disabled).toBe(true);
        expect(radio("valor").disabled).toBe(true);

        // Voltando para um grupo, os outros modos liberam.
        escolher("2-5");
        expect(radio("definir").disabled).toBe(false);
        expect(radio("valor").disabled).toBe(false);
    });
});
