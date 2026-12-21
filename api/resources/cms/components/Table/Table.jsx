import React, { forwardRef, useImperativeHandle, useState } from "react";
import { useTable, usePagination, useSortBy } from "react-table";
import api from "@cms/api";
import { useDebouncedCallback } from "use-debounce";
import Swal from "sweetalert2";
import { Button, Select, Tag, TextInput } from "@components";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPencil, faTrash } from "@fortawesome/free-solid-svg-icons";
import "./Table.sass";
import { useFlexLayout } from "react-table";
import { Link, useLocation } from "react-router-dom";

// O useFlexLayout fixa `flex-shrink: 0`: com a soma das larguras maior que a área, a página
// ganhava rolagem horizontal (#99). Encolhendo, as colunas cabem e o texto quebra.
const PODE_ENCOLHER = { style: { flexShrink: 1 } };

function TableEngine({
    drawId,
    loading,
    url,
    columns,
    data,
    filterBy,
    initialOrderBy,
    fetchData,
    pageCount: controlledPageCount,
    totalItems,
    emptyState,
    emptySearchState,
    searchPlaceholder,
}) {
    const location = useLocation();
    const [searchValue, setSearchValue] = useState(location.state?.search || "");
    // `filterBy` aceita um filtro ou uma lista deles ({ name, options, placeholder }).
    const filters = filterBy ? [].concat(filterBy) : [];
    const [filterValues, setFilterValues] = useState(location.state?.filters || {});
    const activeFilters = filters.filter((f) => (filterValues[f.name] ?? '0') !== '0');
    const {
        getTableProps,
        getTableBodyProps,
        headerGroups,
        prepareRow,
        page,
        canPreviousPage,
        canNextPage,
        pageOptions,
        pageCount,
        gotoPage,
        nextPage,
        previousPage,
        setPageSize,
        state: { pageIndex, pageSize },
    } = useTable(
        {
            columns,
            data,
            initialState: {
                ...(location.state || {
                    pageIndex: 0,
                    pageSize: 10,
                    filterBy: null,
                })
            },
            manualPagination: true,
            manualSortBy: true,
            pageCount: controlledPageCount,
            useControlledState: state => {
                return React.useMemo(
                    () => ({
                        ...state,
                        // Vão no `state` do link de edição: voltar da edição devolve a mesma busca e filtros.
                        filters: filterValues,
                        search: searchValue,
                    }),
                    [state, filterValues, searchValue]
                )
            },
        },
        useSortBy,
        usePagination,
        useFlexLayout
    );
    const [orderBy, setOrderBy] = useState(initialOrderBy);
    const debounced = useDebouncedCallback((value) => {
        setSearchValue(value);
        gotoPage(0);
    }, 500);
    React.useEffect(() => {
        const extraParams = {};
        // Filtro com `param` vai nomeado (`?ativo=1`); sem ele, o legado `filterBy`/`filterValue`
        // (um filtro) ou `filterBy[coluna]=valor` (vários), que a API continua aceitando.
        const legados = activeFilters.filter((f) => !f.param);
        activeFilters.filter((f) => f.param).forEach((f) => {
            extraParams[f.param] = filterValues[f.name];
        });
        if (legados.length === 1) {
            extraParams.filterBy = legados[0].name;
            extraParams.filterValue = filterValues[legados[0].name];
        } else {
            legados.forEach((f) => {
                extraParams[`filterBy[${f.name}]`] = filterValues[f.name];
            });
        }

        fetchData({
            url,
            pageIndex,
            pageSize,
            orderBy,
            searchValue,
            extraParams,
        });
    }, [drawId, fetchData, pageIndex, pageSize, orderBy, searchValue, filterValues]);

    return (
        <div className="table__wrap" {...getTableProps()}>
            <div className="table__header">
                <div className="table__search">
                    <TextInput
                        name="search"
                        defaultValue={searchValue}
                        onChange={(e) => debounced(e.target.value)}
                        placeholder={searchPlaceholder ?? "Digite aqui a sua busca"}
                    />
                </div>
                {filters.length > 0 && (
                    <div className="table__filtros">
                        {filters.map((f) => (
                            <Select
                                key={f.name}
                                name={`filtro_${f.name}`}
                                ariaLabel={f.placeholder ?? "Filtrar por categoria"}
                                className={`table__filtro ${(filterValues[f.name] ?? '0') !== '0' ? 'table__filtro--ativo' : ''}`}
                                value={filterValues[f.name] ?? '0'}
                                onChange={(e) => {
                                    setFilterValues({ ...filterValues, [f.name]: e.target.value });
                                    gotoPage(0);
                                }}
                            >
                                <option value="0">{f.placeholder ?? "Filtrar por categoria"}</option>
                                {f.options.map(
                                    (option) => (
                                        <option key={option.id} value={option.id}>
                                            {option.title}
                                        </option>
                                    )
                                )}
                            </Select>
                        ))}
                        {activeFilters.length > 0 && (
                            <button
                                type="button"
                                className="table__limpar"
                                onClick={() => {
                                    setFilterValues({});
                                    gotoPage(0);
                                }}
                            >
                                Limpar filtros
                            </button>
                        )}
                    </div>
                )}
            </div>
            <div className="table__head">
                {headerGroups.map((headerGroup) => (
                    <div
                        className="table__row"
                        {...headerGroup.getHeaderGroupProps()}
                    >
                        {headerGroup.headers.map((column) => (
                            <div
                                className="table__item"
                                {...column.getHeaderProps([
                                    column.getSortByToggleProps(),
                                    PODE_ENCOLHER,
                                ])}
                                onClick={() => {
                                    if (!column.toggleSortBy || column.disableSortBy) return;
                                    column.toggleSortBy();

                                    if (
                                        column.isSortedDesc === undefined ||
                                        column.isSortedDesc === false
                                    ) {
                                        setOrderBy({
                                            column: column.id,
                                            dir:
                                                column.isSortedDesc ===
                                                    undefined
                                                    ? "asc"
                                                    : "desc",
                                        });
                                    } else {
                                        setOrderBy(initialOrderBy);
                                    }
                                }}
                            >
                                {column.render("Header")}
                                <span>
                                    {column.isSorted
                                        ? column.isSortedDesc
                                            ? " 🔽"
                                            : " 🔼"
                                        : ""}
                                </span>
                            </div>
                        ))}
                    </div>
                ))}
            </div>
            {data.length > 0 || loading ? (
                <div className="table__body" {...getTableBodyProps()}>
                    {loading
                        ? Array.from(Array(pageSize).keys()).map((i) => (
                            <div className="table__row" key={i}>
                                {Array.from(Array(columns.length).keys()).map(
                                    (j) => (
                                        <div
                                            className="table__item"
                                            key={`${i}_${j}`}
                                        >
                                            <div className="table__skeleton" />
                                        </div>
                                    )
                                )}
                            </div>
                        ))
                        : page.map((row, i) => {
                            prepareRow(row);
                            return (
                                <div
                                    className="table__row"
                                    {...row.getRowProps()}
                                >
                                    {row.cells.map((cell) => (
                                        <div
                                            className="table__item"
                                            {...cell.getCellProps(PODE_ENCOLHER)}
                                        >
                                            {cell.render("Cell")}
                                        </div>
                                    ))}
                                </div>
                            );
                        })}
                </div>
            ) : (
                // `emptyState` customiza o vazio real (sem busca nem filtro);
                // `emptySearchState(busca)` customiza o "nenhum resultado"
                // da busca ou do filtro; sem eles, cai na faixa padrão.
                (emptyState && !searchValue && activeFilters.length === 0 ? (
                    typeof emptyState === "function"
                        ? emptyState()
                        : emptyState
                ) : emptySearchState && (searchValue || activeFilters.length > 0) ? (
                    typeof emptySearchState === "function"
                        ? emptySearchState(searchValue)
                        : emptySearchState
                ) : (
                    <span className="table__alert">
                        Não há registros para serem mostrados
                    </span>
                ))
            )}
            <div className="table__footer">
                <div className="table__row">
                    <div className="table__item">
                        {loading ? (
                            <div
                                className="table__skeleton"
                                style={{ width: 250, height: 24 }}
                            />
                        ) : (
                            <span className="table__total">
                                {`Mostrando ${page.length} de ${totalItems} resultados`}
                                <Select
                                    name="table_por_pagina"
                                    ariaLabel="Resultados por página"
                                    className="table__por-pagina"
                                    value={pageSize}
                                    onChange={(e) => {
                                        setPageSize(Number(e.target.value));
                                    }}
                                >
                                    {[10, 20, 30, 40, 50].map((pageSize) => (
                                        <option key={pageSize} value={pageSize}>
                                            {pageSize} por página
                                        </option>
                                    ))}
                                </Select>
                            </span>
                        )}
                    </div>
                    {loading ? (
                        <div
                            className="table__skeleton"
                            style={{ width: 320, height: 38, marginTop: 10 }}
                        />
                    ) : (
                        <div className="table__pagination">
                            <span>
                                Página{" "}
                                <strong>
                                    {pageIndex + 1} de {pageOptions.length}
                                </strong>{" "}
                            </span>
                            <Button
                                onClick={() => gotoPage(0)}
                                disabled={!canPreviousPage}
                            >
                                {"<<"}
                            </Button>{" "}
                            <Button
                                onClick={() => previousPage()}
                                disabled={!canPreviousPage}
                            >
                                {"<"}
                            </Button>{" "}
                            <Button
                                onClick={() => nextPage()}
                                disabled={!canNextPage}
                            >
                                {">"}
                            </Button>{" "}
                            <Button
                                onClick={() => gotoPage(pageCount - 1)}
                                disabled={!canNextPage}
                            >
                                {">>"}
                            </Button>{" "}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

function TextoTruncado({ value }) {
    const texto = value == null ? "" : String(value);
    return (
        <span className="table__truncar" title={texto}>
            {texto}
        </span>
    );
}

function Table(
    {
        url,
        status = false,
        id = true,
        columns,
        filterBy = /** @type {any} */ (null),
        editUrl = (id) => "",
        deleteUrl = (id) => "",
        onRemove = (id) => { },
        // Linha a linha: esconde a lixeira de um registro que não sai por aqui (ex.: produto herdado de categoria).
        canDelete = (row) => true,
        // Textos do diálogo de remoção, para recursos em que remover não é só tirar o
        // registro da lista (ex.: Clientes, cujos dados pessoais são anonimizados).
        deleteDialog = /** @type {any} */ ({}),
        orderBy = {
            column: 'id',
            dir: 'desc'
        },
        actions = true,
        emptyState = /** @type {any} */ (null),
        emptySearchState = /** @type {any} */ (null),
        searchPlaceholder = /** @type {any} */ (null),
        // Texto ao lado dos ícones de editar/remover, para quem não conhece os ícones.
        actionLabels = false,
        // Recebe { records, totalItems, params } a cada carga (ex.: seleção em massa da página/filtro).
        onData = /** @type {any} */ (null),
    },
    ref
) {
    const columnsMemo = React.useMemo(() => {
        // `truncar: true`: texto numa linha só, com reticências e o valor inteiro no title
        // (ex.: e-mail longo invadindo Ações, sobra do #99).
        const cols = columns.map((col) =>
            col.truncar && !col.Cell ? { ...col, Cell: TextoTruncado } : col
        );

        if (actions) {
            cols.push({
                Header: "Ações",
                accessor: "id",
                width: actionLabels ? 240 : 100,
                Cell: function (cell) {
                    // `deleteDialog` pode ser função da linha (ex.: citar o nome do registro).
                    const dialog = typeof deleteDialog === "function"
                        ? deleteDialog(cell.row.original)
                        : deleteDialog;
                    return (
                        <div className="table__acoes">
                            {editUrl(0) !== "" && (
                                <Link
                                    state={cell.state}
                                    className="button button--primary"
                                    to={`/${editUrl(cell.value)}`}
                                    aria-label="Editar"
                                    title="Editar"
                                >
                                    <FontAwesomeIcon icon={faPencil} />
                                    {actionLabels && " Editar"}
                                </Link>
                            )}
                            {deleteUrl(0) !== "" && canDelete(cell.row.original) && (
                                <Button
                                    style="secondary"
                                    className="table__action"
                                    onClick={(e) => {
                                        e.preventDefault();

                                        Swal.fire({
                                            // titleText: o deleteDialog pode citar o registro (ex.: título do produto), e o title do SweetAlert é HTML.
                                            titleText: dialog.title ??
                                                "Você tem certeza que deseja remover esse registro?",
                                            text: dialog.text,
                                            icon: "warning",
                                            showCancelButton: true,
                                            confirmButtonText:
                                                dialog.confirmButtonText ??
                                                "Sim, desejo remover",
                                            confirmButtonColor: "#e55353",
                                            cancelButtonText: "Não",
                                            cancelButtonColor: "#9da5b1",
                                            showLoaderOnConfirm: true,
                                            preConfirm: async () => {
                                                try {
                                                    const response =
                                                        await api.delete(
                                                            deleteUrl(
                                                                cell.value
                                                            )
                                                        );

                                                    setDrawId(
                                                        (drawId) => drawId + 1
                                                    );
                                                    onRemove(cell.row.original);
                                                    return response.data;
                                                } catch (error) {
                                                    Swal.showValidationMessage(
                                                        `Ocorreu um erro ao remover o registro: ${error.response.data.message}`
                                                    );
                                                }
                                            },
                                            allowOutsideClick: () =>
                                                !Swal.isLoading(),
                                        }).then((result) => {
                                            if (result.isConfirmed) {
                                                Swal.fire({
                                                    titleText:
                                                        dialog.successTitle ??
                                                        "Registro removido com sucesso",
                                                    icon: "success",
                                                });
                                            }
                                        });
                                    }}
                                >
                                    <FontAwesomeIcon icon={faTrash} />
                                    {actionLabels && " Excluir"}
                                </Button>
                            )}
                        </div>
                    );
                },
            });
        }

        if (id) {
            cols.unshift({
                Header: "Código",
                accessor: "id",
                id: "cod",
                maxWidth: 60,
            });
        }

        if (status) {
            cols.splice(1, 0, {
                Header: "Status",
                accessor: "status.title",
                maxWidth: 80,
                Cell: function (cell) {
                    return (
                        <Tag style={cell.row.original.status.class}>
                            {cell.value}
                        </Tag>
                    );
                },
            });
        }

        return cols;
    }, []);

    const [drawId, setDrawId] = React.useState(0);
    const [data, setData] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
    const [pageCount, setPageCount] = React.useState(0);
    const [totalItems, setTotalItems] = React.useState(0);
    const onDataRef = React.useRef(onData);
    onDataRef.current = onData;

    useImperativeHandle(ref, () => ({
        update: () => setDrawId((draw) => draw + 1),
    }));

    const fetchData = React.useCallback(
        async ({
            url,
            pageSize,
            pageIndex,
            orderBy,
            searchValue,
            extraParams = {},
        }) => {
            try {
                setLoading(true);

                const params = {
                    offset: pageIndex * pageSize,
                    limit: pageSize,
                    search: searchValue,
                    orderColumn: orderBy?.column,
                    orderDir: orderBy?.dir,
                    ...extraParams,
                };
                const response = await api.get(url, { params });

                setData(response.data.records);
                setPageCount(response.data.page_count);
                setTotalItems(response.data.total_items);
                onDataRef.current?.({
                    records: response.data.records,
                    totalItems: response.data.total_items,
                    params,
                });
            } finally {
                setLoading(false);
            }
        },
        []
    );

    return (
        <TableEngine
            drawId={drawId}
            loading={loading}
            url={url}
            columns={columnsMemo}
            data={data}
            fetchData={fetchData}
            pageCount={pageCount}
            totalItems={totalItems}
            filterBy={filterBy}
            initialOrderBy={orderBy}
            emptyState={emptyState}
            emptySearchState={emptySearchState}
            searchPlaceholder={searchPlaceholder}
        />
    );
}

export default forwardRef(Table);
