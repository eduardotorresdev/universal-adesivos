import { describe, expect, it } from "vitest";
import { intervaloDoPreset } from "./periodo";

describe("intervaloDoPreset", () => {
    const hoje = new Date("2026-07-03T12:00:00Z");

    it("'tudo' não aplica filtro (de/ate nulos)", () => {
        expect(intervaloDoPreset("tudo", hoje)).toEqual({
            de: null,
            ate: null,
        });
    });

    it("janela de 7 dias inclui hoje (7 dias corridos, não 8)", () => {
        expect(intervaloDoPreset("7", hoje)).toEqual({
            de: "2026-06-27",
            ate: "2026-07-03",
        });
    });

    it("janela de 30 dias volta 29 dias a partir de hoje", () => {
        expect(intervaloDoPreset("30", hoje)).toEqual({
            de: "2026-06-04",
            ate: "2026-07-03",
        });
    });
});
