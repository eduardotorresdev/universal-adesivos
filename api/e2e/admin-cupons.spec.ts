import { expect, Page, test } from "@playwright/test";

// Cobre a issue #83: CRUD de cupons no admin CMS (após destravar o gap de
// permissões herdado do #81) + aba de métricas de resgates. Casos que criam
// dados removem ao final (soft-delete via UI ou via API de fallback).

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

async function removerCupomPorCodigo(request: any, auth: any, codigo: string) {
    const lista = await (
        await request.get("/api/cupons", { headers: auth })
    ).json();
    const existente = lista.find((c: any) => c.codigo === codigo);
    if (existente) {
        await request.delete(`/api/cupons/${existente.id}`, { headers: auth });
    }
}

test("admin cria cupom percent, alterna ativo/inativo, edita e remove via UI", async ({
    page,
    request,
}) => {
    const CODIGO = "E2ECRUD1";
    const auth = await adminAuthHeader(request);

    try {
        await login(page);
        await page.goto("/admin/cupons/cadastro");

        await page.getByLabel("Código").fill(CODIGO);
        await page.locator("#valor").fill("10");
        await page.getByRole("button", { name: "Criar cupom" }).click();
        await page.waitForURL((url) => url.pathname.includes("/cupons/listagem"));

        await page.getByPlaceholder("Digite aqui a sua busca").fill(CODIGO);
        const row = page.locator(".table__row", { hasText: CODIGO });
        await expect(row).toBeVisible();
        await expect(row.locator(".switch")).toContainText("Ativo");

        // Toggle ativo inline (PUT sem reload de página).
        await row.locator(".switch").click();
        await expect(row.locator(".switch")).toContainText("Inativo");

        // Editar valor. Espera o reset() assíncrono do fetch de edição
        // popular o form antes de digitar, senão a digitação é sobrescrita.
        await row.getByRole("link").click();
        await page.waitForURL((url) => /\/cupons\/cadastro\/\d+/.test(url.pathname));
        await expect(page.locator("#codigo")).toHaveValue(CODIGO);
        await page.locator("#valor").fill("20");
        await page.getByRole("button", { name: "Salvar alterações" }).click();

        // Após salvar edição o admin permanece no detalhe (toast, sem redirect).
        await expect(page.getByText("Cupom atualizado com sucesso")).toBeVisible();
        await expect(page).toHaveURL(/\/cupons\/cadastro\/\d+/);

        await page.goto("/admin/cupons/listagem");
        await page.getByPlaceholder("Digite aqui a sua busca").fill(CODIGO);
        const rowAtualizada = page.locator(".table__row", { hasText: CODIGO });
        await expect(rowAtualizada).toBeVisible();
        await expect(rowAtualizada).toContainText("20%");

        // Soft-delete com confirmação contextual (cita o código do cupom).
        // O sucesso é um toast — não há segundo modal com botão OK.
        await rowAtualizada.getByRole("button").last().click();
        await expect(page.getByText(`Remover o cupom ${CODIGO}?`)).toBeVisible();
        await page.getByRole("button", { name: "Sim, remover cupom" }).click();
        await expect(page.getByText(`Cupom ${CODIGO} removido`)).toBeVisible();
        await expect(page.locator(".swal2-popup")).toHaveCount(0);

        await page.getByPlaceholder("Digite aqui a sua busca").fill(CODIGO);
        await expect(page.locator(".table__row", { hasText: CODIGO })).toHaveCount(0);
    } finally {
        await removerCupomPorCodigo(request, auth, CODIGO);
    }
});

test("cadastro valida percent acima de 100 e código com caractere inválido no client, sem chamar API", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/cupons/cadastro");

    await page.getByLabel("Código").fill("MOTO-10");
    await page.locator("#valor").fill("150");

    // A prévia viva já sinaliza o estado inválido antes do submit (esmaece e
    // mostra alerta), em vez de exibir o cupom como se fosse válido.
    await expect(page.locator(".cupons__preview--invalido")).toBeVisible();
    await expect(
        page.locator(".cupons__preview-alerta").first()
    ).toContainText("apenas letras e números");

    await page.getByRole("button", { name: "Criar cupom" }).click();

    // Escopado aos erros de campo: a prévia também cita as mesmas regras.
    await expect(
        page.locator(".input__error", { hasText: "apenas letras e números" })
    ).toBeVisible();
    await expect(
        page.locator(".input__error", { hasText: "no máximo 100%" })
    ).toBeVisible();

    // Segue na tela de cadastro: a validação client barrou o submit.
    await expect(page).toHaveURL(/\/cupons\/cadastro$/);
});

test("erro de código duplicado da API cai no campo código, não em toast genérico", async ({
    page,
    request,
}) => {
    const CODIGO = "E2EDUP1";
    const auth = await adminAuthHeader(request);

    await request.post("/api/cupons", {
        headers: auth,
        data: { codigo: CODIGO, tipo: "percent", valor: 5 },
    });

    try {
        await login(page);
        await page.goto("/admin/cupons/cadastro");

        await page.getByLabel("Código").fill(CODIGO);
        await page.locator("#valor").fill("10");
        await page.getByRole("button", { name: "Criar cupom" }).click();

        await expect(page).toHaveURL(/\/cupons\/cadastro$/);
        const campoCodigo = page.locator(".input", { hasText: "Código" });
        await expect(campoCodigo.locator(".input__error")).toBeVisible();
    } finally {
        await removerCupomPorCodigo(request, auth, CODIGO);
    }
});

