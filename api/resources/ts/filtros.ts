/**
 * Drawer "Filtros" do catálogo do site, com o comportamento do FilterDrawer do app (app/components/overlays/FilterDrawer.tsx):
 * seções de GET /api/categorias/facetas, cascata `depends_on`, cor em swatch, ano em chips, modelo com busca filtrado
 * pelas marcas, contagem ao vivo de GET /api/categorias/contagens e "Limpar tudo". Aplicar = submit GET do form
 * (`filtros[faceta][]=slug`), e o servidor filtra pelo mesmo CategoriaArvoreService.
 */
import axios from "axios";

export type Selecao = Record<string, string[]>;
type Opcao = { slug: string; label: string; parent_slug: string | null; metadata: { hex?: string } | null };
export type Faceta = { slug: string; label: string; depends_on: string | null; render_type: string; options: Opcao[] };
type Contagem = { total: number; filtros: { slug: string; options: { slug: string; total: number }[] }[] };

/** Tira, em cascata, a seleção cuja faceta-pai ficou vazia (limpar a marca limpa modelo → cilindrada → ano). */
export function podarCascata(sel: Selecao, facetas: Faceta[]): Selecao {
    const out: Selecao = Object.fromEntries(Object.entries(sel).filter(([, v]) => v.length));
    const pai = Object.fromEntries(facetas.map((f) => [f.slug, f.depends_on]));
    let mudou = true;
    while (mudou) {
        mudou = false;
        for (const slug of Object.keys(out)) {
            if (pai[slug] && !out[pai[slug] as string]) {
                delete out[slug];
                mudou = true;
            }
        }
    }
    return out;
}

export function alternar(sel: Selecao, faceta: string, slug: string): Selecao {
    const atual = sel[faceta] ?? [];
    return { ...sel, [faceta]: atual.includes(slug) ? atual.filter((s) => s !== slug) : [...atual, slug] };
}

/** Seções que aparecem: sem pai, ou com o pai escolhido. */
export function secoesVisiveis(facetas: Faceta[], sel: Selecao): Faceta[] {
    return facetas.filter((f) => !f.depends_on || (sel[f.depends_on]?.length ?? 0) > 0);
}

export function parametros(contexto: Record<string, string>, sel: Selecao): URLSearchParams {
    const p = new URLSearchParams(contexto);
    for (const [faceta, slugs] of Object.entries(sel)) slugs.forEach((s) => p.append(`filtros[${faceta}][]`, s));
    p.set("preview_limit", "1");
    return p;
}

