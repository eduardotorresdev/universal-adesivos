export type SegmentoRow = {
    id: number;
    nome: string;
    ativo: boolean;
    clientes_count?: number | null;
    produtos_count?: number | null;
};

// PUT reenvia o objeto completo (SegmentoRequest aceita `sometimes` em ativo,
// mas mandamos os dois campos para o toggle da listagem não depender de uma
// leitura prévia do form).
export const montarPayloadToggleAtivo = (row: SegmentoRow) => ({
    nome: row.nome,
    ativo: !row.ativo,
});

// Texto do contador de membros/produtos nas colunas da listagem — plural
// simples em pt-BR ("1 cliente" / "3 clientes"). Contagem ausente (payload
// sem o *_count) vira "—" em vez de um falso zero.
export const descreverContagem = (
    total: number | null | undefined,
    singular: string,
    plural: string
): string => {
    if (total == null) return "—";
    return `${total} ${total === 1 ? singular : plural}`;
};

export const descreverClientes = (row: SegmentoRow): string =>
    descreverContagem(row.clientes_count, "cliente", "clientes");

export const descreverProdutos = (row: SegmentoRow): string =>
    descreverContagem(row.produtos_count, "produto", "produtos");

// Reconhece o 409 de "excluir segmento com produto vinculado" (ADR 0015
// §"Refinamentos") para a listagem exibir a mensagem dedicada com o CTA de
// desvincular os produtos, em vez do erro genérico de remoção.
export const ehErroSegmentoComProdutoVinculado = (status?: number): boolean =>
    status === 409;
