import store from "./store";
import carrinho from "./slices/carrinhoSlice";
import { delay } from "lodash";
import { embalagemPadrao, rotuloAdicionar, rotulosCurtosEmbalagem } from "./precoUnitario";
import { createApp } from "vue";
import { Variante, varianteDaOpcao } from "./variantes";

export interface Foto {
    id: number;
    path: string;
    thumb_path: string;
    url: string;
    thumb_url: string;
}

export interface Quantidade {
    id: number;
    prev_price: number | null;
    price: number;
    quantidade: number;
    quantidade_tipo: number;
    label: string;
    unidade?: "un" | "par";
}

interface Produto {
    id: number;
    title: string;
    status_id: number;
    categoria_id: number;
    quantidades: Quantidade[];
    fotos: Foto[];
    /** Variações (#180): grupos de opção, ex. Modelo [KS, ES] e Cor [Azul, Preto]. */
    variacoes?: { nome: string; valores: string[] }[] | null;
    /** Variantes (ADR 0022): versão + cor (nome, hex). O rótulo é o valor do grupo "Opção". */
    variantes?: Variante[] | null;
}

interface Combinacao {
    chave: string;
    opcoes: string[];
    quantidade: number;
    /** Amostra de cor da variante, quando houver. */
    hex: string | null;
}

/** Todas as combinações dos grupos, na ordem: [KS, Azul], [KS, Preto], [ES, Azul]… */
export function combinacoesDe(grupos: Produto["variacoes"], variantes?: Produto["variantes"]): Combinacao[] {
    const validos = (grupos ?? []).filter((g) => g && Array.isArray(g.valores) && g.valores.length > 0);
    if (validos.length === 0) return [];

    return validos
        .reduce<string[][]>((acc, g) => acc.flatMap((prefixo) => g.valores.map((v) => [...prefixo, v])), [[]])
        .map((opcoes) => ({ chave: JSON.stringify(opcoes), opcoes, quantidade: 0, hex: varianteDaOpcao(variantes, opcoes)?.cor?.hex ?? null }));
}

const produtos = document.querySelector(".produtos__list");
const { addItem } = carrinho.actions;

const adicionadoListener = function (this: HTMLButtonElement) {
    delay(() => {
        this.classList.remove("produto__action--adicionado");

        this.removeEventListener("transitionend", adicionadoListener);
    }, 1000);
};

const modalApp = createApp({
    data() {
        return {
            quantidade_produtos: [],
            quantidade_produto_id: 0,
            quantidade: 1,
            combinacoes: [] as Combinacao[],
            variacoesTitulo: "",
            variacoesErro: false,
            estreita: false,
            callback: () => { },
        };
    },
    computed: {
        // Tela estreita (celular): o select nativo cortava "embalagem com 5 un…"; usa o rótulo curto do app.
        rotulosEmbalagem(): string[] {
            const completos = (this.quantidade_produtos as Quantidade[]).map((q) => q.label);
            return (this.estreita && rotulosCurtosEmbalagem(this.quantidade_produtos as Quantidade[])) || completos;
        },
        // Pacote: "Adicionar · R$ 229,00" (preço × quantidade ou × total das variações); senão o rótulo de sempre.
        rotuloAdicionar(): string {
            const pkg = (this.quantidade_produtos as Quantidade[])[this.quantidade_produto_id as number];
            const qtd = (this.combinacoes as Combinacao[]).length ? (this as any).variacoesTotal : Math.floor(Number(this.quantidade)) || 1;
            const rotulo = qtd > 0 ? rotuloAdicionar(pkg as any, qtd) : "Adicionar";
            return rotulo === "Adicionar" ? "Adicionar produto" : rotulo;
        },
        variacoesTotal(): number {
            return (this.combinacoes as Combinacao[]).reduce(
                (soma, c) => soma + Math.max(0, Math.floor(Number(c.quantidade)) || 0),
                0
            );
        },
    },
    methods: {
        mudarVariacao(index: number, delta: number) {
            const combinacao = (this.combinacoes as Combinacao[])[index];
            combinacao.quantidade = Math.max(0, (Math.floor(Number(combinacao.quantidade)) || 0) + delta);
            this.variacoesErro = false;
        },
        setQuantidadeProduto(quantidadeProdutos: Quantidade[]) {
            this.quantidade_produtos = quantidadeProdutos;
        },
        setCallback(callback: () => {}) {
            this.callback = callback;
        },
    },
}).mount(".home__modal");

produtos?.addEventListener("click", async (e: Event) => {
    const element = e.target as HTMLElement;

    if (!element.classList.contains("produto__action")) return;

    element.classList.remove("produto__action--adicionado");
    const modal = document.querySelector(".modal");
    const dataProduto = element.parentElement?.getAttribute("data-produto");
    const produto = JSON.parse(dataProduto as any) as Produto;

    await new Promise((resolve, reject) => {
        modal?.classList.toggle("modal--open");
        (modalApp.$data as any).quantidade = 1;
        (modalApp.$data as any).estreita = window.matchMedia("(max-width: 479px)").matches;
        (modalApp.$data as any).quantidade_produtos = produto.quantidades;
        // #156: vem escolhida a embalagem mais econômica (a 1ª se nenhuma economiza).
        (modalApp.$data as any).quantidade_produto_id = embalagemPadrao(produto.quantidades);
        const grupos = (produto.variacoes ?? []).filter((g) => g?.valores?.length);
        (modalApp.$data as any).combinacoes = combinacoesDe(grupos, produto.variantes);
        (modalApp.$data as any).variacoesTitulo = grupos.map((g) => g.nome.toLowerCase()).join(" e ");
        (modalApp.$data as any).variacoesErro = false;
        (modalApp.$data as any).callback = () => {
            const variacoes = ((modalApp.$data as any).combinacoes as Combinacao[])
                .map((c) => ({ opcoes: [...c.opcoes], quantidade: Math.floor(Number(c.quantidade)) || 0 }))
                .filter((v) => v.quantidade >= 1);

            // Produto com variações só entra com a quantidade detalhada por opção.
            if (grupos.length && variacoes.length === 0) {
                (modalApp.$data as any).variacoesErro = true;
                return;
            }

            store.dispatch(
                addItem({
                    ...(variacoes.length ? { variacoes } : {}),
                    id: produto.id,
                    title: produto.title,
                    categoria_id: produto.categoria_id,
                    ...(produto.variantes?.length ? { variantes: produto.variantes } : {}),
                    quantidade: (modalApp.$data as any).quantidade,
                    foto: produto.fotos[0] || null,
                    quantidade_produto: produto.quantidades[(modalApp.$data as any).quantidade_produto_id],
                })
            );
            modal?.classList.toggle("modal--open");
            resolve(true);
        };
    });

    element.addEventListener("transitionend", adicionadoListener);
    element.classList.add("produto__action--adicionado");
});
