import Swal from "sweetalert2";
import { afterAll, afterEach, beforeAll, describe, expect, it } from "vitest";
import {
    confirmacaoDigitada,
    confirmacaoSimples,
    contagem,
    descreverFiltros,
    erroDoPreco,
    lerValor,
    motivosDeFora,
    precisaDigitar,
    textoDaConfirmacao,
    tituloDaConfirmacao,
} from "./precoEmMassa";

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

    it("só libera o botão com o número certo digitado; a instrução vai no placeholder", async () => {
        Swal.fire(confirmacaoDigitada(312, tituloDaConfirmacao(15.9, null), textoDaConfirmacao(312, "Unidade", false), ['Busca: "faixa"']));
        await new Promise((r) => setTimeout(r, 50));
        const botao = Swal.getConfirmButton()!;

        expect(Swal.getInput()!.placeholder).toBe("digite 312");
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

    it("abre com o foco em Cancelar (secondary), à direita, e mostra os filtros como texto", async () => {
        Swal.fire(confirmacaoDigitada(25, tituloDaConfirmacao(15.9, 29.9), textoDaConfirmacao(25, "Unidade", false), ['Busca: "<b>x</b>"', "Só os ativos"]));
        await new Promise((r) => setTimeout(r, 50));

        expect(document.activeElement).toBe(Swal.getCancelButton());
        expect(Swal.getCancelButton()!.className).toContain("button--default");
        expect(Swal.getActions()!.className).toContain("confirmacao-massa__acoes--direita");
        // Promocional: o antigo riscado vem antes do novo.
        // O "de … por" só para o leitor de tela (o <s> não é anunciado).
        expect(Swal.getTitle()?.textContent).toBe("O preço vai mudar para de R$\u00a029,90 por R$\u00a015,90");
        expect([...Swal.getTitle()!.querySelectorAll(".sr-only")].map((s) => s.textContent)).toEqual(["de ", " por"]);
        expect(Swal.getTitle()?.querySelector("s")?.textContent).toBe("R$\u00a029,90");
        expect(Swal.getHtmlContainer()!.querySelector(".preco-massa__operacao")?.textContent).toBe(
            'Vai modificar o preço de 25 produtos, na opção "Unidade".'
        );
        const itens = [...Swal.getHtmlContainer()!.querySelectorAll("li")].map((li) => li.textContent);
        expect(itens).toEqual(['Busca: "<b>x</b>"', "Só os ativos"]);
        expect(Swal.getHtmlContainer()!.querySelector("b")).toBeNull();
    });

    it("sem filtro nenhum e todos mudam: avisa que é a loja inteira, sem lista de filtros", async () => {
        Swal.fire(confirmacaoDigitada(803, tituloDaConfirmacao(10, null), textoDaConfirmacao(803, "Unidade", true), []));
        await new Promise((r) => setTimeout(r, 50));

        expect(Swal.getHtmlContainer()!.textContent).toBe('Vai modificar o preço de todos os produtos da loja, na opção "Unidade".');
    });

    it("diz a embalagem e só fala em loja inteira quando é verdade", () => {
        expect(textoDaConfirmacao(12, "Embalagem com 5 unidades", false)).toBe(
            'Vai modificar o preço de 12 produtos, na opção "Embalagem com 5 unidades".'
        );
        expect(textoDaConfirmacao(1, "Unidade", false)).toBe('Vai modificar o preço de 1 produto, na opção "Unidade".');
    });

    it("até 20 selecionados à mão: confirmação simples, sem digitar", () => {
        expect(precisaDigitar(20, false)).toBe(false);
        expect(precisaDigitar(21, false)).toBe(true);
        expect(precisaDigitar(3, true)).toBe(true);
        const titulo = tituloDaConfirmacao(12.5, null);
        expect(titulo.textContent).toBe("O preço vai mudar para R$\u00a012,50");
        expect(titulo.querySelector("s")).toBeNull();
        expect(confirmacaoSimples(titulo, textoDaConfirmacao(1, "Unidade", false))).toMatchObject({
            title: titulo,
            text: 'Vai modificar o preço de 1 produto, na opção "Unidade".',
            focusCancel: true,
        });
    });
});

