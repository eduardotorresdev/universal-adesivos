import { act } from "react-dom/test-utils";
import { createRoot } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { describe, expect, it, vi } from "vitest";

const email = "representante.comercial.com.nome.bem.longo@example.com";
vi.mock("@cms/api", () => ({
    default: {
        get: vi.fn(async () => ({
            data: { records: [{ id: 1, nome: "Cliente Fictício", email }], page_count: 1, total_items: 1 },
        })),
    },
}));

import Table from "./Table";

describe("Table: coluna com truncar (sobra do #99)", () => {
    it("corta com reticências e mostra o valor inteiro no title; as outras colunas ficam como estão", async () => {
        const host = document.createElement("div");
        document.body.appendChild(host);
        const root = createRoot(host);

        await act(async () => {
            root.render(
                <MemoryRouter>
                    <Table
                        url="clientes/table"
                        id={false}
                        actions={false}
                        columns={[
                            { Header: "Nome", accessor: "nome" },
                            { Header: "E-mail", accessor: "email", truncar: true },
                        ]}
                    />
                </MemoryRouter>
            );
        });

        const truncados = host.querySelectorAll(".table__truncar");
        expect(truncados).toHaveLength(1);
        expect(truncados[0].textContent).toBe(email);
        expect(truncados[0].getAttribute("title")).toBe(email);
        expect(host.textContent).toContain("Cliente Fictício");

        act(() => root.unmount());
        host.remove();
    });
});
