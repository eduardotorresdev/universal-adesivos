import { createSlice } from "@reduxjs/toolkit";
import { Foto, Quantidade } from "../produto";
import { Variante } from "../variantes";

export interface Produto {
    id: number,
    title: string,
    categoria_id: number,
    status: string,
    foto: Foto | null,
    quantidade: number,
    quantidade_produto: Quantidade,
    /** Variações (#180): quantidade por combinação; `quantidade` é a soma. */
    variacoes?: Variacao[] | null,
    /** Variantes do produto (ADR 0022), só para a amostra de cor; o servidor refaz o snapshot do pedido. */
    variantes?: Variante[] | null,
    desatualizado?: boolean,
    desatualizado_motivo?: string
}

export interface Variacao {
    opcoes: string[],
    quantidade: number,
}

const chaveDaVariacao = (v: Variacao) => JSON.stringify(v.opcoes)

/** Limpa (qtd inteira >= 1) e soma combinações repetidas, preservando a ordem. */
export function somarVariacoes(...listas: (Variacao[] | null | undefined)[]): Variacao[] {
    const porChave = new Map<string, Variacao>()

    for (const lista of listas) {
        for (const v of lista ?? []) {
            const quantidade = Math.floor(Number(v?.quantidade))
            if (!Array.isArray(v?.opcoes) || !(quantidade >= 1)) continue

            const chave = chaveDaVariacao(v)
            const atual = porChave.get(chave)
            porChave.set(chave, { opcoes: [...v.opcoes], quantidade: (atual?.quantidade ?? 0) + quantidade })
        }
    }

    return [...porChave.values()]
}

const totalDasVariacoes = (variacoes: Variacao[]) => variacoes.reduce((soma, v) => soma + v.quantidade, 0)

/** Brinde do preview `POST /api/carrinhos/validacoes` (forma do servidor). */
export interface Brinde {
    brinde_id: number,
    nome: string,
    produto: { id: number, title: string, fotos?: Foto[] } | null,
    quantidade: number,
}

export interface ProximoBrinde extends Brinde {
    meta: number,
    falta: number,
}

// Regra mensal que o cliente já ganhou este mês e que valeria nesta cesta (#154).
export type BrindeJaGanho = Pick<Brinde, 'brinde_id' | 'nome' | 'produto'>;

interface Carrinho {
    itens: Produto[],
    brinde?: Brinde | null,
    proximo_brinde?: ProximoBrinde | null,
    brinde_ja_ganho_no_mes?: BrindeJaGanho | null,
}

const carrinhoJson = localStorage.getItem('@universal:carrinho');
// Só os itens são persistidos: brinde/hint são do preview e se re-preveem.
const initialState:Carrinho = {
    itens: carrinhoJson ? JSON.parse(carrinhoJson).itens ?? [] : []
}

const carrinhoSlice = createSlice({
    name: "carrinho",
    initialState,
    reducers: {
        addItem: (state, action) => {
            const itens = [...state.itens]
            const id = action.payload.id
            const quantidade_produto_id = action.payload.quantidade_produto?.id
            const add = Math.max(1, Math.floor(Number(action.payload.quantidade)) || 1)
            const index = itens.findIndex(item => item.id === id && item.quantidade_produto?.id === quantidade_produto_id)

            // Variações (#180): a linha soma por combinação e a quantidade é o total.
            const variacoesNovas = somarVariacoes(action.payload.variacoes)

            if(variacoesNovas.length) {
                const variacoes = somarVariacoes(index !== -1 ? itens[index].variacoes : null, variacoesNovas)
                const item = {
                    ...(index !== -1 ? itens[index] : action.payload),
                    variacoes,
                    quantidade: totalDasVariacoes(variacoes),
                    desatualizado: false,
                    desatualizado_motivo: undefined
                }

                if(index !== -1) itens[index] = item
                else itens.push(item)

                state.itens = itens
                return
            }

            if(index !== -1) {
                const item = itens[index];

                itens[index] = {
                    ...item,
                    quantidade: item.quantidade + add,
                    desatualizado: false,
                    desatualizado_motivo: undefined
                };
            } else {
                itens.push({
                    ...action.payload,
                    quantidade: add,
                    desatualizado: false,
                    desatualizado_motivo: undefined
                })
            }

            state.itens = itens
        },
        changeQuantidade(state, action) {
            const index:number = action.payload.index;
            const quantidade:number = action.payload.quantidade;

            if(!Number.isFinite(quantidade)) {
                return;
            }

            if(quantidade < 1) {
                state.itens.splice(index, 1)
                return;
            }

            // Linha detalhada por combinação: o total só muda pelas variações.
            if(state.itens[index]?.variacoes?.length) {
                return;
            }

            const itens = [...state.itens];

            itens[index] = {
                ...itens[index],
                quantidade
            };

            state.itens = itens;
        },
        /** Muda a quantidade de uma combinação; zerar a última remove o item. */
        changeVariacao(state, action) {
            const { index, variacaoIndex } = action.payload;
            const quantidade = Math.floor(Number(action.payload.quantidade));
            const item = state.itens[index];

            if(!item?.variacoes?.[variacaoIndex] || !Number.isFinite(quantidade)) {
                return;
            }

            const variacoes = item.variacoes
                .map((v, i) => i === variacaoIndex ? { ...v, quantidade } : v)
                .filter(v => v.quantidade >= 1);

            if(variacoes.length === 0) {
                state.itens.splice(index, 1)
                return;
            }

            const itens = [...state.itens];
            itens[index] = { ...item, variacoes, quantidade: totalDasVariacoes(variacoes) };
            state.itens = itens;
        },
        removeItem: (state, action) => {
            state.itens.splice(action.payload.index, 1)
        },
        setItens: (state, action) => {
            state.itens = action.payload.itens;
        },
        setBrinde: (state, action) => {
            state.brinde = action.payload.brinde ?? null;
            state.proximo_brinde = action.payload.proximo_brinde ?? null;
            state.brinde_ja_ganho_no_mes = action.payload.brinde_ja_ganho_no_mes ?? null;
        },
        limpar: (state, action) => {
            state.itens = []
            state.brinde = null
            state.proximo_brinde = null
            state.brinde_ja_ganho_no_mes = null
        }
    },
});

export default carrinhoSlice;
