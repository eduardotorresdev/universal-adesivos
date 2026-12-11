import { describe, expect, it } from "vitest";
import { formatCpfCnpj, onlyDigitsDoc } from "./documento";

describe("formatCpfCnpj", () => {
    it("preserves all 14 digits when pasting an already formatted CNPJ", () => {
        // O bug relatado: colar o CNPJ derrubava os 2 últimos dígitos.
        expect(formatCpfCnpj("11.222.333/0001-81")).toBe("11.222.333/0001-81");
    });

    it("formats a pasted digits-only CNPJ", () => {
        expect(formatCpfCnpj("11222333000181")).toBe("11.222.333/0001-81");
    });

    it("formats an 11-digit value as CPF", () => {
        expect(formatCpfCnpj("12345678901")).toBe("123.456.789-01");
    });

    it("caps the input at 14 digits", () => {
        expect(onlyDigitsDoc("112223330001819999")).toBe("11222333000181");
        expect(formatCpfCnpj("112223330001819999")).toBe("11.222.333/0001-81");
    });

    it("is idempotent over already formatted values", () => {
        const cnpj = "11.222.333/0001-81";
        const cpf = "123.456.789-01";
        expect(formatCpfCnpj(formatCpfCnpj(cnpj))).toBe(formatCpfCnpj(cnpj));
        expect(formatCpfCnpj(formatCpfCnpj(cpf))).toBe(formatCpfCnpj(cpf));
    });

    it("formats partial input progressively", () => {
        expect(formatCpfCnpj("123")).toBe("123");
        expect(formatCpfCnpj("1234")).toBe("123.4");
        expect(formatCpfCnpj("123456789012")).toBe("12.345.678/9012");
    });
});
