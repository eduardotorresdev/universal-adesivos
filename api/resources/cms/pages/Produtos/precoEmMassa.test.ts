import Swal from "sweetalert2";
import { afterAll, afterEach, beforeAll, describe, expect, it } from "vitest";
import { confirmacaoDigitada, confirmacaoSimples, descreverFiltros, descreverOperacao, lerValor, motivoFora, precisaDigitar } from "./precoEmMassa";

describe("confirmação do preço em massa (#166)", () => {
    // Mesmo preparo do confirmacaoEmMassa.test: jsdom sem layout e o timer de 10 ms do Swal.
    const original = Object.getOwnPropertyDescriptor(HTMLElement.prototype, "offsetWidth")!;
    beforeAll(() => Object.defineProperty(HTMLElement.prototype, "offsetWidth", { configurable: true, get: () => 100 }));
    afterAll(() => Object.defineProperty(HTMLElement.prototype, "offsetWidth", original));
    afterEach(async () => {
        Swal.close();
        await new Promise((r) => setTimeout(r, 10));
    });

    const digitar = (texto: string) => {
        const campo = Swal.getInput()!;
        campo.value = texto;
        campo.dispatchEvent(new Event("input"));
    };

    it("só libera o botão com o número certo digitado", async () => {
        Swal.fire(confirmacaoDigitada(312, ['Busca: "faixa"'], "−10% em todas as embalagens"));
        await new Promise((r) => setTimeout(r, 50));
        const botao = Swal.getConfirmButton()!;

        expect(botao.disabled).toBe(true);
        digitar("31");
        expect(botao.disabled).toBe(true);
        digitar("3120");
        expect(botao.disabled).toBe(true);
        digitar("312");
        expect(botao.disabled).toBe(false);
        digitar("");
        expect(botao.disabled).toBe(true);
    });

    it("abre com o foco em Cancelar e mostra os filtros ativos como texto", async () => {
        Swal.fire(confirmacaoDigitada(25, ['Busca: "<b>x</b>"', "Só os ativos"], "Preço R$ 12,50 em Unidade"));
        await new Promise((r) => setTimeout(r, 50));

        expect(document.activeElement).toBe(Swal.getCancelButton());
        expect(Swal.getTitle()?.textContent).toBe("Isso vai alterar 25 produtos");
        const itens = [...Swal.getHtmlContainer()!.querySelectorAll("li")].map((li) => li.textContent);
        expect(itens).toEqual(['Busca: "<b>x</b>"', "Só os ativos"]);
        expect(Swal.getHtmlContainer()!.querySelector("b")).toBeNull();
        expect(Swal.getHtmlContainer()!.querySelector(".preco-massa__operacao")?.textContent).toBe("Preço R$ 12,50 em Unidade");
    });

    it("até 20 selecionados à mão: confirmação simples, sem digitar", () => {
        expect(precisaDigitar(20, false)).toBe(false);
        expect(precisaDigitar(21, false)).toBe(true);
        expect(precisaDigitar(3, true)).toBe(true);
        expect(confirmacaoSimples(1, "+R$ 5,00 em Unidade")).toMatchObject({
            title: "Alterar o preço de 1 produto?",
            text: "+R$ 5,00 em Unidade. O preço novo vale na hora, no site e no app.",
            focusCancel: true,
        });
    });
});

describe("helpers do preço em massa", () => {
    it("lê o valor digitado em pt-BR", () => {
        expect(lerValor("12,50")).toBe(12.5);
        expect(lerValor("R$ 1.234,5")).toBe(1234.5);
        expect(lerValor("-10")).toBe(-10);
        expect(lerValor("9.99")).toBe(9.99);
        expect(lerValor("")).toBeNull();
        expect(lerValor("abc")).toBeNull();
    });

    it("descreve os filtros ativos", () => {
        const nomes = { categorias: [{ id: 3, rotulo: "Tanques" }], segmentos: [{ id: 7, nome: "Lojistas" }] };
        expect(descreverFiltros({ search: "faixa", categoria_no: "3", ativo: "true", segmento: 7 }, nomes)).toEqual([
            'Busca: "faixa"', "Categoria: Tanques", "Só os ativos", "Grupo: Lojistas",
        ]);
        expect(descreverFiltros({}, nomes)).toEqual(["Sem filtro: todos os produtos da loja"]);
    });
});

describe("motivos de ficar de fora (#166, UX)", () => {
    it("concorda no singular e no plural", () => {
        expect(motivoFora("nao_positivo", 1)).toBe("1 ficaria com preço ≤ R$ 0");
        expect(motivoFora("nao_positivo", 14)).toBe("14 ficariam com preço ≤ R$ 0");
        expect(motivoFora("acima_do_maximo", 2)).toBe("2 passariam de R$ 999.999,99");
        expect(motivoFora("sem_mudanca", 1)).toBe("1 já está nesse preço");
        expect(motivoFora("sem_mudanca", 3)).toBe("3 já estão nesse preço");
        expect(motivoFora("sem_embalagem", 5)).toBe("5 sem essa embalagem");
    });
});

describe("operação repetida na confirmação", () => {
    it("descreve modo, valor, embalagem e riscado", () => {
        expect(descreverOperacao("percentual", -10, null, false)).toBe("−10% em todas as embalagens");
        expect(descreverOperacao("definir", 12.5, "Embalagem com 10 unidades", true)).toBe(
            "Preço R$ 12,50 em Embalagem com 10 unidades, com o preço atual riscado"
        );
        expect(descreverOperacao("valor", 5, "Unidade", false)).toBe("+R$ 5,00 em Unidade");
    });
});
