import { beforeEach, describe, expect, it, vi } from "vitest";

const get = vi.hoisted(() => vi.fn());
vi.mock("axios", () => ({ default: { get } }));

import { alternar, corClara, iniciarFiltros, parametros, podarCascata, secoesVisiveis, type Faceta } from "./filtros";

const op = (slug: string, label: string, parent_slug: string | null = null, hex?: string) => ({
    slug, label, parent_slug, metadata: hex ? { hex } : null,
});
const FACETAS: Faceta[] = [
    { slug: "tipo_produto", label: "Tipo de produto", depends_on: null, render_type: "default", options: [op("protetores", "Protetores")] },
    { slug: "marca_moto", label: "Marca da moto", depends_on: null, render_type: "default", options: [op("honda", "Honda"), op("yamaha", "Yamaha")] },
    { slug: "modelo_moto", label: "Modelo da moto", depends_on: "marca_moto", render_type: "default", options: [op("biz", "Biz", "honda"), op("pop", "Pop", "honda"), op("fazer", "Fazer", "yamaha")] },
    { slug: "cilindrada", label: "Cilindrada", depends_on: "modelo_moto", render_type: "default", options: [op("125", "125")] },
    { slug: "cor", label: "Cor", depends_on: null, render_type: "color_swatch", options: [op("vermelho", "Vermelho", null, "#d92828")] },
    { slug: "ano", label: "Ano", depends_on: "cilindrada", render_type: "year_range", options: [op("ate-2017", "Até 2017")] },
];

describe("regras puras (as mesmas do app)", () => {
    it("tirar a marca tira modelo e cilindrada em cascata", () => {
        const sel = { marca_moto: ["honda"], modelo_moto: ["biz"], cilindrada: ["125"], cor: ["vermelho"] };
        expect(podarCascata(alternar(sel, "marca_moto", "honda"), FACETAS)).toEqual({ cor: ["vermelho"] });
    });

    it("seção dependente só aparece com o pai escolhido", () => {
        expect(secoesVisiveis(FACETAS, {}).map((f) => f.slug)).toEqual(["tipo_produto", "marca_moto", "cor"]);
        expect(secoesVisiveis(FACETAS, { marca_moto: ["honda"] }).map((f) => f.slug)).toEqual(["tipo_produto", "marca_moto", "modelo_moto", "cor"]);
    });

    it("cor clara pela luminância: ✓ escuro em Branco e Dourado, claro em Preto e Vermelho", () => {
        expect(["#f5f5f5", "#c9a227", "#e8c528", "#ffffff"].map(corClara)).toEqual([true, true, true, true]);
        expect(["#1a1a1a", "#d92828", "#2367d1", "inválido"].map(corClara)).toEqual([false, false, false, false]);
    });

    it("parâmetros seguem o contrato filtros[faceta][]=slug com o contexto da tela", () => {
        expect(parametros({ categoria_slug: "protetores" }, { marca_moto: ["honda", "yamaha"] }).toString())
            .toBe("categoria_slug=protetores&filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmarca_moto%5D%5B%5D=yamaha&preview_limit=1");
    });
});

