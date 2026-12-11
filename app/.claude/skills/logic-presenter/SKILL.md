---
name: logic-presenter
description: >
  Pattern de arquitetura de telas em camadas (presenter ← logic ← query ← service)
  e a organização de diretório module-first deste app Expo. Use ao criar uma tela
  nova, adicionar um módulo, decidir onde colocar logic/query/service, refatorar um
  presenter gordo, mapear dados da API para a view, ou perguntar "onde isso mora".
  Gatilhos: "nova tela", "criar módulo", "logic e presenter", "onde colocar essa
  regra/query", "arquitetar a tela", "desacoplar do mock", "ligar na api/".
---

# logic-presenter — arquitetura de telas

Telas deste app (Expo Router + React Query) são organizadas em **quatro camadas
horizontais**, cada uma com uma responsabilidade única:

```
presenter (rota .tsx)  ←  logic  ←  query (React Query)  ←  service (fetch)
```

- **presenter** = o próprio arquivo de rota do Expo Router (ex.: `app/(tabs)/index.tsx`).
  **Só renderiza.** Recebe dados já prontos da logic e os entrega aos componentes.
  Pode guardar **estado puro de apresentação** (qual modal está aberto, refs de
  âncora) em `useState`. **Nunca manipula dados.**
- **logic** = a regra de negócio da tela. É dona da seleção que vira parâmetro
  (categoria/ordenação/filtros), chama a query, transforma o resultado e **cospe
  `{ data, handlers, flags }` prontos** para o presenter. É **hook** (`use*`) se
  toca reatividade (query/state/context/outro hook); é **função pura** se é uma
  transformação determinística de dados já em mãos (testável sem render). Uma view
  consome **várias logic**, inclusive de módulos diferentes.
- **query** = a camada React Query: `useQuery`/`useInfiniteQuery`/`useMutation` +
  a chave. A logic embrulha mutação com a regra de negócio.
- **service** = a função de fetch (axios) + mapeamento de params. Trocar mock por
  API real é trocar **só o service** — query e logic não mudam.

> Animação e gesto (`heroTransition`, `scrollCompress`) **não são logic** — são
> mecânica de apresentação e ficam como hooks de componente.

## Organização de diretório (module-first + promote-to-lib)

Cada módulo guarda suas camadas juntas, **fora de `app/`** (todo arquivo em `app/`
é rota do Expo Router):

```
modules/<modulo>/
  index.ts            ← API pública: exporta SÓ a logic (query/service são internos)
  logic/              ← hooks/funções de regra de negócio
  queries/            ← useQuery/useInfiniteQuery/useMutation + chaves (catalogKeys)
  services/           ← fetch axios (ou mock) — a fonte de dados
  types.ts            ← tipos do módulo
  __tests__/          ← testes da logic, em isolamento

app/<rota>.tsx        ← o presenter (rota). Importa de @/modules/<modulo>.
lib/                  ← SÓ o que é cross-módulo (api client, query/chave/tipo
                        compartilhado entre módulos)
```

**Regra única de compartilhamento:** tudo nasce no módulo. Quando uma
query/service/tipo passa a ser usado por **mais de um módulo**, ele (e sua chave)
**sobem para `lib/`**. Nunca antes.

Import alias: `@/*` → raiz de `app/` (ver `tsconfig.json`). Ex.:
`import { useCatalogProducts } from '@/modules/catalog'`.

## Exemplo de referência vivo: `modules/catalog`

O catálogo (home, `app/(tabs)/index.tsx`) é a implementação canônica. Fluxo:

```
app/(tabs)/index.tsx                       presenter — só renderiza a grade
  └─ useCatalogProducts()                  modules/catalog/logic/useCatalogProducts.ts
       └─ useCatalogProdutosQuery(params)  modules/catalog/queries/produtos.ts (useInfiniteQuery)
            └─ getCatalogProdutos(params)  modules/catalog/services/produtos.ts (mock-backed)
```

O que cada camada faz aqui:

