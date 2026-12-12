// Prints do módulo Categorias e do cadastro de produto ("Onde aparece" em árvore), tirados da app local.
// Uso: node e2e/ux-categorias-shots.mjs <pasta de saída> [url do painel, padrão http://localhost:8162/admin]
// Precisa do stack de pé (scripts/setup.sh, que importa o seed com a árvore) e do build do CMS (`yarn build`).
// Login: admin@local.test / password (seed). MOVER_MODELO=1 inclui mover um modelo para outra marca.
// Os prints saem do banco local (seed fictício); se o banco tiver dado real de um backup de prod, não publique as telas.
import { chromium } from "@playwright/test";
import fs from "fs";
import path from "path";

const [saida, base = "http://localhost:8162/admin"] = process.argv.slice(2);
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

    // Nomes vêm do banco (seed fictício ou real): tipo com subtipos, marca com modelos e outra marca.
    const nos = (await api("categorias/nos")).data;
    const raizCom = (grupo) => nos.filter((n) => n.grupo === grupo && !n.parent_id && n.status_id === 1 && nos.some((f) => f.parent_id === n.id));
    const tipoPai = raizCom("tipo")[0];
    const [marca, outraMarca] = raizCom("moto");
    const modelos = nos.filter((n) => n.parent_id === marca.id);

    // ---------------- Categorias
    await page.goto(`${base}/categorias`);
    await page.waitForSelector(".cat__arvore");
    await foto("categorias-1-visao-geral");

    await linha(tipoPai.title).locator(".cat__nome").click();
    await page.waitForSelector(".cat__produtos, .cat__bloco .cat__mudo");
    await page.waitForTimeout(800);
    await foto("categorias-2-tipo-com-produtos");

    await linha(marca.title).locator(".cat__seta").click();
    await linha(modelos[0].title).locator(".cat__nome").click();
    await page.waitForTimeout(800);
    await foto("categorias-3-marca-aberta-modelo");

    await linha(marca.title).hover();
    await linha(marca.title).locator(".cat__mais").click();
    await page.waitForSelector(".cat__form input[name=title]");
    await page.fill(".cat__form input[name=title]", "Modelo novo");
    await foto("categorias-4-novo-modelo");

    await page.fill(".cat__busca", modelos[1].title.slice(0, 4));
    await foto("categorias-5-busca");
    await page.fill(".cat__busca", "");

    await grupo("Cores").click();
    await page.locator(".cat__grupo", { has: grupo("Cores") }).locator(".cat__nome").first().click();
    await page.waitForTimeout(800);
    await foto("categorias-6-cor");

    // Mover: escolhe o destino em "Mover para…", confirma, fotografa e devolve ao pai original (o banco não muda).
    const moverEVoltar = async (no, destino, origem, prefixo) => {
        await page.fill(".cat__busca", no.title);
        await linha(no.title).locator(".cat__nome").click();
        await page.waitForSelector(".cat__mover");
        await foto(`${prefixo}-a-opcao`);
        await page.selectOption(".cat__mover", { label: destino });
        await page.waitForSelector(".swal2-popup");
        await foto(`${prefixo}-b-confirmar`, { pagina: false });
        await page.click(".swal2-confirm");
        await page.waitForTimeout(1200);
        await page.fill(".cat__busca", "");
        await foto(`${prefixo}-c-movido`);
        await page.selectOption(".cat__mover", { label: origem });
        await page.click(".swal2-confirm");
        await page.waitForTimeout(1000);
    };
    const subtipo = nos.find((n) => n.parent_id === tipoPai.id);
    const outroTipo = nos.find((n) => n.grupo === "tipo" && !n.parent_id && n.id !== tipoPai.id && n.status_id === 1);
    if (subtipo && outroTipo) await moverEVoltar(subtipo, outroTipo.title, tipoPai.title, "categorias-7-mover-tipo");
    // MOVER_MODELO=1: modelo para a outra marca (depende da API de mover modelo).
    if (process.env.MOVER_MODELO && outraMarca)
        await moverEVoltar(modelos[modelos.length - 1], outraMarca.title, marca.title, "categorias-8-mover-modelo");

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
    await chip(tipoPai.title).click();
    await chip(marca.title).click();
    await chip(modelos[0].title).click();
    await chip(modelos[1].title).click();
    await page.locator(".onde__detalhes summary").click();
    await page.locator(".onde__detalhes .produtos__chip:not(.produtos__chip--novo)").first().click();
    await foto("produtos-3-novo-tipo-marca-modelos", { alvo: card });

    await page.locator(".onde .produtos__chip--novo", { hasText: `Novo modelo ${marca.title}` }).click();
    await page.fill(".onde__novo input", "Modelo novo");
    await foto("produtos-4-novo-criando-modelo", { alvo: card });
    await page.keyboard.press("Escape");

    await page.getByRole("button", { name: "Salvar produto" }).click();
    await page.waitForTimeout(600);
    await foto("produtos-5-novo-erros");

    const tabela = await api(`produtos/table?offset=0&limit=1&orderColumn=title&orderDir=asc&categoria_no=${modelos[0].id}`);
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
