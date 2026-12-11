import { Funil } from "./funil";

/**
 * Ordena linhas do dashboard por conversão (desc) e devolve as `limite`
 * primeiras. Empate em conversão desempata pela taxa headline (conversão/vista).
 * Puro: não muta o array recebido.
 */
export const topPorConversao = <T extends Funil>(
    linhas: T[],
    limite = 5
): T[] =>
    [...linhas]
        .sort((a, b) => {
            if (b.conversao !== a.conversao) return b.conversao - a.conversao;
            return (b.headline ?? 0) - (a.headline ?? 0);
        })
        .slice(0, limite);
