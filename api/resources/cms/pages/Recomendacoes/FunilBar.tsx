import { formatarTaxa, Funil } from "./funil";

interface FunilBarProps {
    funil: Funil;
}

type Estagio = {
    chave: keyof Pick<Funil, "disparo" | "servida" | "vista" | "conversao">;
    label: string;
    descricao: string;
    taxa: number | null;
    taxaLabel: string;
};

// O funil é sempre monotônico (disparo >= servida >= vista >= conversao),
// então a largura de cada barra é a fração sobre o disparo (topo = 100%).
const ESTAGIOS: Estagio[] = [
    {
        chave: "disparo",
        label: "Disparo",
        descricao: "Carrinho elegível",
        taxa: null,
        taxaLabel: "",
    },
    {
        chave: "servida",
        label: "Servida",
        descricao: "Regra escolhida",
        taxa: null,
        taxaLabel: "Servida / Disparo",
    },
    {
        chave: "vista",
        label: "Vista",
        descricao: "Exibida ao cliente",
        taxa: null,
        taxaLabel: "Vista / Servida",
    },
    {
        chave: "conversao",
        label: "Conversão",
        descricao: "Produto adicionado",
        taxa: null,
        taxaLabel: "Conversão / Vista",
    },
];

/**
 * Funil horizontal (disparo → conversão). Largura proporcional ao topo;
 * cada etapa mostra a taxa de passagem em relação à etapa anterior.
 */
export const FunilBar = ({ funil }: FunilBarProps) => {
    const base = funil.disparo || 1;
    const taxasPorEtapa: Record<string, number | null> = {
        servida: funil.taxas.servida_disparo,
        vista: funil.taxas.vista_servida,
        conversao: funil.taxas.conversao_vista,
    };

    return (
        <div className="funil-bar" role="list" aria-label="Funil de recomendação">
            {ESTAGIOS.map((estagio) => {
                const valor = funil[estagio.chave];
                // teto em 97% deixa um respiro à direita pra o rótulo numérico nunca clipar.
                const largura = Math.max((valor / base) * 97, valor > 0 ? 8 : 2);
                const taxa = taxasPorEtapa[estagio.chave];

                return (
                    <div
                        key={estagio.chave}
                        className={`funil-bar__linha funil-bar__linha--${estagio.chave}`}
                        role="listitem"
                    >
                        <div className="funil-bar__meta">
                            <span className="funil-bar__label">
                                {estagio.label}
                            </span>
                            <span className="funil-bar__descricao">
                                {estagio.descricao}
                            </span>
                        </div>
                        <div className="funil-bar__track">
                            <div
                                className="funil-bar__fill"
                                style={{ width: `${largura}%` }}
                            >
                                <strong>{valor.toLocaleString("pt-BR")}</strong>
                            </div>
                        </div>
                        <div className="funil-bar__taxa">
                            {estagio.taxaLabel && (
                                <>
                                    <strong>{formatarTaxa(taxa)}</strong>
                                    <span>{estagio.taxaLabel}</span>
                                </>
                            )}
                        </div>
                    </div>
                );
            })}
        </div>
    );
};
