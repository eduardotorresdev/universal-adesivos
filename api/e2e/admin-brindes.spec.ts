import { expect, Page, test } from "@playwright/test";

// Cobre a issue #89: CRUD de brindes (compre-e-ganhe) no CMS via UI real —
// cadastro guiado em 3 passos (condição adaptativa + busca inline de produto),
// toggle/stepper inline na listagem e limite que acompanha o público. Usa
// produtos/categorias do seed (não cria produto novo — ProdutoRequest exige
// foto/quantidade) e remove o brinde ao fim.

const ADMIN_EMAIL = "admin@local.test";
const ADMIN_SENHA = "password";

async function login(page: Page) {
    await page.goto("/admin/login");
    await page.getByLabel("E-mail").fill(ADMIN_EMAIL);
    await page.getByLabel("Senha", { exact: true }).fill(ADMIN_SENHA);
    await page.getByRole("button", { name: "Entrar" }).click();
    await page.waitForURL((url) => !url.pathname.includes("login"));
}

async function token(request: any): Promise<string> {
    const res = await request.post("/api/login", {
        data: { email: ADMIN_EMAIL, senha: ADMIN_SENHA, lembrar_senha: false },
    });
    expect(res.ok()).toBeTruthy();
    return (await res.json()).token;
}

// Busca inline (ProdutoAutocomplete): digita no campo do bloco identificado
// pelo label, espera o dropdown e seleciona a opção. Retorna o nome escolhido
// (sem o "#id") para asserções posteriores.
async function selecionarProduto(
    page: Page,
    labelDoCampo: string,
    termo: string,
    indice = 0
): Promise<string> {
    const bloco = page.locator(".produto-autocomplete", {
        hasText: labelDoCampo,
    });
    await bloco.locator(".produto-autocomplete__input").fill(termo);

    const opcoes = bloco.locator(".produto-autocomplete__lista li button");
    await expect(opcoes.nth(indice)).toBeVisible();
    const titulo = (await opcoes.nth(indice).textContent())!;
    await opcoes.nth(indice).click();

    await expect(
        bloco.locator(".produto-autocomplete__chip-nome")
    ).toBeVisible();

    return titulo.replace(/^#\d+\s*/, "").trim();
}

test("admin cria brinde por valor total, alterna ativo e reabre a edição", async ({
    page,
    request,
}) => {
    const auth = { Authorization: `Bearer ${await token(request)}` };
    let brindeId: number | null = null;
    const nome = `E2E Brinde ${Date.now()}`;

    try {
        await login(page);
        await page.goto("/admin/brindes/cadastro");

        // Valor do carrinho é o card default selecionado.
        await expect(
            page.getByRole("radio", { name: /Valor do carrinho/ })
        ).toHaveAttribute("aria-checked", "true");

        await page.getByLabel("Nome do brinde").fill(nome);
        await page.getByLabel("Valor mínimo (R$)").fill("250");

        const brindeTitle = await selecionarProduto(
            page,
            "Produto do brinde",
            "ade",
            0
        );

        await page.getByRole("button", { name: "Criar brinde" }).click();
        await page.waitForURL((url) =>
            url.pathname.includes("/brindes/listagem")
        );

        // Acha o id do brinde recém-criado via API (a listagem não expõe id direto).
        const lista = await (
            await request.get("/api/brindes", { headers: auth })
        ).json();
        const criado = lista.find((b: any) => b.nome === nome);
        expect(criado).toBeTruthy();
        brindeId = criado.id;
        expect(criado.produto_brinde?.title).toBe(brindeTitle);

        const row = page.locator(".table__row", { hasText: nome });
        await expect(row).toBeVisible();
        await expect(row).toContainText("Carrinho ≥ R$ 250,00");

        // Toggle ativo inline: PUT reflete sem reload de página.
        await expect(row.locator(".switch")).toContainText("Ativo");
        await row.locator(".switch").click();
        await expect(row.locator(".switch")).toContainText("Inativo");

        // Link da condição (2ª coluna) reabre a edição com os dados repovoados.
        await page.goto(`/admin/brindes/cadastro/${brindeId}`);
        await expect(page.getByLabel("Nome do brinde")).toHaveValue(nome);
        await expect(page.getByLabel("Valor mínimo (R$)")).toHaveValue("250");
        await expect(
            page.locator(".produto-autocomplete", {
                hasText: "Produto do brinde",
            })
        ).toContainText(brindeTitle);
    } finally {
        if (brindeId) {
            await request.delete(`/api/brindes/${brindeId}`, { headers: auth });
        }
    }
});

test("edição de brinde por categoria pré-seleciona a categoria salva", async ({
    page,
    request,
}) => {
    const auth = { Authorization: `Bearer ${await token(request)}` };

    const categorias = await (
        await request.get("/api/categorias/nos?grupo=tipo", { headers: auth })
    ).json();
    const categoria = categorias.data[0];

    const busca = await (
        await request.get("/api/produtos/busca?q=ade&pagina=1", {
            headers: auth,
        })
    ).json();

    const nome = `E2E Categoria ${Date.now()}`;
    await request.post("/api/brindes", {
        headers: auth,
        data: {
            nome,
            condicao_tipo: "valor_categoria",
            condicao_valor: 100,
            condicao_categoria_id: categoria.id,
            brinde_produto_id: busca.data[0].id,
            publico: "ambos",
        },
    });

    const lista = await (
        await request.get("/api/brindes", { headers: auth })
    ).json();
    const criado = lista.find((b: any) => b.nome === nome);

    try {
        await login(page);
        await page.goto(`/admin/brindes/cadastro/${criado.id}`);

        // Regressão: o select de categoria precisa refletir a categoria salva
        // mesmo com as opções chegando por fetch async depois do reset().
        const select = page.locator('select[name="condicao_categoria_id"]');
        await expect(select).toHaveValue(String(categoria.id));
    } finally {
        await request.delete(`/api/brindes/${criado.id}`, { headers: auth });
    }
});

test("listagem ajusta a prioridade pelo stepper e persiste via PUT", async ({
    page,
    request,
}) => {
    const auth = { Authorization: `Bearer ${await token(request)}` };

    const busca = await (
        await request.get("/api/produtos/busca?q=ade&pagina=1", {
            headers: auth,
        })
    ).json();

    const nome = `E2E Prioridade ${Date.now()}`;
    await request.post("/api/brindes", {
        headers: auth,
        data: {
            nome,
            condicao_tipo: "valor_total",
            condicao_valor: 200,
            brinde_produto_id: busca.data[0].id,
            publico: "ambos",
            prioridade: 3,
        },
    });

    const lista = await (
        await request.get("/api/brindes", { headers: auth })
    ).json();
    const criado = lista.find((b: any) => b.nome === nome);

    try {
        await login(page);
        await page.goto("/admin/brindes/listagem");

        // Escopa pela linha cujo link de edição aponta pro id criado (único).
        const row = page.locator(".table__row", {
            has: page.locator(`a[href$="/brindes/cadastro/${criado.id}"]`),
        });
        await expect(row.locator(".brindes__prioridade-valor")).toHaveText("3");

        // ↑ sobe a prioridade em 1 (3 → 4) e recarrega a tabela reordenada.
        await row.getByRole("button", { name: "Aumentar prioridade" }).click();

        await expect
            .poll(async () => {
                const atual = await (
                    await request.get(`/api/brindes/${criado.id}`, {
                        headers: auth,
                    })
                ).json();
                return atual.prioridade;
            })
            .toBe(4);
    } finally {
        await request.delete(`/api/brindes/${criado.id}`, { headers: auth });
    }
});

test("cadastro valida condição obrigatória e alterna variações de condição", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/brindes/cadastro");

    // Sem nome, valor nem brinde, o submit dispara a validação do yup.
    await page.getByRole("button", { name: "Criar brinde" }).click();
    await expect(
        page.getByText("Informe o valor da condição para este tipo de brinde.")
    ).toBeVisible();

    // Trocar para "Produto gatilho" troca o campo alvo para busca + quantidade.
    await page.getByRole("radio", { name: /Produto gatilho/ }).click();
    await expect(
        page.locator(".produto-autocomplete", { hasText: "Produto gatilho" })
    ).toBeVisible();
    await expect(page.getByLabel("Quantidade gatilho")).toBeVisible();
    await expect(page.getByLabel("Valor mínimo (R$)")).toHaveCount(0);

    // Trocar para "Valor por categoria" mostra valor + select de categoria.
    await page.getByRole("radio", { name: /Valor por categoria/ }).click();
    await expect(page.getByLabel("Valor mínimo (R$)")).toBeVisible();
    await expect(
        page.locator('select[name="condicao_categoria_id"]')
    ).toBeVisible();
});

test("os limites por cliente e geral aparecem independentes do público (ADR 0011 §6)", async ({ page }) => {
    await login(page);
    await page.goto("/admin/brindes/cadastro");

    const porCliente = page.getByLabel("Limite por cliente", { exact: true });
    const periodo = page.getByLabel("Limite por cliente vale"); // #154: no total / por mês
    const geral = page.getByLabel("Limite geral da promoção");

    for (const publico of ["ambos", "convidado", "logado"]) {
        await page.locator('select[name="publico"]').selectOption(publico);
        await expect(porCliente).toBeVisible();
        await expect(periodo).toHaveValue("sempre");
        await expect(geral).toBeVisible();
    }
    await periodo.selectOption("mes");
    await expect(periodo).toHaveValue("mes");
});
