import { expect, Page, test } from "@playwright/test";

// Cobre a issue #131: CRUD de campanhas (rascunho) no admin CMS — criar, listar,
// editar e remover. Sem envio/dry-run (isso é #136). Casos que criam dados
// removem ao final (soft-delete via UI ou via API de fallback).

const ADMIN_EMAIL = "admin@local.test";
const ADMIN_SENHA = "password";

async function login(page: Page) {
    await page.goto("/admin/login");
    await page.getByLabel("E-mail").fill(ADMIN_EMAIL);
    await page.getByLabel("Senha", { exact: true }).fill(ADMIN_SENHA);
    await page.getByRole("button", { name: "Entrar" }).click();
    await page.waitForURL((url) => !url.pathname.includes("login"));
}

async function adminAuthHeader(request: any) {
    const response = await request.post("/api/login", {
        data: { email: ADMIN_EMAIL, senha: ADMIN_SENHA, lembrar_senha: false },
    });
    const { token } = await response.json();
    return { Authorization: `Bearer ${token}` };
}

async function removerCampanhaPorTitulo(
    request: any,
    auth: any,
    titulo: string
) {
    const lista = await (
        await request.get("/api/campanhas", { headers: auth })
    ).json();
    const existente = lista.find((c: any) => c.titulo === titulo);
    if (existente) {
        await request.delete(`/api/campanhas/${existente.id}`, {
            headers: auth,
        });
    }
}

test("admin cria campanha rascunho, edita e remove via UI", async ({
    page,
    request,
}) => {
    const TITULO = "E2E Campanha CRUD";
    const TITULO_EDITADO = "E2E Campanha CRUD Editada";
    const auth = await adminAuthHeader(request);

    try {
        await login(page);
        await page.goto("/admin/campanhas/cadastro");

        await page.getByLabel("Título").fill(TITULO);
        await page.getByLabel("Mensagem").fill("Mensagem da campanha de teste");
        // Seleciona o canal WhatsApp (chip toggle).
        await page.getByRole("button", { name: "WhatsApp" }).click();
        // Alvo global e agendamento pontual já vêm selecionados por padrão.

        await page.getByRole("button", { name: "Criar campanha" }).click();
        await page.waitForURL((url) =>
            url.pathname.includes("/campanhas/listagem")
        );

        await page.getByPlaceholder("Digite aqui a sua busca").fill(TITULO);
        const row = page.locator(".table__row", { hasText: TITULO });
        await expect(row).toBeVisible();
        await expect(row).toContainText("WhatsApp");

        // Editar título.
        await row.getByRole("link").click();
        await page.waitForURL((url) =>
            /\/campanhas\/cadastro\/\d+/.test(url.pathname)
        );
        await expect(page.locator("#titulo")).toHaveValue(TITULO);
        await page.locator("#titulo").fill(TITULO_EDITADO);
        await page.getByRole("button", { name: "Salvar alterações" }).click();
        await expect(
            page.getByText("Campanha atualizada com sucesso")
        ).toBeVisible();

        await page.goto("/admin/campanhas/listagem");
        await page
            .getByPlaceholder("Digite aqui a sua busca")
            .fill(TITULO_EDITADO);
        const rowEditada = page.locator(".table__row", {
            hasText: TITULO_EDITADO,
        });
        await expect(rowEditada).toBeVisible();

        // Remover via UI (swal + toast de sucesso).
        await rowEditada.getByRole("button").last().click();
        await expect(
            page.getByText(`Remover a campanha "${TITULO_EDITADO}"?`)
        ).toBeVisible();
        await page
            .getByRole("button", { name: "Sim, remover campanha" })
            .click();
        await expect(
            page.getByText(`Campanha "${TITULO_EDITADO}" removida`)
        ).toBeVisible();
        await expect(page.locator(".swal2-popup")).toHaveCount(0);

        await page
            .getByPlaceholder("Digite aqui a sua busca")
            .fill(TITULO_EDITADO);
        await expect(
            page.locator(".table__row", { hasText: TITULO_EDITADO })
        ).toHaveCount(0);
    } finally {
        await removerCampanhaPorTitulo(request, auth, TITULO);
        await removerCampanhaPorTitulo(request, auth, TITULO_EDITADO);
    }
});

test("cadastro exige título, mensagem e ao menos um canal (validação client)", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/campanhas/cadastro");

    // Submeter vazio: barra no client, sem sair da tela.
    await page.getByRole("button", { name: "Criar campanha" }).click();

    await expect(
        page.getByText("Informe o título da campanha.")
    ).toBeVisible();
    await expect(
        page.getByText("Escreva a mensagem da campanha.")
    ).toBeVisible();
    await expect(page.getByText("Escolha ao menos um canal de envio.")).toBeVisible();

    await expect(page).toHaveURL(/\/campanhas\/cadastro$/);
});

test("alvo por segmento revela o campo de ids de segmento", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/campanhas/cadastro");

    // Campo de ids some no modo global (padrão).
    await expect(page.locator("#alvo_segmentos_texto")).toHaveCount(0);

    await page.getByRole("radio", { name: "Por segmento" }).click();
    await expect(page.locator("#alvo_segmentos_texto")).toBeVisible();
});

// Regressão do BLOCKER 1: uma campanha "por segmento" com ids digitados deve
// SUBMETER (o input de ids espelha o campo RHF `alvo_segmentos`; antes o RHF
// ficava [], reprovava o min(1) do yup e handleSubmit nunca rodava).
test("campanha por segmento com ids submete e persiste os segmentos", async ({
    page,
    request,
}) => {
    const TITULO = "E2E Campanha Segmento";
    const auth = await adminAuthHeader(request);

    try {
        await login(page);
        await page.goto("/admin/campanhas/cadastro");

        await page.getByLabel("Título").fill(TITULO);
        await page.getByLabel("Mensagem").fill("Mensagem por segmento");
        await page.getByRole("button", { name: "WhatsApp" }).click();
        await page.getByRole("radio", { name: "Por segmento" }).click();
        await page.locator("#alvo_segmentos_texto").fill("1, 2, 3");

        await page.getByRole("button", { name: "Criar campanha" }).click();

        // Precisa SAIR do cadastro (submit disparou) — sem o fix ficaria travado.
        await page.waitForURL((url) =>
            url.pathname.includes("/campanhas/listagem")
        );

        // Persistiu com os ids de segmento via API.
        const lista = await (
            await request.get("/api/campanhas", { headers: auth })
        ).json();
        const criada = lista.find((c: any) => c.titulo === TITULO);
        expect(criada).toBeTruthy();
        expect(criada.alvo_modo).toBe("segmento");
        expect(criada.alvo_segmentos).toEqual([1, 2, 3]);

        // Caminho de edição também sincroniza: reabre, muda os ids e salva.
        await page.goto(`/admin/campanhas/cadastro/${criada.id}`);
        await expect(page.locator("#alvo_segmentos_texto")).toHaveValue(
            "1, 2, 3"
        );
        await page.locator("#alvo_segmentos_texto").fill("4, 5");
        await page.getByRole("button", { name: "Salvar alterações" }).click();
        await expect(
            page.getByText("Campanha atualizada com sucesso")
        ).toBeVisible();

        const atualizada = await (
            await request.get(`/api/campanhas/${criada.id}`, { headers: auth })
        ).json();
        expect(atualizada.alvo_segmentos).toEqual([4, 5]);
    } finally {
        await removerCampanhaPorTitulo(request, auth, TITULO);
    }
});
