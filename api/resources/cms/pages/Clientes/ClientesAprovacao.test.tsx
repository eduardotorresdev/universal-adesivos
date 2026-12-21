import { act } from "react-dom/test-utils";
import { createRoot } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { describe, expect, it, vi } from "vitest";

// Cadastro público: loja e nome são texto de terceiros. O diálogo de recusa não pode interpretá-los como HTML.
const loja = '<img src=x onerror="window.__xss = true">';
vi.mock("@cms/api", () => ({
    default: {
        get: vi.fn(async (_url: string, cfg: any) => ({
            data: {
                data: cfg?.params?.aprovacao === "pendente"
                    ? [{ id: 7, loja, nome: "Carlos Andrade", documento: "11.222.333/0001-81", cidade: "Açailândia/MA",
                        whatsapp: "(99) 90000-0000", whatsapp_link: "https://wa.me/5599900000000", motivo: null,
                        created_at: new Date().toISOString() }]
                    : [],
                meta: { pendentes: 1 },
            },
        })),
        post: vi.fn(),
    },
}));

import { ClientesAprovacao } from "./ClientesAprovacao";

describe("ClientesAprovacao: recusar", () => {
    it("o nome da loja aparece como texto no diálogo, sem virar HTML (XSS)", async () => {
        const host = document.createElement("div");
        document.body.appendChild(host);
        await act(async () => {
            createRoot(host).render(<MemoryRouter><ClientesAprovacao /></MemoryRouter>);
        });
        await act(async () => {
            (host.querySelector(".aprovacao__recusar") as HTMLButtonElement).click();
            await new Promise((r) => setTimeout(r, 50));
        });

        const titulo = document.querySelector<HTMLElement>(".swal2-title");
        // titleText grava via innerText, que o jsdom não implementa (vira propriedade simples): lê os dois.
        expect(titulo?.innerText || titulo?.textContent).toBe(`Recusar o cadastro de ${loja}?`);
        expect(titulo?.querySelector("img")).toBeNull();
        expect((window as any).__xss).toBeUndefined();
    });
});
