import { expect, Page, test } from "@playwright/test";

// Cobre a issue #93 + remodelagem da UX de Recomendações (#93/#94/#95):
// CRUD via UI real (cadastro guiado em 3 passos com busca inline de produto),
// toggle inline na listagem e detalhe de métricas. Usa produtos do seed (não
// cria produto novo — ProdutoRequest exige foto/quantidade) e remove a regra ao fim.

const ADMIN_EMAIL = "admin@local.test";
const ADMIN_SENHA = "password";

async function login(page: Page) {
    await page.goto("/admin/login");
    await page.getByLabel("E-mail").fill(ADMIN_EMAIL);
    await page.getByLabel("Senha", { exact: true }).fill(ADMIN_SENHA);
    await page.getByRole("button", { name: "Entrar" }).click();
    await page.waitForURL((url) => !url.pathname.includes("login"));
}

// Busca inline (ProdutoAutocomplete): digita no campo do bloco identificado
// pelo label, espera o dropdown e seleciona a opção no índice pedido.
// Retorna o nome do produto escolhido (sem o "#id") para asserções posteriores.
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

test("admin cria recomendação pela busca inline, alterna ativo e vê métricas", async ({
    page,
    request,
}) => {
    const loginResponse = await request.post("/api/login", {
        data: { email: ADMIN_EMAIL, senha: ADMIN_SENHA, lembrar_senha: false },
    });
    expect(loginResponse.ok()).toBeTruthy();
    const { token } = await loginResponse.json();

    let recomendacaoId: number | null = null;

    try {
        await login(page);
        await page.goto("/admin/recomendacoes/cadastro");

        // Gatilho por produto é o card default selecionado.
        await expect(
            page.getByRole("radio", { name: /Produto/ }).first()
        ).toHaveAttribute("aria-checked", "true");

        const gatilhoTitle = await selecionarProduto(
            page,
            "Produto gatilho",
            "ade",
            0
        );
        const recomendadoTitle = await selecionarProduto(
            page,
            "Produto recomendado",
            "ade",
            1
        );

        // A prévia da regra reflete os dois produtos escolhidos.
        const preview = page.locator(".recomendacoes__preview");
        await expect(preview).toContainText(gatilhoTitle);
        await expect(preview).toContainText(recomendadoTitle);

        await page.getByRole("button", { name: "Criar recomendação" }).click();
        await page.waitForURL((url) =>
            url.pathname.includes("/recomendacoes/listagem")
        );

        // Acha o id da regra recém-criada via API (a listagem não expõe id direto).
        const listResponse = await request.get("/api/recomendacoes", {
            headers: { Authorization: `Bearer ${token}` },
        });
        const criada = (await listResponse.json()).find(
            (r: any) =>
                r.produto_gatilho?.title === gatilhoTitle &&
                r.produto_recomendado?.title === recomendadoTitle
        );
        expect(criada).toBeTruthy();
        recomendacaoId = criada.id;

        // O seed tem regras globais (#121): o gatilho distingue a linha recém-criada.
        const row = page
            .locator(".table__row", { hasText: recomendadoTitle })
            .filter({ hasText: gatilhoTitle });
        await expect(row).toBeVisible();
        await expect(row.locator(".switch")).toContainText("Ativo");

        // Toggle ativo inline (D7): PUT reflete sem reload de página.
        await row.locator(".switch").click();
        await expect(row.locator(".switch")).toContainText("Inativo");

        // Link do gatilho (1ª coluna) abre o detalhe na aba Métricas (default).
        // A linha também tem o link de ação "editar", então escopamos ao 1º.
        await row.getByRole("link").first().click();
        await page.waitForURL((url) =>
            url.pathname.includes(`/recomendacoes/${recomendacaoId}`)
        );
        await expect(
            page.getByRole("button", { name: "Métricas" })
        ).toHaveClass(/recomendacoes__tab--active/);

        // Cabeçalho do detalhe identifica a regra (gatilho → produto) e o status.
        const cabecalho = page.locator(".recomendacoes__detalhe-regra");
        await expect(cabecalho).toContainText(recomendadoTitle);
        await expect(cabecalho).toContainText("Inativa");

        await expect(page.getByText("Sem eventos no período")).toBeVisible();

        // Aba Dados reflete os produtos carregados (edição) como chips.
        await page.getByRole("button", { name: "Dados" }).click();
        await expect(
            page.locator(".produto-autocomplete", {
                hasText: "Produto gatilho",
            })
        ).toContainText(gatilhoTitle);
        await expect(
            page.locator(".produto-autocomplete", {
                hasText: "Produto recomendado",
            })
        ).toContainText(recomendadoTitle);
    } finally {
        if (recomendacaoId) {
            await request.delete(`/api/recomendacoes/${recomendacaoId}`, {
                headers: { Authorization: `Bearer ${token}` },
            });
        }
    }
});

