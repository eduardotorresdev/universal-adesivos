import { act } from "react-dom/test-utils";
import { createRoot, Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { CampanhaEnvio } from "./CampanhaEnvio";
import {
    CampanhaRow,
    avisoDeCanal,
    confirmacaoDeEnvio,
    descreverEnvio,
    formatarInstante,
    podeEnviar,
    resultadoDoTeste,
    statusCampanha,
} from "./campanhaHelpers";

const campanha = (over: Partial<CampanhaRow> = {}): CampanhaRow => ({
    id: 7,
    titulo: "Frete grátis",
    corpo: "Só hoje",
    imagem: null,
    link_produto: null,
    link_promocao: null,
    cupom_id: null,
    canais: ["notificacoes"],
    alvo_modo: "global",
    alvo_segmentos: null,
    agendamento_tipo: "pontual",
    agendado_para: null,
    status: "rascunho",
    ...over,
});

describe("helpers do envio (#102)", () => {
    it("campanha só de WhatsApp não envia; com os dois canais, avisa que só a notificação vai", () => {
        expect(avisoDeCanal(["whatsapp"])).toBe("Envio por WhatsApp não disponível.");
        expect(avisoDeCanal(["whatsapp", "notificacoes"])).toContain("Só a notificação no app será enviada");
        expect(avisoDeCanal(["notificacoes"])).toBeNull();

        expect(podeEnviar(campanha({ canais: ["whatsapp"] }))).toBe(false);
        expect(podeEnviar(campanha({ status: "enviada" }))).toBe(false);
        expect(podeEnviar(campanha())).toBe(true);
    });

    it("confirma com a contagem de aparelhos e foco em Cancelar", () => {
        const opcoes = confirmacaoDeEnvio("Frete grátis", 250);
        expect(opcoes.title).toBe("Enviar para 250 aparelhos?");
        expect(opcoes.focusCancel).toBe(true);
        expect(confirmacaoDeEnvio("X", 1).title).toBe("Enviar para 1 aparelho?");
        expect(opcoes.text).not.toContain("não salvas");
        expect(confirmacaoDeEnvio("X", 3, true).text).toContain("Há alterações não salvas");
    });

    it("descreve status, resultado e o teste", () => {
        expect(statusCampanha("enviada")).toEqual({ rotulo: "Enviada", estilo: "success" });
        expect(statusCampanha("falhou").estilo).toBe("danger");
        expect(descreverEnvio({ envio_total: 250, envio_aceitos: 248, envio_erros: 2 })).toBe(
            "250 aparelhos · 248 aceitos · 2 com erro"
        );
        expect(descreverEnvio({ envio_total: 1, envio_aceitos: 1, envio_erros: 0 })).toBe("1 aparelho · 1 aceitos");
        expect(resultadoDoTeste({ aparelhos: 2, aceitos: 1, erros: 1 })).toBe(
            "Teste enviado para 2 aparelhos: 1 aceito, 1 com erro."
        );
    });

    it("mostra o instante do servidor (UTC) no horário de Brasília", () => {
        expect(formatarInstante("2026-12-13T15:05:00.000000Z")).toBe("13/12/2026 12:05");
        expect(formatarInstante(null)).toBe("—");
    });
});

describe("<CampanhaEnvio />", () => {
    let host: HTMLDivElement;
    let root: Root;
    const render = (c: CampanhaRow, editado = false) => act(() =>
        root.render(<MemoryRouter><CampanhaEnvio campanha={c} editado={editado} onEnviada={() => {}} /></MemoryRouter>));
    const botoes = () => [...host.querySelectorAll("button")].map((b) => b.textContent);

    beforeEach(() => {
        host = document.createElement("div");
        document.body.appendChild(host);
        root = createRoot(host);
    });
    afterEach(() => {
        act(() => root.unmount());
        host.remove();
    });

    it("rascunho com notificação mostra Enviar teste e Enviar campanha", () => {
        render(campanha());
        expect(botoes()).toEqual(["Enviar teste", "Enviar campanha"]);
    });

    it("avisa quando há edição não salva no formulário", () => {
        render(campanha());
        expect(host.textContent).not.toContain("não salvas");
        render(campanha(), true);
        expect(host.textContent).toContain("Há alterações não salvas no formulário");
    });

    it("campanha só de WhatsApp mostra o aviso e nenhum botão", () => {
        render(campanha({ canais: ["whatsapp"] }));
        expect(host.textContent).toContain("Envio por WhatsApp não disponível.");
        expect(botoes()).toEqual([]);
    });

    it("campanha enviada mostra o resultado, sem botões", () => {
        render(campanha({ status: "enviada", enviada_em: "2026-12-13T15:05:00Z", envio_total: 3, envio_aceitos: 3, envio_erros: 0 }));
        expect(botoes()).toEqual([]);
        expect(host.textContent).toContain("13/12/2026 12:05");
        expect(host.textContent).toContain("3 aparelhos · 3 aceitos");
    });
});
