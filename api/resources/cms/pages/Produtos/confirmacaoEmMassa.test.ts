import Swal from "sweetalert2";
import { afterAll, afterEach, beforeAll, describe, expect, it } from "vitest";
import { confirmacaoEmMassa } from "./selecaoEmMassa";

describe("confirmação da ação em massa (#99)", () => {
    // jsdom não tem layout: sem tamanho o Swal acha os botões invisíveis e foca o popup.
    const original = Object.getOwnPropertyDescriptor(HTMLElement.prototype, "offsetWidth")!;
    beforeAll(() => Object.defineProperty(HTMLElement.prototype, "offsetWidth", { configurable: true, get: () => 100 }));
    afterAll(() => Object.defineProperty(HTMLElement.prototype, "offsetWidth", original));
    // Todo Swal.fire agenda um setTimeout de 10 ms (SHOW_CLASS_TIMEOUT do sweetalert2) que lê
    // `window`; esperar um timer de mesmo prazo o deixa disparar antes do jsdom ser desmontado (#91).
    afterEach(async () => {
        Swal.close();
        await new Promise((r) => setTimeout(r, 10));
    });

    it("abre com o foco em Cancelar: um Enter sem querer não confirma", async () => {
        Swal.fire(confirmacaoEmMassa(false, 12, false));
        await new Promise((r) => setTimeout(r, 50));

        expect(document.activeElement).toBe(Swal.getCancelButton());
        expect(document.activeElement?.textContent).toBe("Cancelar");
    });

    it("usa os botões do painel, não o estilo padrão do SweetAlert", () => {
        Swal.fire(confirmacaoEmMassa(true, 1, false));

        expect(Swal.getConfirmButton()?.className).toContain("button--primary");
        expect(Swal.getCancelButton()?.className).toContain("button--default");
        expect(Swal.getConfirmButton()?.style.backgroundColor).toBe("");
    });

    it("textos: contagem, catálogo inteiro e o aviso da categoria ao ativar", () => {
        expect(confirmacaoEmMassa(false, 1, false).title).toBe("Desativar 1 produto?");
        expect(confirmacaoEmMassa(false, 803, true).title).toBe("Desativar todos os 803 produtos da loja?");
        expect(confirmacaoEmMassa(true, 5, false)).toMatchObject({
            title: "Ativar 5 produtos?",
            text: expect.stringContaining("se a categoria deles estiver ativa"),
            confirmButtonText: "Sim, ativar",
        });
    });
});