test("edição de regra por categoria pré-seleciona a categoria salva", async ({
    page,
    request,
}) => {
    const { token } = await (
        await request.post("/api/login", {
            data: {
                email: ADMIN_EMAIL,
                senha: ADMIN_SENHA,
                lembrar_senha: false,
            },
        })
    ).json();
    const auth = { Authorization: `Bearer ${token}` };

    const categorias = await (
        await request.get("/api/categorias/nos?grupo=tipo", { headers: auth })
    ).json();
    const categoria = categorias.data[0];

    const busca = await (
        await request.get("/api/produtos/busca?q=ade&pagina=1", {
            headers: auth,
        })
    ).json();
    const produtoRecomendadoId = busca.data[0].id;

    await request.post("/api/recomendacoes", {
        headers: auth,
        data: {
            gatilho_tipo: "categoria",
            gatilho_categoria_id: categoria.id,
            produto_recomendado_id: produtoRecomendadoId,
            prioridade: 0,
            ativo: true,
        },
    });

    const lista = await (
        await request.get("/api/recomendacoes", { headers: auth })
    ).json();
    const criada = lista.find(
        (r: any) =>
            r.gatilho_tipo === "categoria" &&
            r.gatilho_categoria_id === categoria.id
    );

    try {
        await login(page);
        await page.goto(`/admin/recomendacoes/cadastro/${criada.id}`);
        await page.getByRole("button", { name: "Dados" }).click();

        // Regressão: o select de categoria precisa refletir a categoria salva
        // mesmo com as opções chegando por fetch async depois do reset().
        const select = page.locator('select[name="gatilho_categoria_id"]');
        await expect(select).toHaveValue(String(categoria.id));
    } finally {
        await request.delete(`/api/recomendacoes/${criada.id}`, {
            headers: auth,
        });
    }
});

test("listagem ajusta a prioridade pelo stepper e persiste via PUT", async ({
    page,
    request,
}) => {
    const { token } = await (
        await request.post("/api/login", {
            data: {
                email: ADMIN_EMAIL,
                senha: ADMIN_SENHA,
                lembrar_senha: false,
            },
        })
    ).json();
    const auth = { Authorization: `Bearer ${token}` };

    const busca = await (
        await request.get("/api/produtos/busca?q=ade&pagina=1", {
            headers: auth,
        })
    ).json();

    await request.post("/api/recomendacoes", {
        headers: auth,
        data: {
            gatilho_tipo: "global",
            produto_recomendado_id: busca.data[0].id,
            prioridade: 3,
            ativo: true,
        },
    });

    const lista = await (
        await request.get("/api/recomendacoes", { headers: auth })
    ).json();
    const criada = lista.find(
        (r: any) => r.gatilho_tipo === "global" && r.prioridade === 3
    );

    try {
        await login(page);
        await page.goto("/admin/recomendacoes/listagem");

        // Escopa pela linha cujo link de edição aponta pro id criado (único),
        // evitando colisão de título de produto entre linhas.
        const row = page.locator(".table__row", {
            has: page.locator(
                `a[href$="/recomendacoes/cadastro/${criada.id}"]`
            ),
        });
        await expect(
            row.locator(".recomendacoes__prioridade-valor")
        ).toHaveText("3");

        // ↑ sobe a prioridade em 1 (3 → 4) e recarrega a tabela reordenada.
        await row.getByRole("button", { name: "Aumentar prioridade" }).click();

        await expect
            .poll(async () => {
                const atual = await (
                    await request.get(`/api/recomendacoes/${criada.id}`, {
                        headers: auth,
                    })
                ).json();
                return atual.prioridade;
            })
            .toBe(4);
    } finally {
        await request.delete(`/api/recomendacoes/${criada.id}`, {
            headers: auth,
        });
    }
});

test("cadastro valida gatilho de produto obrigatório e alterna variações de gatilho", async ({
    page,
}) => {
    await login(page);
    await page.goto("/admin/recomendacoes/cadastro");

    // Sem gatilho nem produto recomendado, o submit dispara a validação do yup.
    await page.getByRole("button", { name: "Criar recomendação" }).click();
    await expect(
        page.locator(".produto-autocomplete", { hasText: "Produto gatilho" })
    ).toContainText(/gatilho/i);

    // Trocar para "Categoria" troca o campo alvo para o select de categorias.
    await page.getByRole("radio", { name: /Categoria/ }).click();
    await expect(page.locator('select[name="gatilho_categoria_id"]')).toBeVisible();

    // Trocar para "Global" remove o campo de alvo e mostra a explicação.
    await page.getByRole("radio", { name: /Global/ }).click();
    await expect(
        page.locator('select[name="gatilho_categoria_id"]')
    ).toHaveCount(0);
    await expect(page.getByText(/regra global vale como sugestão/i)).toBeVisible();
});
