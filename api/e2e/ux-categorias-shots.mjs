// Prints do módulo Categorias e do cadastro de produto ("Onde aparece" em árvore), tirados da app local.
// Uso: node e2e/ux-categorias-shots.mjs <pasta de saída> [url do painel, padrão http://localhost:8189/admin]
// Precisa do stack de pé (scripts/setup.sh), do build do CMS (`npx vite build`) e da árvore espelhada
// (`php artisan catalogo:migrar-arvore --force`). Login: admin@local.test / password (seed).
// Os prints saem do banco local: com o baseline real, não publique telas com dados de cliente.
import { chromium } from "@playwright/test";
import fs from "fs";
import path from "path";

const [saida, base = "http://localhost:8189/admin"] = process.argv.slice(2);
if (!saida) {
    console.error("Uso: node e2e/ux-categorias-shots.mjs <pasta de saída> [url do painel]");
    process.exit(1);
}
fs.mkdirSync(saida, { recursive: true });

const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH });
const gerados = [];

for (const [tela, viewport] of [["desktop", { width: 1440, height: 900 }], ["mobile", { width: 390, height: 844 }]]) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: tela === "mobile" ? 2 : 1 });
    const page = await context.newPage();
    page.on("pageerror", (e) => console.log(`[${tela}] erro na página:`, e.message));

    await page.goto(`${base}/login`);
    await page.fill("input[name=email]", "admin@local.test");
    await page.fill("input[name=senha]", "password");
    await page.click("button[type=submit]");
    await page.waitForURL((u) => !u.pathname.endsWith("/login"));

    const api = (rota) =>
        page.evaluate(async (r) => {
            const token = localStorage.getItem("@universal:token")?.replace(/"/g, "");
            const resp = await fetch(`/api/${r}`, { headers: { Authorization: `Bearer ${token}`, Accept: "application/json" } });
            return resp.json();
        }, rota);

    const foto = async (nome, { alvo, pagina = true } = {}) => {
        await page.waitForTimeout(500);
        await page.addStyleTag({ content: ".produtos__barra { position: static !important }" });
        const arquivo = path.join(saida, `${nome}-${tela}.png`);
        if (alvo) await page.locator(alvo).first().screenshot({ path: arquivo });
        else await page.screenshot({ path: arquivo, fullPage: pagina });
        gerados.push(arquivo);
    };
    const linha = (titulo) => page.locator(".cat__no", { has: page.locator(".cat__nome", { hasText: new RegExp(`^${titulo}`) }) }).first();
    const grupo = (titulo) => page.locator(".cat__grupo-nome", { hasText: titulo });

    // ---------------- Categorias
    await page.goto(`${base}/categorias`);
    await page.waitForSelector(".cat__arvore");
    await foto("categorias-1-visao-geral");

    await linha("Protetores").locator(".cat__nome").click();
    await page.waitForSelector(".cat__produtos, .cat__bloco .cat__mudo");
    await page.waitForTimeout(800);
    await foto("categorias-2-tipo-com-produtos");

    await linha("Honda").locator(".cat__seta").click();
    await linha("Biz").locator(".cat__nome").click();
    await page.waitForTimeout(800);
    await foto("categorias-3-marca-aberta-modelo");

    await linha("Honda").hover();
    await linha("Honda").locator(".cat__mais").click();
    await page.waitForSelector(".cat__form input[name=title]");
    await page.fill(".cat__form input[name=title]", "CB 300F");
    await foto("categorias-4-novo-modelo");

    await page.fill(".cat__busca", "titan");
    await foto("categorias-5-busca");
    await page.fill(".cat__busca", "");

    await grupo("Cores").click();
    await page.locator(".cat__grupo", { has: grupo("Cores") }).locator(".cat__nome").first().click();
    await page.waitForTimeout(800);
    await foto("categorias-6-cor");

    // Mover: um modelo sem produtos vai da Honda para a Yamaha (e volta, para não mudar o banco).
    const nosAntes = (await api("categorias/nos")).data;
    const honda = nosAntes.find((n) => n.grupo === "moto" && n.title === "Honda");
    const avulso = nosAntes.find((n) => n.parent_id === honda.id && !n.visibilidade?.produtos);
    if (avulso) {
        await page.fill(".cat__busca", avulso.title);
        await linha(avulso.title).locator(".cat__nome").click();
        await page.waitForSelector(".cat__mover");
        await foto("categorias-7-mover-opcao");
        await page.selectOption(".cat__mover", { label: "Yamaha" });
        await page.waitForSelector(".swal2-popup");
        await foto("categorias-8-mover-confirmar", { pagina: false });
        await page.click(".swal2-confirm");
        await page.waitForTimeout(1200);
        await foto("categorias-9-movido");
        await page.selectOption(".cat__mover", { label: "Honda" });
        await page.click(".swal2-confirm");
        await page.waitForTimeout(1000);
        await page.fill(".cat__busca", "");
    }

    // ---------------- Produtos
    await page.goto(`${base}/produtos/listagem`);
    await page.waitForLoadState("networkidle");
    await foto("produtos-1-lista");

    await page.goto(`${base}/produtos/cadastro`);
    await page.waitForSelector(".onde");
    const card = ".card:has(.onde)";
    await foto("produtos-2-novo-onde-aparece-vazio", { alvo: card });

    const chip = (texto, dentro = ".onde") => page.locator(`${dentro} .produtos__chip`, { hasText: new RegExp(`^${texto}`) }).first();
    // Tipo com subtipo abre o 2º nível; marca abre os modelos.
    const nos = (await api("categorias/nos")).data;
    const comFilho = nos.find((n) => n.grupo === "tipo" && !n.parent_id && n.status_id === 1 && nos.some((f) => f.parent_id === n.id && f.status_id === 1));
    if (comFilho) await chip(comFilho.title).click();
    await chip("Honda").click();
    await chip("Biz").click();
    await chip("Titan").click();
    await page.locator(".onde__detalhes summary").click();
    await chip("125").click();
    await foto("produtos-3-novo-tipo-marca-modelos", { alvo: card });

    await page.locator(".onde .produtos__chip--novo", { hasText: "Novo modelo Honda" }).click();
    await page.fill(".onde__novo input", "CB 300F");
    await foto("produtos-4-novo-criando-modelo", { alvo: card });
    await page.keyboard.press("Escape");

    await page.getByRole("button", { name: "Salvar produto" }).click();
    await page.waitForTimeout(600);
    await foto("produtos-5-novo-erros");

    const biz = nos.find((n) => n.grupo === "moto" && n.title === "Biz");
    const tabela = await api(`produtos/table?offset=0&limit=1&orderColumn=title&orderDir=asc&categoria_no=${biz.id}`);
    const produtoId = tabela.records[0]?.id;
    if (produtoId) {
        await page.goto(`${base}/produtos/cadastro/${produtoId}`);
        await page.waitForSelector(".onde");
        await foto("produtos-6-edicao-onde-aparece", { alvo: card });
        await foto("produtos-7-edicao-pagina");
    }
    await context.close();
}
await browser.close();
console.log(gerados.join("\n"));