describe("drawer", () => {
    let painel: HTMLDialogElement;
    let abrir: HTMLButtonElement;

    const montar = (filtros = {}, contexto = {}) => {
        document.body.innerHTML = `<button class="filtros__abrir"></button>
            <dialog id="filtros-painel" data-filtros='${JSON.stringify(filtros)}' data-contexto='${JSON.stringify(contexto)}'>
            <form><button type="button" class="filtros__fechar"></button><div class="filtros__secoes"></div>
            <button type="button" class="filtros__limpar"></button><button type="submit" class="filtros__ver">Ver produtos</button></form></dialog>`;
        painel = document.querySelector("dialog")!;
        painel.showModal = vi.fn();
        painel.close = vi.fn();
        abrir = document.querySelector(".filtros__abrir")!;
        iniciarFiltros(painel, abrir);
    };
    const contagem = (total: number, opcoes: Record<string, Record<string, number>> = {}) => ({
        data: { data: { total, filtros: Object.entries(opcoes).map(([slug, o]) => ({ slug, options: Object.entries(o).map(([s, t]) => ({ slug: s, total: t })) })) } },
    });
    const abrirETerminar = async () => {
        abrir.click();
        await vi.runAllTimersAsync();
    };
    const marcar = async (faceta: string, slug: string) => {
        const input = painel.querySelector<HTMLInputElement>(`input[name="filtros[${faceta}][]"][value="${slug}"]`)!;
        input.checked = !input.checked;
        input.dispatchEvent(new Event("change", { bubbles: true }));
        await vi.runAllTimersAsync();
    };

    beforeEach(() => {
        vi.useFakeTimers();
        get.mockReset();
        get.mockImplementation(async (url: string) => (url.includes("facetas") ? { data: { data: FACETAS } } : contagem(7, { marca_moto: { honda: 5, yamaha: 0 } })));
    });

    it("abre com a seleção da URL, mostra contagem por opção, desabilita opção sem produto e o total no botão", async () => {
        montar({ marca_moto: ["honda"] }, { categoria_slug: "protetores" });
        await abrirETerminar();

        expect(painel.showModal).toHaveBeenCalled();
        expect(get).toHaveBeenCalledWith("/api/categorias/contagens?categoria_slug=protetores&filtros%5Bmarca_moto%5D%5B%5D=honda&preview_limit=1");
        const honda = painel.querySelector<HTMLInputElement>('input[value="honda"]')!;
        expect(honda.checked).toBe(true);
        expect(honda.closest("label")!.textContent).toContain("(5)");
        const yamaha = painel.querySelector<HTMLInputElement>('input[value="yamaha"]')!;
        expect(yamaha.getAttribute("aria-disabled")).toBe("true");
        yamaha.click(); // sem produto: não marca
        expect(yamaha.checked).toBe(false);
        // Dentro de uma categoria, a seção "Tipo de produto" não aparece.
        expect(painel.querySelector('input[name="filtros[tipo_produto][]"]')).toBeNull();
        expect(painel.querySelector(".filtros__ver")!.textContent).toBe("Ver 7 produtos");
        expect(painel.querySelector(".filtros__amostra")!.getAttribute("style")).toContain("#d92828");
    });

    it("modelo: lista só os da marca escolhida e filtra pela busca, sem perder o marcado escondido", async () => {
        montar({ marca_moto: ["honda"], modelo_moto: ["biz"] });
        await abrirETerminar();

        const visiveis = () => [...painel.querySelectorAll<HTMLLabelElement>(".filtros__linha:not([hidden])")].map((l) => l.textContent!.trim());
        expect(visiveis()).toEqual(["Biz", "Pop"]);

        const busca = painel.querySelector<HTMLInputElement>(".filtros__busca")!;
        busca.value = "po";
        busca.dispatchEvent(new Event("input", { bubbles: true }));
        expect(visiveis()).toEqual(["Pop"]);
        expect(painel.querySelector<HTMLInputElement>('input[value="biz"]')!.checked).toBe(true); // vai no submit

        const nova = painel.querySelector<HTMLInputElement>(".filtros__busca")!; // redesenhou: o campo é outro
        expect(nova.value).toBe("po");
        nova.value = "xyz";
        nova.dispatchEvent(new Event("input", { bubbles: true }));
        expect(painel.querySelector(".filtros__aviso")!.textContent).toBe("Nenhum modelo para “xyz”");
    });

    it("desmarcar a marca some com modelo e cilindrada e reconta; Limpar tudo zera", async () => {
        montar({ marca_moto: ["honda"], modelo_moto: ["biz"], cilindrada: ["125"] });
        await abrirETerminar();
        expect(painel.querySelector('input[name="filtros[cilindrada][]"]')).not.toBeNull();

        await marcar("marca_moto", "honda");
        expect(painel.querySelector('input[name="filtros[modelo_moto][]"]')).toBeNull();
        expect(painel.querySelector('input[name="filtros[cilindrada][]"]')).toBeNull();
        expect(get).toHaveBeenLastCalledWith("/api/categorias/contagens?preview_limit=1");

        await marcar("cor", "vermelho");
        expect(painel.querySelector<HTMLButtonElement>(".filtros__limpar")!.disabled).toBe(false);
        painel.querySelector<HTMLButtonElement>(".filtros__limpar")!.click();
        await vi.runAllTimersAsync();
        expect(painel.querySelectorAll("input:checked")).toHaveLength(0);
        expect(painel.querySelector<HTMLButtonElement>(".filtros__limpar")!.disabled).toBe(true);
    });

    it("o que vai no submit (GET) é exatamente a seleção, no contrato da URL", async () => {
        montar();
        await abrirETerminar();
        await marcar("marca_moto", "honda");
        await marcar("modelo_moto", "pop");

        const dados = new URLSearchParams(new FormData(painel.querySelector("form")!) as any).toString();
        expect(dados).toBe("filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmodelo_moto%5D%5B%5D=pop");
    });

    it("fora de categoria mostra Tipo de produto; ao fechar, o foco volta ao botão Filtros", async () => {
        montar();
        await abrirETerminar();
        expect(painel.querySelector('input[name="filtros[tipo_produto][]"]')).not.toBeNull();

        painel.dispatchEvent(new Event("close"));
        expect(document.activeElement).toBe(abrir);
    });

    it("resposta velha de contagem não sobrescreve a nova", async () => {
        montar();
        let soltarVelha!: (v: unknown) => void;
        get.mockImplementation(async (url: string) => (url.includes("facetas") ? { data: { data: FACETAS } } : contagem(9)));
        await abrirETerminar();
        get.mockImplementationOnce(() => new Promise((r) => (soltarVelha = r)));
        await marcar("marca_moto", "honda"); // fica pendurada
        await marcar("marca_moto", "yamaha"); // responde 9
        soltarVelha(contagem(1));
        await vi.runAllTimersAsync();
        expect(painel.querySelector(".filtros__ver")!.textContent).toBe("Ver 9 produtos");
    });
});