- **service** (`services/produtos.ts`): resolve dos mocks com latência simulada e
  devolve a forma paginada canônica (`ApiPaginatedResponse<Product>`). É o **seam
  para a `api/`**: a versão axios deste mesmo fetch já existe em
  `services/catalog.ts#getProdutos` — ligar é dobrar essa chamada aqui. A latência
  dispensa o `useFakeLoading` no catálogo (skeleton sai do `isLoading`; o hook
  segue vivo nas telas ainda mock-only).
- **query** (`queries/produtos.ts` + `queries/catalogKeys.ts`): `useInfiniteQuery`
  já na forma final. Mock devolve 1 página → sem próxima; trocar para API paginada
  é só o service.
- **logic** (`logic/useCatalogProducts.ts`): dona de `categoria`/`sortLabel`/
  `filterCount` (a seleção da listagem), achata as páginas em `Product[]` e devolve
  `{ products, count, isLoading, setCategoria, setSortLabel, setFilterCount,
  loadMore }`. Dois `SEAM api/` marcados: (a) montar `ProdutosParams`
  (`types/catalog.ts`) a partir da seleção e passar à query; (b) mapear `Produto`
  (forma da API) → `Product` (forma da view). Hoje a seleção é visual (o mock não
  recorta), então a query é sem-parâmetro — o pattern não finge filtrar o que não
  filtra.

> **Camada legada × module-first.** Este app já tinha uma camada plana
> `hooks/` + `services/` + `lib/queryKeys.ts` (viva: usada por orders, auth,
> customer, locations). O pattern logic-presenter é o **novo lar canônico**; o
> recurso "produtos" ganha módulo agora. Os demais recursos migram para
> `modules/` progressivamente conforme forem ligados na `api/` — não num big-bang.
- **presenter** (`app/(tabs)/index.tsx`): consome `useCatalogProducts()` e segue
  guardando o que é estado puro de UI (`sortOpen`, `filterOpen`, `lightbox`, refs).
  O carrinho ainda vem do `PlaygroundProvider` (módulo futuro), provando que **um
  presenter compõe logic de várias origens**.

## Como adicionar uma tela / módulo novo

1. `modules/<modulo>/services/<recurso>.ts` — a função de fetch (mock ou axios),
   devolvendo a forma final (`{ data, meta }` quando paginado).
2. `modules/<modulo>/queries/<recurso>.ts` + `queries/<modulo>Keys.ts` — o
   `useQuery`/`useInfiniteQuery`/`useMutation` e a chave.
3. `modules/<modulo>/logic/use<...>.ts` — a regra: monta params, chama a query,
   transforma, devolve `{ data, handlers, flags }`. Hook se toca reatividade.
4. `modules/<modulo>/index.ts` — exporta **só a logic**.
5. O presenter (arquivo de rota em `app/`) importa de `@/modules/<modulo>` e só
   wira logic → componentes.
6. Teste a logic isolada em `__tests__/` (envolva num `QueryClientProvider`).

## Guardrails

- ❌ Presenter não chama service nem query direto — sempre via logic.
- ❌ Presenter não transforma dados (sem `.map`/`.filter`/cálculo de preço no JSX).
- ❌ Estado que **afeta dados** (filtro, busca, ordenação) mora na **logic**, não
  no presenter. Estado **puro de UI** (modal aberto, ref) mora no presenter.
- ❌ Nada em `lib/` até ser usado por >1 módulo.
- ✅ Mapeamento forma-da-API → forma-da-view acontece na **logic** (o seam).
- ✅ Animação/gesto = hook de componente, não logic.

## Verificação

Comandos rodados nesta refatoração de referência (todos verdes):

```bash
# typecheck
npx tsc --noEmit

# suíte completa
npx jest

# só a logic do módulo (testada sem renderizar a tela)
npx jest modules/catalog
```

Prova visual de que a home renderiza igual após o refactor (596 produtos, grade,
carrinho via provider): `screenshots/catalog-after-refactor.png`, capturada do web
build (`./node_modules/.bin/expo start --web` → Chrome headless `--screenshot`).
