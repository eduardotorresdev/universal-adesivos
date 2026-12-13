import { beforeEach, describe, expect, it, vi } from "vitest";

const mocks = vi.hoisted(() => ({ validate: vi.fn() }));

vi.mock("../validators", () => ({
    bindValidator: () => ({ validate: mocks.validate }),
}));

describe("formulários de login/esqueci a senha do site (#82)", () => {
    beforeEach(async () => {
        vi.resetModules();
        document.body.innerHTML = `
            <form class="login__form" action="/recuperar-conta" method="POST">
                <input name="email" value=" a@b.com ">
                <button type="submit">Enviar recuperação de senha</button>
            </form>`;
        await import("./login");
    });

    const enviar = () => {
        const evento = new Event("submit", { cancelable: true });
        document.querySelector("form")!.dispatchEvent(evento);
        return evento;
    };

    it("trava o botão com 'Enviando…' quando o formulário é válido", () => {
        mocks.validate.mockReturnValue(true);

        expect(enviar().defaultPrevented).toBe(false);

        const botao = document.querySelector("button")!;
        expect(botao.disabled).toBe(true);
        expect(botao.textContent).toBe("Enviando…");
    });

    it("não trava o botão quando a validação falha", () => {
        mocks.validate.mockReturnValue(false);

        expect(enviar().defaultPrevented).toBe(true);

        const botao = document.querySelector("button")!;
        expect(botao.disabled).toBe(false);
        expect(botao.textContent).toBe("Enviar recuperação de senha");
    });
});
