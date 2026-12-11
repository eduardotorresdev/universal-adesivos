import { useEffect, useRef, useState } from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faMagnifyingGlass,
    faXmark,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import { useDebounce } from "@cms/hooks";
import { Spinner } from "@components";
import {
    ClienteOpcao,
    concatenarPaginaClientes,
    deveBuscarCliente,
} from "./clientePicker";
import "./ClienteAutocomplete.sass";

interface ClienteAutocompleteProps {
    label?: string;
    value: ClienteOpcao | null;
    onSelect: (cliente: ClienteOpcao) => void;
    onClear?: () => void;
    errorMessage?: string;
    placeholder?: string;
}

type TableResponse = {
    records: ClienteOpcao[];
    page_count: number;
    total_items: number;
};

const PAGE_SIZE = 10;

/**
 * Busca de Cliente inline (type-ahead), no mesmo espírito do
 * ProdutoAutocomplete: digita → dropdown → seleciona → chip. Reaproveita
 * `clientes/table` (já filtra tipo_id=2 e busca por nome — ver
 * ClientesController) em vez de um endpoint dedicado, já que o roster do
 * Segmento só admite Cliente.
 */
export const ClienteAutocomplete = ({
    label,
    value,
    onSelect,
    onClear,
    errorMessage,
    placeholder = "Buscar cliente por nome…",
}: ClienteAutocompleteProps) => {
    const [aberto, setAberto] = useState(false);
    const [termo, setTermo] = useState("");
    const [opcoes, setOpcoes] = useState<ClienteOpcao[]>([]);
    const [pagina, setPagina] = useState(0);
    const [ultimaPagina, setUltimaPagina] = useState(1);
    const [loading, setLoading] = useState(false);
    const debouncedTermo = useDebounce(termo, 350);
    const containerRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!deveBuscarCliente(debouncedTermo)) {
            setOpcoes([]);
            return;
        }

        let mounted = true;
        setLoading(true);

        api.get<TableResponse>("clientes/table", {
            params: {
                search: debouncedTermo,
                offset: 0,
                limit: PAGE_SIZE,
                orderColumn: "nome",
                orderDir: "asc",
            },
        })
            .then((response) => {
                if (!mounted) return;
                setOpcoes(response.data.records);
                setPagina(0);
                setUltimaPagina(response.data.page_count);
            })
            .finally(() => {
                if (mounted) setLoading(false);
            });

        return () => {
            mounted = false;
        };
    }, [debouncedTermo]);

    useEffect(() => {
        const aoClicarFora = (e: MouseEvent) => {
            if (!containerRef.current?.contains(e.target as Node)) {
                setAberto(false);
            }
        };
        document.addEventListener("mousedown", aoClicarFora);
        return () => document.removeEventListener("mousedown", aoClicarFora);
    }, []);

    const verMais = async () => {
        const proximaPagina = pagina + 1;
        setLoading(true);
        try {
            const response = await api.get<TableResponse>("clientes/table", {
                params: {
                    search: debouncedTermo,
                    offset: proximaPagina * PAGE_SIZE,
                    limit: PAGE_SIZE,
                    orderColumn: "nome",
                    orderDir: "asc",
                },
            });
            setOpcoes((atual) =>
                concatenarPaginaClientes(atual, response.data.records)
            );
            setPagina(proximaPagina);
            setUltimaPagina(response.data.page_count);
        } finally {
            setLoading(false);
        }
    };

    const selecionar = (cliente: ClienteOpcao) => {
        onSelect(cliente);
        setAberto(false);
        setTermo("");
    };

    const abrirBusca = () => {
        setAberto(true);
        setTermo("");
        setTimeout(() => inputRef.current?.focus(), 0);
    };

    return (
        <div className="cliente-autocomplete" ref={containerRef}>
            {label && (
                <label className="cliente-autocomplete__label">{label}</label>
            )}

            {value && !aberto ? (
                <div className="cliente-autocomplete__chip">
                    <span className="cliente-autocomplete__chip-nome">
                        {value.nome}
                    </span>
                    <span className="cliente-autocomplete__chip-email">
                        {value.email}
                    </span>
                    <button
                        type="button"
                        className="cliente-autocomplete__chip-trocar"
                        onClick={abrirBusca}
                    >
                        Trocar
                    </button>
                    {onClear && (
                        <button
                            type="button"
                            className="cliente-autocomplete__chip-limpar"
                            aria-label="Remover cliente"
                            onClick={() => {
                                onClear();
                                setTermo("");
                            }}
                        >
                            <FontAwesomeIcon icon={faXmark} />
                        </button>
                    )}
                </div>
            ) : (
                <div className="cliente-autocomplete__campo">
                    <FontAwesomeIcon
                        icon={faMagnifyingGlass}
                        className="cliente-autocomplete__lupa"
                    />
                    <input
                        ref={inputRef}
                        type="text"
                        className="cliente-autocomplete__input"
                        placeholder={placeholder}
                        value={termo}
                        onFocus={() => setAberto(true)}
                        onChange={(e) => {
                            setTermo(e.target.value);
                            setAberto(true);
                        }}
                    />
                    {loading && (
                        <span className="cliente-autocomplete__loader">
                            <Spinner />
                        </span>
                    )}
                </div>
            )}

            {aberto && (
                <div className="cliente-autocomplete__dropdown">
                    {!deveBuscarCliente(debouncedTermo) ? (
                        <p className="cliente-autocomplete__dica">
                            Digite ao menos 3 caracteres (nome do cliente).
                        </p>
                    ) : !loading && opcoes.length === 0 ? (
                        <p className="cliente-autocomplete__dica">
                            Nenhum cliente encontrado.
                        </p>
                    ) : (
                        <>
                            <ul className="cliente-autocomplete__lista">
                                {opcoes.map((cliente) => (
                                    <li key={cliente.id}>
                                        <button
                                            type="button"
                                            onClick={() => selecionar(cliente)}
                                        >
                                            <span className="cliente-autocomplete__opcao-nome">
                                                {cliente.nome}
                                            </span>
                                            <span className="cliente-autocomplete__opcao-email">
                                                {cliente.email}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                            {pagina + 1 < ultimaPagina && (
                                <button
                                    type="button"
                                    className="cliente-autocomplete__mais"
                                    onClick={verMais}
                                >
                                    Ver mais resultados
                                </button>
                            )}
                        </>
                    )}
                </div>
            )}

            {errorMessage && (
                <span className="input__error">{errorMessage}</span>
            )}
        </div>
    );
};
