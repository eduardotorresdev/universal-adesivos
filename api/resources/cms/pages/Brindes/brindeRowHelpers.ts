import { CondicaoTipo, PublicoTipo } from "./brindeForm";

export type Produto = { id: number; title: string };
export type Categoria = { id: number; title: string };

// Linha crua do endpoint `brindes/table`: colunas do modelo + as relações
// resolvidas (categoria_gatilho / produto_gatilho / produto_brinde).
export type BrindeRow = {
    id: number;
    nome: string;
    condicao_tipo: CondicaoTipo;
    condicao_valor: number | string | null;
    condicao_categoria_id: number | null;
    condicao_produto_id: number | null;
    condicao_quantidade: number | null;
    categoria_gatilho: Categoria | null;
    produto_gatilho: Produto | null;
    produto_brinde: Produto | null;
    brinde_produto_id: number | null;
    brinde_quantidade: number;
    publico: PublicoTipo;
    limite_total: number | null;
    limite_por_cliente: number | null;
    limite_por_cliente_periodo?: "sempre" | "mes";
    prioridade: number;
    ativo: boolean;
    validade: string | null;
};

// Formata em reais sem depender de Intl (que insere espaço não-quebrável e
// varia por ICU): "R$ 1.250,00". Aceita a string decimal que o Eloquent devolve.
export const formatarBRL = (valor: number | string | null): string => {
    const numero = Number(valor ?? 0);
    const [inteiro, decimal] = numero.toFixed(2).split(".");
    const comMilhar = inteiro.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    return `R$ ${comMilhar},${decimal}`;
};

// Resumo textual da condição para a coluna "Condição" da listagem. Quando a
// relação necessária não veio carregada, cai para "—".
export const descreverCondicao = (row: BrindeRow): string => {
    if (row.condicao_tipo === "valor_total")
        return `Carrinho ≥ ${formatarBRL(row.condicao_valor)}`;

    if (row.condicao_tipo === "valor_categoria") {
        if (!row.categoria_gatilho) return "—";
        return `${row.categoria_gatilho.title} ≥ ${formatarBRL(
            row.condicao_valor
        )}`;
    }

    // produto_gatilho
    if (!row.produto_gatilho) return "—";
    return `Leve ${row.condicao_quantidade ?? 0}× ${row.produto_gatilho.title}`;
};

export const descreverBrinde = (row: BrindeRow): string => {
    const titulo = row.produto_brinde?.title ?? "—";
    return `${row.brinde_quantidade}× ${titulo}`;
};

const PUBLICO_ROTULOS: Record<PublicoTipo, string> = {
    convidado: "Convidado",
    logado: "Logado",
    ambos: "Convidado e logado",
};

export const descreverPublico = (row: BrindeRow): string =>
    PUBLICO_ROTULOS[row.publico];

// Limites independentes do público (ADR 0011 §6): por cliente e/ou geral.
export const descreverLimite = (row: BrindeRow): string => {
    const porMes = row.limite_por_cliente_periodo === "mes" ? " por mês" : "";
    const porCliente = row.limite_por_cliente ? `${row.limite_por_cliente} por cliente${porMes}` : null;
    const total = row.limite_total ? `${row.limite_total} no total` : null;

    if (porCliente && total) return `${porCliente} · ${total}`;
    if (total) return `${total} (todos os clientes)`;
    return porCliente ?? "Sem limite";
};

// PUT reenvia o objeto completo: BrindeRequest exige os campos de condição e
// público a cada update, então toggles/stepper da listagem remontam tudo.
const montarPayloadBase = (row: BrindeRow) => ({
    nome: row.nome,
    condicao_tipo: row.condicao_tipo,
    condicao_valor: row.condicao_valor != null ? Number(row.condicao_valor) : null,
    condicao_categoria_id: row.condicao_categoria_id ?? null,
    condicao_produto_id: row.condicao_produto_id ?? null,
    condicao_quantidade: row.condicao_quantidade ?? null,
    brinde_produto_id: row.brinde_produto_id ?? row.produto_brinde?.id ?? null,
    brinde_quantidade: row.brinde_quantidade,
    publico: row.publico,
    limite_total: row.limite_total ?? null,
    limite_por_cliente: row.limite_por_cliente ?? null,
    limite_por_cliente_periodo: row.limite_por_cliente_periodo ?? "sempre",
    prioridade: row.prioridade,
    ativo: row.ativo,
    validade: row.validade ?? null,
});

export const montarPayloadToggleAtivo = (row: BrindeRow) => ({
    ...montarPayloadBase(row),
    ativo: !row.ativo,
});

export const montarPayloadPrioridade = (row: BrindeRow, prioridade: number) => ({
    ...montarPayloadBase(row),
    prioridade,
});