/** Preto contrasta mais que branco (luminância WCAG > 0,179)? Decide a cor do ✓ sobre o swatch. Hex inválido: escura. */
export function corClara(hex: string): boolean {
    const m = /^#?([0-9a-f]{6})$/i.exec(hex);
    if (!m) return false;
    const [r, g, b] = [0, 2, 4].map((i) => {
        const c = parseInt(m[1].slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.179;
}

const esc = (s: string) => s.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

export function iniciarFiltros(painel: HTMLDialogElement, abrir: HTMLElement): void {
    const secoes = painel.querySelector(".filtros__secoes") as HTMLElement;
    const ver = painel.querySelector(".filtros__ver") as HTMLButtonElement;
    const limpar = painel.querySelector(".filtros__limpar") as HTMLButtonElement;
    const contexto: Record<string, string> = JSON.parse(painel.dataset.contexto || "{}");
    const aplicada: Selecao = JSON.parse(painel.dataset.filtros || "{}");
    let sel: Selecao = aplicada;
    let facetas: Faceta[] | null = null;
    let contagem: Map<string, number> | null = null;
    let busca = "";
    let pedido = 0;
    let espera: ReturnType<typeof setTimeout> | undefined;

    const total = (faceta: string, slug: string) => contagem?.get(`${faceta}:${slug}`);

    const opcao = (f: Faceta, o: Opcao, classe: string, conteudo: string) => {
        const marcada = sel[f.slug]?.includes(o.slug) ?? false;
        const n = total(f.slug, o.slug);
        // Marcada fica habilitada mesmo com 0: senão não dá para desmarcar.
        // aria-disabled (não disabled): segue focável e o leitor de tela anuncia "indisponível"; o clique é barrado abaixo.
        const desabilitada = n === 0 && !marcada;
        return `<label class="${classe}${desabilitada ? ` ${classe}--off` : ""}">
            <input type="checkbox" name="filtros[${esc(f.slug)}][]" value="${esc(o.slug)}" ${marcada ? "checked" : ""} ${desabilitada ? 'aria-disabled="true"' : ""}>
            ${conteudo}${n !== undefined && classe !== "filtros__cor" ? ` <span class="filtros__n">(${n})</span>` : ""}</label>`;
    };

    const corpo = (f: Faceta) => {
        if (f.render_type === "color_swatch") {
            return `<div class="filtros__cores">${f.options.map((o) => opcao(f, o, "filtros__cor",
                `<span class="filtros__amostra${corClara(o.metadata?.hex ?? "#cccccc") ? " filtros__amostra--clara" : ""}" style="background:${esc(o.metadata?.hex ?? "#cccccc")}"></span><span class="filtros__rotulo">${esc(o.label)}</span>`)).join("")}</div>`;
        }
        if (f.slug === "modelo_moto") {
            const marcas = sel.marca_moto ?? [];
            const q = busca.toLowerCase();
            const linhas = f.options.map((o) => {
                const fora = (marcas.length > 0 && !marcas.includes(o.parent_slug ?? "")) || !o.label.toLowerCase().includes(q);
                // Fora da busca fica escondido (não removido): o modelo já marcado continua indo no submit.
                return opcao(f, o, "filtros__linha", esc(o.label)).replace("<label", `<label${fora ? " hidden" : ""}`);
            });
            const vazio = !f.options.some((o) => (!marcas.length || marcas.includes(o.parent_slug ?? "")) && o.label.toLowerCase().includes(q));
            return `<input type="search" class="filtros__busca" placeholder="Buscar modelo…" aria-label="Buscar modelo" value="${esc(busca)}">
                <div class="filtros__linhas">${linhas.join("")}</div>
                ${vazio ? `<p class="filtros__aviso">Nenhum modelo para “${esc(busca)}”</p>` : ""}`;
        }
        return `<div class="filtros__chips">${f.options.map((o) => opcao(f, o, "filtros__chip", esc(o.label))).join("")}</div>`;
    };

    const desenhar = () => {
        if (!facetas) return;
        // Redesenhar troca os elementos: devolve o foco ao mesmo campo (teclado e leitor de tela não perdem o lugar).
        const ativo = document.activeElement as HTMLInputElement | null;
        const foco = ativo && secoes.contains(ativo)
            ? (ativo.classList.contains("filtros__busca") ? ".filtros__busca" : `input[name="${CSS.escape(ativo.name)}"][value="${CSS.escape(ativo.value)}"]`)
            : null;
        // Dentro de uma categoria, "Tipo de produto" só teria os outros tipos com (0): sai.
        secoes.innerHTML = secoesVisiveis(facetas, sel).filter((f) => f.options.length && !(f.slug === "tipo_produto" && contexto.categoria_slug))
            .map((f) => `<fieldset class="filtros__secao"><legend class="filtros__legenda">${esc(f.label)}</legend>${corpo(f)}</fieldset>`).join("");
        const campo = foco ? secoes.querySelector<HTMLInputElement>(foco) : null;
        campo?.focus();
        if (campo?.type === "search") campo.setSelectionRange(busca.length, busca.length);
        limpar.disabled = !Object.values(sel).some((v) => v.length);
    };

    const contar = () => {
        clearTimeout(espera);
        espera = setTimeout(async () => {
            const meu = ++pedido;
            try {
                const { data } = await axios.get<{ data: Contagem }>(`/api/categorias/contagens?${parametros(contexto, sel)}`);
                if (meu !== pedido) return; // resposta velha de uma seleção que já mudou
                contagem = new Map(data.data.filtros.flatMap((f) => f.options.map((o) => [`${f.slug}:${o.slug}`, o.total] as const)));
                ver.textContent = `Ver ${data.data.total} ${data.data.total === 1 ? "produto" : "produtos"}`;
                desenhar();
            } catch {
                if (meu === pedido) ver.textContent = "Ver produtos";
            }
        }, 250);
    };

    secoes.addEventListener("click", (e) => {
        if ((e.target as HTMLElement).getAttribute("aria-disabled") === "true") e.preventDefault();
    });
    secoes.addEventListener("change", (e) => {
        const alvo = e.target as HTMLInputElement;
        const faceta = alvo.name.match(/^filtros\[(.+)\]\[\]$/)?.[1];
        if (!faceta || !facetas) return;
        sel = podarCascata(alternar(sel, faceta, alvo.value), facetas);
        desenhar();
        contar();
    });
    secoes.addEventListener("input", (e) => {
        if (!(e.target as HTMLElement).classList.contains("filtros__busca")) return;
        busca = (e.target as HTMLInputElement).value;
        desenhar();
    });
    limpar.addEventListener("click", () => {
        sel = {};
        desenhar();
        contar();
    });
    painel.querySelector(".filtros__fechar")?.addEventListener("click", () => painel.close());
    // showModal já prende o foco e fecha no Esc; ao fechar (X, Esc ou fundo), o foco volta ao botão.
    painel.addEventListener("close", () => abrir.focus());
    // Clique no fundo (fora do form) fecha, como o sheet do app.
    painel.addEventListener("click", (e) => e.target === painel && painel.close());

    abrir.addEventListener("click", async () => {
        sel = aplicada; // reabrir descarta o rascunho não aplicado, como no app
        busca = "";
        painel.showModal();
        contar();
        if (facetas) return desenhar();
        try {
            facetas = (await axios.get<{ data: Faceta[] }>("/api/categorias/facetas")).data.data;
            desenhar();
        } catch {
            secoes.innerHTML = `<p class="filtros__aviso">Não foi possível carregar os filtros. Tente de novo.</p>`;
        }
    });
}

const painel = document.querySelector<HTMLDialogElement>("#filtros-painel");
const abrir = document.querySelector<HTMLElement>(".filtros__abrir");
if (painel && abrir) iniciarFiltros(painel, abrir);
