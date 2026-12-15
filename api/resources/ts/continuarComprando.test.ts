import { beforeEach, describe, expect, it } from "vitest";
import { guardarLista, iniciarContinuar, rolagemARestaurar } from "./continuarComprando";

const LISTA = "http://localhost/categorias/protetores?filtros%5Bmarca_moto%5D%5B%5D=aurora";

describe("Continuar comprando", () => {
    beforeEach(() => sessionStorage.clear());

    it("o link do carrinho leva à última lista; sem lista visitada, fica a home", () => {
        document.body.innerHTML = `<a class="header__continuar" href="/">Continuar comprando</a>`;
        const link = document.querySelector<HTMLAnchorElement>("a")!;
        iniciarContinuar(link);
        expect(link.getAttribute("href")).toBe("/");

        guardarLista(LISTA, 1200);
        iniciarContinuar(link);
        expect(link.href).toBe(LISTA);
    });

    it("a rolagem volta só quando se chega pelo link, e uma vez", () => {
        guardarLista(LISTA, 1200.4);
        expect(rolagemARestaurar(LISTA)).toBeNull(); // entrou na lista por outro caminho

        document.body.innerHTML = `<a class="header__continuar" href="/">Continuar comprando</a>`;
        const link = document.querySelector<HTMLAnchorElement>("a")!;
        iniciarContinuar(link);
        link.addEventListener("click", (e) => e.preventDefault());
        link.click();
        expect(rolagemARestaurar("http://localhost/outra")).toBeNull(); // outra URL: não aplica
        link.click();
        expect(rolagemARestaurar(LISTA)).toBe(1200);
        expect(rolagemARestaurar(LISTA)).toBeNull();
    });
});
