export const PRODUTO_PICKER_MIN_CHARS = 3;

export type ProdutoOpcao = {
    id: number;
    title: string;
};

export const deveBuscar = (termo: string): boolean =>
    termo.trim().length >= PRODUTO_PICKER_MIN_CHARS;

export const concatenarPagina = (
    atual: ProdutoOpcao[],
    nova: ProdutoOpcao[]
): ProdutoOpcao[] => [...atual, ...nova];
