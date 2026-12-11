export const CLIENTE_PICKER_MIN_CHARS = 3;

export type ClienteOpcao = {
    id: number;
    nome: string;
    email: string;
};

export const deveBuscarCliente = (termo: string): boolean =>
    termo.trim().length >= CLIENTE_PICKER_MIN_CHARS;

export const concatenarPaginaClientes = (
    atual: ClienteOpcao[],
    nova: ClienteOpcao[]
): ClienteOpcao[] => [...atual, ...nova];