test("tipo alterna o sufixo do valor (% ↔ R$) e a regra de validação junto", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/cupons/cadastro");

    await expect(page.locator('label[for="valor"]')).toContainText("(%)");

    // Tipo agora é card selecionável (radio), não <select>.
    await page.getByRole("radio", { name: /Valor fixo/ }).click();
    await expect(page.locator('label[for="valor"]')).toContainText("(R$)");

    // Sob "fixed", 150 é aceito (não há teto de 100 nem regra de inteiro).
    await page.getByLabel("Código").fill("E2ETIPO1");
    await page.locator("#valor").fill("150.5");
    await page.getByRole("button", { name: "Criar cupom" }).click();
    await expect(page.getByText("no máximo 100%")).toHaveCount(0);
});

test("edição preserva a validade salva (regressão: cast date vs input type=date)", async ({
    page,
    request,
}) => {
    const CODIGO = "E2EVALID1";
    const auth = await adminAuthHeader(request);

    await request.post("/api/cupons", {
        headers: auth,
        data: {
            codigo: CODIGO,
            tipo: "percent",
            valor: 5,
            validade: "2026-12-31",
        },
    });
    const criado = (
        await (await request.get("/api/cupons", { headers: auth })).json()
    ).find((c: any) => c.codigo === CODIGO);

    try {
        await login(page);
        await page.goto(`/admin/cupons/cadastro/${criado.id}`);

        // A API devolve `validade` como datetime ISO completo — o input
        // pt-BR precisa exibir "dd/mm/aaaa", senão o campo renderiza vazio.
        await expect(page.locator("#validade")).toHaveValue("31/12/2026");

        // O cast decimal serializa "5.00"; o form deve exibir "5", sem
        // decimais desnecessários.
        await expect(page.locator("#valor")).toHaveValue("5");

        // Salvar sem tocar em validade não pode apagá-la (permanece no detalhe).
        await page.getByRole("button", { name: "Salvar alterações" }).click();
        await expect(page.getByText("Cupom atualizado com sucesso")).toBeVisible();

        const atualizado = await (
            await request.get(`/api/cupons/${criado.id}`, { headers: auth })
        ).json();
        expect(atualizado.validade?.slice(0, 10)).toBe("2026-12-31");

        await page.goto("/admin/cupons/listagem");
        await page.getByPlaceholder("Digite aqui a sua busca").fill(CODIGO);
        await expect(
            page.locator(".table__row", { hasText: CODIGO })
        ).toContainText("31/12/2026");
    } finally {
        await removerCupomPorCodigo(request, auth, CODIGO);
    }
});

test("busca sem resultado mostra empty state ilustrado com o termo buscado", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/cupons/listagem");

    const TERMO = "ZZZNAOEXISTE";
    await page.getByPlaceholder("Digite aqui a sua busca").fill(TERMO);

    await expect(
        page.getByText(`Nenhum cupom encontrado para “${TERMO}”`)
    ).toBeVisible();
    // É o empty state ilustrado (mesma linguagem do vazio real), não a faixa
    // azul genérica.
    await expect(page.locator(".cupons__empty")).toBeVisible();
});

test("erro de validade obsoleto some ao digitar uma data válida", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/cupons/cadastro");

    await page.getByLabel("Código").fill("E2EVALOBS1");
    await page.locator("#valor").fill("10");
    await page.locator("#validade").fill("99/99/9999");
    await page.getByRole("button", { name: "Criar cupom" }).click();
    await expect(page.getByText("formato dd/mm/aaaa")).toBeVisible();

    // Corrigir a data precisa limpar a mensagem (regressão: setValue sem
    // shouldValidate deixava o erro obsoleto na tela).
    await page.locator("#validade").fill("31/12/2030");
    await expect(page.getByText("formato dd/mm/aaaa")).toHaveCount(0);
});

test("validade no passado é aceita, mas a prévia avisa que o cupom já expirou", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/cupons/cadastro");

    await page.getByLabel("Código").fill("E2EEXPIRADO1");
    await page.locator("#valor").fill("10");
    await page.locator("#validade").fill("01/01/2020");

    // Warning amarelo, não erro: a prévia segue válida (não esmaece).
    await expect(page.locator(".cupons__preview-aviso")).toContainText(
        "já expirado"
    );
    await expect(page.locator(".cupons__preview--invalido")).toHaveCount(0);

    // Data futura remove o aviso.
    await page.locator("#validade").fill("31/12/2030");
    await expect(page.locator(".cupons__preview-aviso")).toHaveCount(0);
});

test("aba Métricas na edição mostra estado vazio para cupom recém-criado", async ({
    page,
    request,
}) => {
    const CODIGO = "E2EMETRIC1";
    const auth = await adminAuthHeader(request);

    await request.post("/api/cupons", {
        headers: auth,
        data: { codigo: CODIGO, tipo: "percent", valor: 5 },
    });
    const lista = await (
        await request.get("/api/cupons", { headers: auth })
    ).json();
    const criado = lista.find((c: any) => c.codigo === CODIGO);

    try {
        await login(page);
        await page.goto(`/admin/cupons/cadastro/${criado.id}`);

        await page.getByRole("button", { name: "Métricas" }).click();
        await expect(
            page
                .getByText("Os resgates aparecem aqui quando clientes usarem")
                .first()
        ).toBeVisible();

        const kpis = page.locator(".cupons__kpi-valor");
        await expect(kpis.nth(0)).toHaveText("0");
        await expect(kpis.nth(1)).toHaveText("0");
    } finally {
        await removerCupomPorCodigo(request, auth, CODIGO);
    }
});
