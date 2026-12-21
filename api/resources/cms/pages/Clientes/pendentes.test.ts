import { describe, expect, it } from "vitest";
import { documento, quando } from "./pendentes";

describe("pendentes", () => {
    it("quando: hoje, ontem e data", () => {
        const agora = new Date(2026, 11, 21, 15, 0);
        expect(quando(new Date(2026, 11, 21, 9, 12).toISOString(), agora)).toBe("hoje, 09:12");
        expect(quando(new Date(2026, 11, 20, 17, 40).toISOString(), agora)).toBe("ontem, 17:40");
        expect(quando(new Date(2026, 11, 12, 8, 3).toISOString(), agora)).toBe("12/12, 08:03");
    });

    it("documento: tipo pela quantidade de dígitos", () => {
        expect(documento("11.222.333/0001-81")).toBe("CNPJ 11.222.333/0001-81");
        expect(documento("529.982.247-25")).toBe("CPF 529.982.247-25");
        expect(documento(null)).toBe("");
    });
});
