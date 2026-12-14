import { Button } from "@components";

type Props = {
    selecionados: number;
    totalDoFiltro: number;
    todosDoFiltro: boolean;
    onSelecionarTodos: () => void;
    onAtivar: () => void;
    onDesativar: () => void;
    onAlterarPreco: () => void;
    onLimpar: () => void;
};

/** Barra que aparece com produtos selecionados na listagem (#97). */
export const AcoesEmMassa = ({
    selecionados,
    totalDoFiltro,
    todosDoFiltro,
    onSelecionarTodos,
    onAtivar,
    onDesativar,
    onAlterarPreco,
    onLimpar,
}: Props) => {
    if (selecionados === 0) return null;

    return (
        <div className="produtos__massa" role="region" aria-label="Ações em massa">
            <span className="produtos__massa-contagem">
                {selecionados === 1 ? "1 produto selecionado" : `${selecionados} produtos selecionados`}
            </span>
            {!todosDoFiltro && totalDoFiltro > selecionados && (
                <button type="button" className="produtos__massa-todos" onClick={onSelecionarTodos}>
                    Selecionar todos os {totalDoFiltro} do filtro
                </button>
            )}
            <Button type="button" style="primary" onClick={onAtivar}>
                Ativar
            </Button>
            <Button type="button" style="secondary" onClick={onDesativar}>
                Desativar
            </Button>
            <Button type="button" style="secondary" onClick={onAlterarPreco}>
                Alterar preço
            </Button>
            <button type="button" className="produtos__massa-limpar" onClick={onLimpar}>
                Limpar seleção
            </button>
        </div>
    );
};
