import { useEffect, useRef, useState } from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faMagnifyingGlass,
    faXmark,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import { useDebounce } from "@cms/hooks";
import { Spinner } from "@components";
import { concatenarPagina, deveBuscar, ProdutoOpcao } from "./produtoPicker";
import "./ProdutoAutocomplete.sass";

interface ProdutoAutocompleteProps {
    label?: string;
    value: ProdutoOpcao | null;
    onSelect: (produto: ProdutoOpcao) => void;
    onClear?: () => void;
    errorMessage?: string;
    placeholder?: string;
    /** Produto que não pode ser escolhido (ex.: o próprio gatilho). */
    excluirId?: number | null;
}

type BuscaResponse = {
    data: ProdutoOpcao[];
    pagination: { pagina: number; ultima_pagina: number; total: number };
};

/**
 * Busca de produto inline (type-ahead), sem modal: digita → dropdown de
 * resultados → seleciona → vira um chip. Substitui o ProdutoPickerModal no
 * cadastro de recomendação para um fluxo mais fluido.
 */
export const ProdutoAutocomplete = ({
    label,
    value,
    onSelect,
    onClear,
    errorMessage,
    placeholder = "Buscar por nome ou código…",
    excluirId,
}: ProdutoAutocompleteProps) => {
    const [aberto, setAberto] = useState(false);
    const [termo, setTermo] = useState("");
    const [opcoes, setOpcoes] = useState<ProdutoOpcao[]>([]);
    const [pagina, setPagina] = useState(1);
    const [ultimaPagina, setUltimaPagina] = useState(1);
    const [loading, setLoading] = useState(false);
    const debouncedTermo = useDebounce(termo, 350);
    const containerRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (!deveBuscar(debouncedTermo)) {
            setOpcoes([]);
            return;
        }

        let mounted = true;
        setLoading(true);

        api.get<BuscaResponse>("produtos/busca", {
            params: { q: debouncedTermo, pagina: 1 },
        })
            .then((response) => {
                if (!mounted) return;
                setOpcoes(response.data.data);
                setPagina(1);
                setUltimaPagina(response.data.pagination.ultima_pagina);
            })
            .finally(() => {
                if (mounted) setLoading(false);
            });

        return () => {
            mounted = false;
        };
    }, [debouncedTermo]);

    // Fecha o dropdown ao clicar fora.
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
            const response = await api.get<BuscaResponse>("produtos/busca", {
                params: { q: debouncedTermo, pagina: proximaPagina },
            });
            setOpcoes((atual) => concatenarPagina(atual, response.data.data));
            setPagina(proximaPagina);
            setUltimaPagina(response.data.pagination.ultima_pagina);
        } finally {
            setLoading(false);
        }
    };

    const selecionar = (produto: ProdutoOpcao) => {
        onSelect(produto);
        setAberto(false);
        setTermo("");
    };

    const abrirBusca = () => {
        setAberto(true);
        setTermo("");
        setTimeout(() => inputRef.current?.focus(), 0);
    };

    const opcoesFiltradas = opcoes.filter((o) => o.id !== excluirId);

    return (
        <div className="produto-autocomplete" ref={containerRef}>
            {label && (
                <label className="produto-autocomplete__label">{label}</label>
            )}

            {value && !aberto ? (
                <div className="produto-autocomplete__chip">
                    <span className="produto-autocomplete__chip-codigo">
                        #{value.id}
                    </span>
                    <span className="produto-autocomplete__chip-nome">
                        {value.title}
                    </span>
                    <button
                        type="button"
                        className="produto-autocomplete__chip-trocar"
                        onClick={abrirBusca}
                    >
                        Trocar
                    </button>
                    {onClear && (
                        <button
                            type="button"
                            className="produto-autocomplete__chip-limpar"
                            aria-label="Remover produto"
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
                <div className="produto-autocomplete__campo">
                    <FontAwesomeIcon
                        icon={faMagnifyingGlass}
                        className="produto-autocomplete__lupa"
                    />
                    <input
                        ref={inputRef}
                        type="text"
                        className="produto-autocomplete__input"
                        placeholder={placeholder}
                        value={termo}
                        onFocus={() => setAberto(true)}
                        onChange={(e) => {
                            setTermo(e.target.value);
                            setAberto(true);
                        }}
                    />
                    {loading && (
                        <span className="produto-autocomplete__loader">
                            <Spinner />
                        </span>
                    )}
                </div>
            )}

            {aberto && (
                <div className="produto-autocomplete__dropdown">
                    {!deveBuscar(debouncedTermo) ? (
                        <p className="produto-autocomplete__dica">
                            Digite ao menos 3 caracteres (nome ou código).
                        </p>
                    ) : !loading && opcoesFiltradas.length === 0 ? (
                        <p className="produto-autocomplete__dica">
                            Nenhum produto encontrado.
                        </p>
                    ) : (
                        <>
                            <ul className="produto-autocomplete__lista">
                                {opcoesFiltradas.map((produto) => (
                                    <li key={produto.id}>
                                        <button
                                            type="button"
                                            onClick={() => selecionar(produto)}
                                        >
                                            <span className="produto-autocomplete__opcao-codigo">
                                                #{produto.id}
                                            </span>
                                            {produto.title}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                            {pagina < ultimaPagina && (
                                <button
                                    type="button"
                                    className="produto-autocomplete__mais"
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
