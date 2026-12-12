// Screenshots da lista e do cadastro de produto do CMS, para docs/ux-produtos/.
// Não precisa do stack: serve o build do Vite e responde a API com dados de exemplo.
// Uso: node e2e/ux-produtos-shots.mjs <rótulo> [pasta do build] [arvore]
//   rótulo: prefixo dos arquivos (antes | depois); "arvore" liga a API da fase 3 (categorias/nos).
import { chromium } from "@playwright/test";
import fs from "fs";
import path from "path";
import { fileURLToPath } from "url";

const aqui = path.dirname(fileURLToPath(import.meta.url));
const [rotulo = "depois", build = path.join(aqui, "../public/build"), arvore] = process.argv.slice(2);
const destino = path.join(aqui, "../../docs/ux-produtos");
fs.mkdirSync(destino, { recursive: true });

const manifest = JSON.parse(fs.readFileSync(path.join(build, "manifest.json"), "utf-8"));
const entrada = manifest["resources/cms/cms.tsx"];
const css = [...(entrada.css ?? []), manifest["resources/cms/cms.sass"]?.file].filter(Boolean);
const html = `<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#000">
${css.map((f) => `<link rel="stylesheet" href="/build/${f}">`).join("")}</head>
<body><div id="app"></div><script type="module" src="/build/${entrada.file}"></script></body></html>`;

const foto = (id, texto, cor) => {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="300" height="270"><rect width="300" height="270" fill="${cor}"/><circle cx="150" cy="120" r="70" fill="#fff" opacity=".85"/><text x="150" y="130" font-family="sans-serif" font-size="26" font-weight="700" text-anchor="middle">${texto}</text></svg>`;
    const url = `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
    return { id, url, thumb_url: url };
};
const categorias = [
    { id: 1, title: "Protetores", parent_id: null, status_id: 1 },
    { id: 2, title: "Cartelas", parent_id: null, status_id: 1 },
    { id: 3, title: "Faixas", parent_id: null, status_id: 1 },
    { id: 4, title: "Kit tank", parent_id: null, status_id: 2 },
];
const status = [null, { title: "Ativo", class: "success" }, { title: "Inativo", class: "danger" }];
const produto = (id, title, codigo, categoria_id, price, status_id, cor, extra = {}) => ({
    id, title, codigo, categoria_id, status_id, description: "Adesivo resinado de alta durabilidade.",
    categoria: categorias.find((c) => c.id === categoria_id), status: status[status_id],
    fotos: [foto(id, title.split(" ")[1] ?? "", cor)],
    quantidade: price ? { price, prev_price: null, quantidade: 1, quantidade_tipo_id: 1 } : null,
    quantidades: price ? [{ price, prev_price: id === 1 ? 42.9 : null, quantidade: 10, quantidade_tipo_id: 2 }] : [],
    variacoes: null, variantes: null, segmentos: [], ...extra,
});
const produtos = [
    produto(1, "Protetor Biz 125 Carbono", "1000", 1, 35, 1, "#d92828", {
        variantes: [
            { versao: "KS", cor: { nome: "Vermelha", hex: "#d92828" } },
            { versao: "ES", cor: { nome: "Vermelha", hex: "#d92828" } },
            { versao: "KS", cor: { nome: "Preta", hex: "#111111" } },
        ],
    }),
    produto(2, "Cartela Flores Honda Pop", "2010", 2, 18.5, 1, "#e85a9b"),
    produto(3, "Cartela Caveiras Titan 160", null, 2, 18.5, 1, "#7a7a7a"),
    produto(4, "Faixa Tanque CG Fan Azul", "3001", 3, 49.9, 2, "#2367d1"),
    produto(5, "Faixa Revenda Bros 160", "3050", 3, 44, 1, "#2e9e4f", { segmentos: [{ id: 1, nome: "Revendas" }] }),
    produto(6, "Protetor Pop 110i Fibra", "1020", 1, null, 1, "#f2c618"),
];
const nos = [
    ...categorias.map((c) => ({ ...c, grupo: "tipo" })),
    ...[[10, "Honda", null], [11, "Biz", 10], [12, "Pop", 10], [13, "Titan", 10], [14, "Bros", 10], [20, "Yamaha", null], [21, "Factor", 20], [30, "Universal", null]]
        .map(([id, title, parent_id]) => ({ id, title, parent_id, grupo: "moto", status_id: 1 })),
    ...["110", "125", "160"].map((title, i) => ({ id: 40 + i, title, parent_id: null, grupo: "cilindrada", status_id: 1 })),
    ...["Até 2017", "2018 em diante"].map((title, i) => ({ id: 50 + i, title, parent_id: null, grupo: "ano", status_id: 1 })),
    ...["Resinado", "Fosco"].map((title, i) => ({ id: 60 + i, title, parent_id: null, grupo: "acabamento", status_id: 1 })),
];