describe("helpers do preço em massa", () => {
    it("lê o valor digitado em pt-BR, com 2 casas", () => {
        expect(lerValor("12,50")).toBe(12.5);
        expect(lerValor("R$ 1.234,5")).toBe(1234.5);
        expect(lerValor("9.99")).toBe(9.99);
        expect(lerValor("10,999")).toBe(11);
        expect(lerValor("-10")).toBeNull();
        expect(lerValor("")).toBeNull();
        expect(lerValor("abc")).toBeNull();
    });

    it("valida o preço novo e o antigo do promocional", () => {
        expect(erroDoPreco(null, null, false)).toBe("Informe o preço novo, maior que zero.");
        expect(erroDoPreco(0, null, false)).toBe("Informe o preço novo, maior que zero.");
        expect(erroDoPreco(15, null, false)).toBeNull();
        expect(erroDoPreco(15, null, true)).toBe("Informe o preço antigo.");
        expect(erroDoPreco(15, 15, true)).toBe("O preço antigo tem de ser maior que o novo.");
        expect(erroDoPreco(15, 10, true)).toBe("O preço antigo tem de ser maior que o novo.");
        expect(erroDoPreco(15, 29.9, true)).toBeNull();
        expect(erroDoPreco(1000000, null, false)).toBe("O preço vai até R$ 999.999,99.");
    });

    it("textos da prévia, com singular e plural", () => {
        expect(contagem(12, 36)).toBe("12 de 36 produtos serão alterados");
        expect(contagem(1, 36)).toBe("1 de 36 produtos será alterado");
        expect(contagem(36, 36)).toBe("36 produtos serão alterados");
        expect(contagem(1, 1)).toBe("1 produto será alterado");
        expect(contagem(0, 36)).toBe("Nenhum produto será alterado");
    });

    it("diz por que os produtos ficam de fora, com singular e plural", () => {
        expect(motivosDeFora({ sem_embalagem: 47, sem_mudanca: 3 }, "Pacote 10 un.")).toBe(
            "47 não têm Pacote 10 un.; 3 já estão com esse preço"
        );
        expect(motivosDeFora({ sem_embalagem: 1, sem_mudanca: 1 }, "1 un.")).toBe("1 não tem 1 un.; 1 já está com esse preço");
        expect(motivosDeFora({ sem_embalagem: 0, sem_mudanca: 0 }, "1 un.")).toBe("");
    });

    it("diz o que será criado e quem não tem a de 1", () => {
        expect(textoDaConfirmacao(49, "Pacote 10 un.", false, 46)).toBe(
            'Vai modificar o preço de 3 produtos e criar a embalagem "Pacote 10 un." em 46 produtos.'
        );
        expect(textoDaConfirmacao(46, "Pacote 10 un.", false, 46)).toBe('Vai criar a embalagem "Pacote 10 un." em 46 produtos.');
        expect(motivosDeFora({ sem_embalagem: 0, sem_mudanca: 3, sem_unidade: 1 }, "Pacote 10 un.")).toBe(
            "1 não tem 1 un.; 3 já estão com esse preço"
        );
    });

    it("descreve os filtros ativos; sem filtro, nenhum", () => {
        const nomes = { categorias: [{ id: 3, rotulo: "Tanques" }], segmentos: [{ id: 7, nome: "Lojistas" }] };
        expect(descreverFiltros({ search: "faixa", categoria_no: "3", ativo: "true", segmento: 7 }, nomes)).toEqual([
            'Busca: "faixa"', "Categoria: Tanques", "Só os ativos", "Grupo: Lojistas",
        ]);
        expect(descreverFiltros({}, nomes)).toEqual([]);
    });
});
