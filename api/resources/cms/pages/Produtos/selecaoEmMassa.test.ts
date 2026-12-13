import { describe, expect, it } from "vitest";
import {
    alternar,
    alternarPagina,
    corpo,
    filtrosDaListagem,
    marcado,
    paginaInteira,
    quantos,
    vazia,
} from "./selecaoEmMassa";

const pagina = [1, 2, 3];

describe("seleção em massa da listagem de produtos (#97)", () => {
    it("marca e desmarca linha a linha", () => {
        const s = alternar(alternar(vazia, 1, pagina), 2, pagina);
        expect(s.ids).toEqual([1, 2]);
        expect(alternar(s, 1, pagina).ids).toEqual([2]);
    });

    it("o cabeçalho marca a página toda e, se já estava toda marcada, desmarca", () => {
        const s = alternarPagina({ ids: [9], todosDoFiltro: false }, pagina);
        expect(s.ids).toEqual([9, 1, 2, 3]);
        expect(paginaInteira(s, pagina)).toBe(true);
        expect(alternarPagina(s, pagina).ids).toEqual([9]);
    });

    it("todos do filtro: conta o total do filtro e marca tudo", () => {
        const s = { ids: [], todosDoFiltro: true };
        expect(quantos(s, 46)).toBe(46);
        expect(marcado(s, 999)).toBe(true);
        expect(paginaInteira(s, pagina)).toBe(true);
    });

    it("desmarcar uma linha em 'todos do filtro' volta à seleção explícita da página", () => {
        expect(alternar({ ids: [], todosDoFiltro: true }, 2, pagina)).toEqual({ ids: [1, 3], todosDoFiltro: false });
        expect(alternarPagina({ ids: [], todosDoFiltro: true }, pagina)).toEqual({ ids: [], todosDoFiltro: false });
    });

    it("monta o corpo do POST: ids ou todos=true com os filtros sem paginação", () => {
        const filtros = filtrosDaListagem({
            offset: 20, limit: 10, orderColumn: "title", orderDir: "asc", search: "", ativo: "true", categoria_no: "7",
        });
        expect(filtros).toEqual({ ativo: "true", categoria_no: "7" });
        expect(corpo({ ids: [1, 2], todosDoFiltro: false }, filtros)).toEqual({ ids: [1, 2] });
        expect(corpo({ ids: [], todosDoFiltro: true }, filtros)).toEqual({ ativo: "true", categoria_no: "7", todos: true });
    });
});
