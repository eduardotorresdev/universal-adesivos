import { expect, test } from "@playwright/test";

// Cobre a issue #73: carrossel de status do pedido no admin (/admin).
// Cria um pedido hermético via API (não depende do seed) e o remove ao final.

const ADMIN_EMAIL = "admin@local.test";
const ADMIN_SENHA = "password";
const ADMIN_NOME = "Admin";

test("admin avança, retrocede, cancela e reativa o status de um pedido", async ({
    page,
    request,
}) => {
    const loginResponse = await request.post("/api/login", {
        data: { email: ADMIN_EMAIL, senha: ADMIN_SENHA, lembrar_senha: false },
    });
    expect(loginResponse.ok()).toBeTruthy();
    const { token } = await loginResponse.json();

    const pedidoResponse = await request.post("/api/pedidos/pre", {
        headers: { Authorization: `Bearer ${token}` },
        data: { nome: "E2E Carrossel", telefone: "(85) 99999-0000" },
    });
    expect(pedidoResponse.ok()).toBeTruthy();
    const pedido = await pedidoResponse.json();

    try {
        await page.goto("/admin/login");
        await page.getByLabel("E-mail").fill(ADMIN_EMAIL);
        await page.getByLabel("Senha", { exact: true }).fill(ADMIN_SENHA);
        await page.getByRole("button", { name: "Entrar" }).click();
        await page.waitForURL((url) => !url.pathname.includes("login"));

        await page.goto(`/admin/pedidos/cadastro/${pedido.id}`);

        const carrossel = page.getByTestId("status-carrossel");
        const historico = page.getByTestId("status-historico");

        // O status atual é comunicado pela própria pipeline (nó ativo). Expomos
        // o valor cru em data-status no root para asserção estável.
        await expect(carrossel).toHaveAttribute("data-status", "confirmado");

        // Avançar (aplica direto, sem confirmação): confirmado -> em_separacao
        await carrossel.getByTestId("carrossel-avancar").click();
        await expect(carrossel).toHaveAttribute("data-status", "em_separacao");

        // Retroceder (pede confirmação): em_separacao -> confirmado
        await carrossel.getByTestId("carrossel-retroceder").click();
        await page.getByRole("button", { name: "Sim, voltar status" }).click();
        await expect(carrossel).toHaveAttribute("data-status", "confirmado");

        // Cancelar (pede confirmação): some a pipeline, aparece "Reativar"
        await page.getByRole("button", { name: "Cancelar pedido" }).click();
        await page.getByRole("button", { name: "Sim, cancelar pedido" }).click();
        await expect(carrossel).toHaveAttribute("data-status", "cancelado");
        await expect(carrossel.getByTestId("carrossel-avancar")).toHaveCount(0);

        // Reativar (pede confirmação): volta para confirmado
        await page.getByRole("button", { name: "Reativar pedido" }).click();
        await page.getByRole("button", { name: "Sim, reativar pedido" }).click();
        await expect(carrossel).toHaveAttribute("data-status", "confirmado");

        // Histórico agora vive num modal, aberto pelo CTA "Histórico"
        await page.getByRole("button", { name: "Histórico" }).click();
        await expect(historico).toBeVisible();

        // Histórico reflete todas as transições, com autor exposto (admin)
        await expect(historico).toContainText("Criado → Confirmado");
        await expect(historico).toContainText("Confirmado → Em separação");
        await expect(historico).toContainText("Em separação → Confirmado");
        await expect(historico).toContainText("Confirmado → Cancelado");
        await expect(historico).toContainText("Cancelado → Confirmado");
        await expect(historico.getByText("por Sistema")).toBeVisible();
        await expect(historico.getByText(`por ${ADMIN_NOME}`).first()).toBeVisible();
    } finally {
        await request.delete(`/api/pedidos/${pedido.id}`, {
            headers: { Authorization: `Bearer ${token}` },
        });
    }
});
