# Favoritos — buffer de convidado + merge no login (servidor = fonte da verdade)

**Status:** accepted

**Favorito** é um **Produto** que um **Cliente** salva para rever. Agora que existe
**sessão real** de Cliente (ver `docs/adr/0005-verificacao-id-token-sessao-polimorfica.md`),
a lista de favoritos é **por Cliente** e mora no servidor — não mais um estado anônimo
do app.

Mas o app permite navegar (e até `POST /api/pedidos` como convidado) **sem login**. Para
não perder a intenção de quem ainda não logou, um usuário **convidado** favorita num
**buffer local** do dispositivo (AsyncStorage, espelhando `lib/recentSearchesStorage`).
No login, o buffer é **mesclado** na lista do Cliente e **zerado**.

## Decisão

- **Convidado**: favoritos vivem só no **buffer local**. Toggle local, sem rede.
- **Login**: o app envia o buffer de uma vez para
  `POST /api/clientes/me/favoritos/sincronizacoes` com `{ produto_ids: [...] }`. O servidor
  faz **união idempotente** (produto já favoritado = no-op, via `unique(usuario_id,
  produto_id)`); o app então **limpa o buffer**. Buffer vazio → sync é no-op.
- **Logado**: o **servidor é a fonte da verdade**. O buffer fica vazio/ignorado; toggles
  vão direto para a API (`POST`/`DELETE`) com update otimista no cache do React Query.
- **Logout**: o buffer **recomeça vazio** — não copiamos a lista do servidor de volta para
  o local. Favoritos não sobrevivem deslogado.

## Modelagem

- Tabela `favoritos` (`id`, `usuario_id`, `produto_id`, `created_at`) com
  `unique(usuario_id, produto_id)`. `Cliente` é `Usuario tipo_id=2`, daí `usuario_id`.
- Recursos (todos sob `auth:sanctum`, no espaço `clientes/me/*` como
  `ClientePedidosController`):
  - `GET /api/clientes/me/favoritos` — Produtos completos (Fotos + Quantidades, mesma
    serialização do catálogo), ordem `created_at desc`.
  - `POST /api/clientes/me/favoritos` `{ produto_id }` — adiciona (idempotente).
  - `DELETE /api/clientes/me/favoritos/{produto_id}` — remove **por `produto_id`**
    (o cliente raciocina por produto; o toggle é por produto), idempotente.
  - `POST /api/clientes/me/favoritos/sincronizacoes` `{ produto_ids }` — o merge do login.
- A lista só traz **produtos vivos**: o join com `produtos` esconde soft-deleted
  (Eloquent), então um favorito órfão fica invisível sem erro — sem cleanup ativo.

## Consequences

- Nova migration → **re-salvar `database/seed/baseline.sql`** (regra do projeto), senão o
  setup das worktrees diverge do schema.
- O merge dispara no sucesso de **qualquer** criação de sessão (e-mail/senha **ou** social),
  reaproveitando o ponto único de login no `AuthProvider`.
- `DELETE` por `produto_id` (em vez do `id` do favorito) faz o app não precisar conhecer o
  id da linha — ele só conhece o Produto.
- App ganha `modules/favorites/{services,queries,logic}` + `lib/favoritesStorage`; o
  `PlaygroundProvider` deixa de ser dono dos favoritos (vira fonte só do carrinho até o
  fluxo Carrinho assumir).

## Alternativas rejeitadas

- **Favoritar exige sessão** (sem buffer, convidado vê prompt de login): mais simples no
  backend, mas joga fora a intenção de quem ainda não logou — pior na conversão de uma base
  que é majoritariamente revenda.
- **Loop de `POST`s individuais no merge**: N round-trips e estado parcial se cair no meio;
  o endpoint de sync em lote é atômico e idempotente.
- **Logout copiar a lista do servidor para o buffer**: confunde "favoritos do Cliente" com
  "favoritos do dispositivo" e faz dados de um Cliente vazarem para a próxima sessão guest.
- **Favoritar a nível de Embalagem**: o coração na UI é por Produto; preço/embalagem mudam,
  o vínculo afetivo é com o produto.
