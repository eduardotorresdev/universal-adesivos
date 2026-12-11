# Detalhe de produto em módulo próprio, separado do catálogo

**Status:** accepted

A tela interna de produto (`app/produto/[id].tsx`, que consome `GET /api/produtos/{id}`)
ganha um módulo próprio `modules/product` em vez de morar dentro de `modules/catalog`,
apesar de ambos consumirem o mesmo recurso REST `/api/produtos`. A organização
module-first do app (ver `app/.claude/skills/logic-presenter`) é orientada a
tela/feature, não a recurso de API: catálogo é a listagem (home) e detalhe é uma tela
distinta, com sua própria forma-de-view (galeria + descrição, que o card de listagem
não tem).

## Consequences

- O **mapper de listagem** (`Produto → Product`, forma de card) continua em
  `lib/produtoMapper.ts` por ser compartilhado entre catálogo e busca (regra
  promote-to-lib). O **mapper de detalhe** (`Produto → ProductDetail`, com galeria e
  descrição) nasce em `modules/product`, pois só essa tela o consome.
- O `ProductDetail` reusa a forma `Embalagem`/`Pkg` e o `brl` de `@/mocks` para manter
  compatibilidade com `PkgRadioList` (também usado no carrinho).
- O seed do cache do React Query a partir das listas já carregadas (catálogo/busca) lê
  caches de outros módulos; o helper de scan correspondente vive em `lib/` (cross-módulo
  por definição). Esse é o único ponto de acoplamento entre `modules/product` e os caches
  de catálogo/busca.

## Alternativas rejeitadas

- **Estender `modules/catalog`**: agruparia listagem e detalhe sob um módulo só porque
  compartilham o endpoint, contrariando o grão tela/feature do pattern e inchando a logic
  de listagem com a regra da tela de detalhe.
