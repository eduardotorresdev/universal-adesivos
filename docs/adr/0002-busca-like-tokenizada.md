# Busca de produtos por LIKE tokenizado, sem full-text/Scout

**Status:** accepted

A busca de produtos (`GET /api/produtos?search=`) casa por **título e código (id)**,
quebrando a query em palavras (cada palavra casa com `LIKE %palavra%`, combinadas com
`AND`) e dependendo da collation `utf8mb4_*_ci` do MySQL para ser insensível a
caixa e acento. Código é casado extraindo os dígitos do termo (`764` e `Cód. 764`
batem no `id`).

Optamos por isso em vez de full-text (`FULLTEXT`/`MATCH`) ou Laravel Scout porque o
catálogo é pequeno o suficiente para `LIKE` ser rápido, e Scout/engine externa traria
infra nova (índice, sincronização, serviço) sem ganho proporcional. A tokenização +
busca por código entrega o "não precisa escrever certinho" sem nada disso.

## Consequences

- **Sem tolerância real a erro de digitação** ("adesivu" não acha "adesivo"). Se isso
  virar requisito, reavaliar trigram (exigiria Postgres/extensão) ou Scout.
- A insensibilidade a acento **depende da collation** das colunas — se alguma coluna
  relevante for `*_bin`/`*_cs`, a normalização precisa ser explícita.
