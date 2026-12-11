import { describe, expect, it } from "vitest";
import { rotuloDaVariante, varianteDaOpcao } from "./variantes";

const vermelha = { versao: "KSS", cor: { nome: "Vermelho", hex: "#d92828" } };
const soCor = { versao: null, cor: { nome: "Azul", hex: null } };

describe("variantes", () => {
    it("monta o rótulo como o servidor", () => {
        expect(rotuloDaVariante(vermelha)).toBe("KSS / Vermelho");
        expect(rotuloDaVariante(soCor)).toBe("Azul");
    });

    it("acha a variante pela opção da linha", () => {
        expect(varianteDaOpcao([vermelha, soCor], ["KSS / Vermelho"])).toBe(vermelha);
        expect(varianteDaOpcao([vermelha], ["Outra"])).toBeUndefined();
        expect(varianteDaOpcao(null, ["Azul"])).toBeUndefined();
    });
});