function api(url) {
    const rota = url.pathname.replace(/^\/api\//, "");
    const q = url.searchParams;
    if (rota === "produtos/table") {
        const busca = (q.get("search") ?? "").toLowerCase();
        const records = produtos.filter((p) => `${p.title} ${p.codigo}`.toLowerCase().includes(busca));
        return { records, page_count: 1, total_items: records.length };
    }
    if (rota === "categorias" || rota === "categorias/cadastros") return categorias;
    // O CMS só lê categorias por `categorias/nos` desde o módulo Categorias.
    if (rota === "categorias/nos") return { data: nos.filter((n) => !q.get("grupo") || n.grupo === q.get("grupo")) };
    if (/^produtos\/\d+\/categorias$/.test(rota)) return arvore ? { categoria_id: 1, categoria_ids: [10, 11, 12, 41, 60] } : null;
    if (rota === "quantidade-tipos")
        return [
            { id: 1, title: "Unidade", template: "unidade" },
            { id: 2, title: "Embalagem com unidades", template: "embalagem com 1 unidade", template_plural: "embalagem com {n} unidades" },
        ];
    if (rota === "segmentos")
        return [{ id: 1, nome: "Revendas", ativo: true, produtos_count: 1 }, { id: 2, nome: "Oficinas parceiras", ativo: true, produtos_count: 0 }];
    if (/^segmentos\/\d+\/produtos$/.test(rota)) return { records: [produtos[4]], page_count: 1, total_items: 1 };
    if (/^produtos\/cadastros\/\d+$/.test(rota)) return { data: produtos[0] };
    if (rota.startsWith("produtos/codigos/")) return { data: rota.endsWith("/2010") ? [{ id: 2, title: produtos[1].title }] : [] };
    return [];
}

const recursos = ["produtos", "categorias", "clientes", "pedidos", "segmentos", "usuarios", "cargos", "banners", "cupons", "brindes", "recomendacoes", "campanhas"];
const sessao = {
    isLogged: true,
    user: { id: 1, name: "Gilvan", email: "admin@local.test" },
    permissions: Object.fromEntries(recursos.flatMap((r) => ["view", "list", "create", "edit", "delete"].map((a) => [`${a} ${r}`, true]))),
};

const tipos = { ".js": "text/javascript", ".css": "text/css", ".woff2": "font/woff2", ".ttf": "font/ttf", ".svg": "image/svg+xml", ".png": "image/png" };
// CHROME_PATH: use um Chromium já instalado quando o do Playwright não foi baixado.
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH });
for (const [nome, viewport] of [["desktop", { width: 1440, height: 900 }], ["mobile", { width: 390, height: 844 }]]) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: nome === "mobile" ? 2 : 1 });
    await context.addInitScript((s) => {
        localStorage.setItem("@universal:user", JSON.stringify(s));
        localStorage.setItem("@universal:token", "exemplo");
    }, sessao);
    await context.route("**/*", (route) => {
        const url = new URL(route.request().url());
        if (url.protocol === "data:") return route.continue();
        if (url.hostname !== "cms.exemplo") return route.abort();
        if (url.pathname.startsWith("/build/")) {
            const arquivo = path.join(build, url.pathname.slice(7));
            if (!fs.existsSync(arquivo)) return route.fulfill({ status: 404, body: "" });
            return route.fulfill({ body: fs.readFileSync(arquivo), contentType: tipos[path.extname(arquivo)] ?? "application/octet-stream" });
        }
        if (url.pathname.startsWith("/api/")) {
            const corpo = api(url);
            return corpo === null ? route.fulfill({ status: 404, json: { message: "" } }) : route.fulfill({ json: corpo });
        }
        return route.fulfill({ body: html, contentType: "text/html" });
    });
    const page = await context.newPage();
    page.on("pageerror", (e) => console.log(`[${nome}] erro na página:`, e.message));

    const tirar = async (arquivo, caminho, antes) => {
        await page.goto(`http://cms.exemplo/admin/${caminho}`);
        await page.waitForLoadState("networkidle");
        if (antes) await antes();
        await page.waitForTimeout(400);
        const png = (sufixo) => path.join(destino, `${rotulo}-${arquivo}${sufixo}-${nome}.png`);
        // A barra de salvar fica presa no rodapé da janela: uma foto da janela mostra isso;
        // na foto da página inteira ela é solta, senão sai desenhada no meio do conteúdo.
        if (arquivo === "cadastro-edicao" && rotulo !== "antes") await page.screenshot({ path: png("-janela") });
        await page.addStyleTag({ content: ".produtos__barra { position: static !important }" });
        await page.screenshot({ path: png(""), fullPage: true });
    };
    await tirar("lista", "produtos/listagem");
    await tirar("cadastro-novo", "produtos/cadastro");
    await tirar("cadastro-edicao", "produtos/cadastro/1");
    if (rotulo !== "antes")
        await tirar("cadastro-erros", "produtos/cadastro", () => page.getByRole("button", { name: "Salvar produto" }).click());
    await context.close();
}
await browser.close();
