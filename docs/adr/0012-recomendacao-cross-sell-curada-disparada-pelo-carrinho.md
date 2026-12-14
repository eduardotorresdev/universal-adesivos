# Recomendação (cross-sell) — curada pelo admin, disparada pelo carrinho, ranqueada, rotacionada e com telemetria

**Status:** accepted

O carrinho mostra "Clientes também compraram" (`carrinho.tsx`), mas hoje é **mock**: uma
lista global hardcoded (`crossSellSeed = [553, 765]` em `app/mocks/orders.ts`), nenhuma regra,
zero suporte no servidor — não há endpoint/tabela/model de recomendação.

É a última peça de **Promoções** (épico #80), mas **não é desconto**: recomendação **muda o
que o cliente vê** (sugere produto a comprar), não o total nem a lista de itens do pedido.
Natureza distinta de [Cupom](0010-cupom-preso-ao-carrinho-congelado-no-pedido.md) (abate valor)
e [Brinde](0011-brinde-compre-e-ganhe-motor-de-regras-derivado.md) (adiciona item grátis).

Apesar da copy "clientes **também compraram**", a recomendação **não** é co-compra derivada dos
Pedidos (loja pequena → dados ralos, e sugestão automática pode ser ruim). É **curada pelo
admin** e ranqueada por similaridade com o carrinho.

## Decisão

Recomendação é um **motor de regras curado pelo admin**, **disparado pelo conteúdo do carrinho**,
**ranqueado** por similaridade, **rotacionado** de forma determinística (anti-fadiga) e **medido**
por um funil de eventos.

1. **Curada, não derivada.** O admin cadastra regras de recomendação; o algoritmo opera **sobre
   esse pool curado**, nunca inventa (co-compra automática e "mais vendidos" foram rejeitados). A
   copy "também compraram" é voz de UI, não co-compra real.

2. **Modelo — tabela `recomendacoes` (CRUD, espelha Cupom/Brinde).** Uma linha = um **gatilho** →
   um **produto recomendado** + prioridade. Campos: `gatilho_tipo` (backed enum
   `produto | categoria | global`), `gatilho_produto_id` (nullable, p/ `produto`),
   `gatilho_categoria_id` (nullable, p/ `categoria`), `produto_recomendado_id` (o produto sugerido),
   `prioridade` (int), `ativo`, soft-delete. **Várias regras ativas coexistem.** Um mesmo gatilho
   com N recomendados = N linhas (cada uma com sua prioridade).

3. **Três gatilhos** (espelham os do Brinde). `produto`: o `gatilho_produto_id` está no carrinho.
   `categoria`: algum item do carrinho é da `gatilho_categoria_id`. `global`: sempre elegível
   (independe do carrinho) — é a alavanca de **baseline curado** do admin.

4. **Similaridade = Categoria + Filtro/faceta.** O sinal de **maior precedência** no rank é o quanto
   o `produto_recomendado` **partilha Categoria e/ou opções de Filtro** (taxonomia facetada,
   [ADR 0001](0001-categorizacao-facetada.md)) com os itens do carrinho. Computado no servidor.

5. **Rank = similaridade → produto → prioridade.** Ordena o pool: (1) mais similar ao carrinho;
   (2) desempate pela força do gatilho (`produto` no carrinho > `categoria` > `global`);
   (3) desempate final pela `prioridade` do admin.

6. **Anti-fadiga — rotação determinística, nunca RNG.** A saída é **função estável de
   `f(itens do carrinho, janela)`**, não aleatória por request. Mesmo carrinho na mesma janela →
   **mesma recomendação** (F5 não "pisca"). O tie-break do rank usa seed determinístico
   (`carrinho/device + janela`), não `rand()`.

7. **Cadência = janela de 1 dia; reseta no fechamento do carrinho** (checkout **ou** limpar
   carrinho). Dentro da janela + mesmo carrinho a saída é fixa. Rotaciona quando: (a) o carrinho
   muda, ou (b) vira o dia, ou (c) o carrinho fecha. **Supressão por impressão**: um
   `produto_recomendado` com **K `vista` sem `conversão`** na janela é suprimido e o próximo do pool
   entra — a troca só materializa **na virada da janela / mudança de carrinho** (percebido como
   "renovou", não "piscou").

8. **Métricas — funil de eventos server-side + telemetria do app (tabela `recomendacao_eventos`).**
   `tipo` (backed enum `disparo | servida | vista | conversao`), `recomendacao_id` (nullable FK),
   `produto_recomendado_id` (nullable), `usuario_id` (nullable, logado), `device_id` (nullable,
   convidado), `carrinho_id` (nullable), `created_at`. O funil:
   - **disparo**: servidor — a regra casou com o carrinho.
   - **servida**: servidor — a recomendação entrou no payload de `POST /recomendacoes` (proxy de
     "apareceu", sem custo de telemetria).
   - **vista**: app — o cliente **renderizou** o card de fato (POST de telemetria).
   - **conversao**: servidor — o `produto_recomendado` virou **item de carrinho** (logado, no
     add-to-cart) e/ou é reconciliado no checkout (item do pedido casa uma `servida` recente do
     mesmo device/cliente).
   A supressão anti-fadiga conta **`vista` sem `conversao`**.

9. **Endpoint = `POST /api/recomendacoes`** (recurso computado, plural, sem hífen — espelha
   `validacoes`/`sincronizacoes`). Corpo = ids do carrinho + contexto (`device_id`/sessão);
   funciona **guest e logado** (guest não tem carrinho no servidor). Devolve os produtos já
   ranqueados/rotacionados (produtos completos, reusa o mapper do catálogo). Telemetria de **vista**
   = `POST /api/recomendacoes/impressoes` (ação como recurso).

10. **Pool vazio = esconde a seção.** Nenhuma regra casa e sem regra `global` → **sem cross-sell**
    (nunca chuta). O admin usa a regra `global` como baseline curado. Sempre **exclui** itens já no
    carrinho e produto recomendado indisponível (soft-deleted/fora de catálogo); teto **N** por vez.

11. **Escopo = só carrinho** nesta leva (espelha o mock atual). Recomendação no **detalhe do
    produto** (produto visto como gatilho) = trilho futuro.

12. **Pedido — item normal + flag de origem.** Produto recomendado que o cliente adiciona é uma
    **compra comum paga** (não é brinde, entra no subtotal/total normalmente). O `PedidoProduto`
    ganha `recomendacao_id` (nullable FK) marcando **qual regra** o recomendou — atributivo, p/
    analytics, **não** altera preço/total. Não congela linha grátis (contraste com o Brinde).

13. **Admin (CMS).** CRUD completo de `/api/recomendacoes` (SPA `/admin`, `tipo_id=1`): listar,
    criar, editar, ativar/desativar, soft-delete + **painel de métricas** (disparo/servida/vista/
    conversão por regra e por produto).

14. **App.** `POST /recomendacoes` a partir dos ids do carrinho; renderiza a seção real; dispara a
    telemetria de **vista** ao mostrar; **aposenta** o mock `crossSellSeed`. Lógica pura/testável em
    `modules/` (o rank/rotação são do servidor; o app consome e reporta vista).

15. **Métricas do Brinde reusam este modelo.** O funil `disparo/servida/vista/conversao` nasce aqui;
    o Brinde (que já tem `brinde_resgates` = conversão) ganha `disparo`/`servida`/`vista` numa
    **issue própria** sob #80 + **adendo** neste padrão no ADR 0011 — sem reabrir o Brinde.

## Superfícies afetadas

- **API**: migrations `recomendacoes`, `recomendacao_eventos`, coluna `recomendacao_id` no
  `PedidoProduto`; backed enums `gatilho_tipo` e `tipo` (evento); CRUD `/api/recomendacoes`;
  `POST /api/recomendacoes` (rank + rotação + supressão + eventos `disparo`/`servida`) e
  `POST /api/recomendacoes/impressoes` (evento `vista`); conversão no add-to-cart / reconciliação +
  flag no checkout; **re-salvar `database/seed/baseline.sql`**.
- **Admin (CMS)**: CRUD de recomendações + painel de métricas.
- **App**: `POST /recomendacoes` no carrinho; seção real; telemetria de `vista`; remove
  `crossSellSeed` mock.

## Consequences

- O carrinho (#65/#66) passa a buscar recomendação num endpoint próprio (não no payload do
  carrinho), então **guest e logado** compartilham o mesmo caminho.
- O `PedidoProduto` ganha a dimensão atributiva `recomendacao_id` — **não somável**, não muda
  subtotal/total; acessores de valor a ignoram.
- A rotação determinística por `f(itens, dia)` mantém o carrinho estável a F5, mas **muda** ao
  mexer no carrinho (esperado — o contexto mudou).
- "servida" é proxy de impressão sem custo; "vista" (app) é o sinal fiel — os dois convivem no
  funil. Convidado é rastreado por `device_id` (chave fraca, aceita p/ telemetria; não é
  identidade).
- Brinde e cross-sell passam a compartilhar a tabela de eventos `recomendacao_eventos`? **Não** —
  o Brinde ganha os seus eventos no mesmo *padrão* (issue própria), decidido caso a caso se
  reusa a tabela ou cria a sua; este ADR só fixa o funil de 4 tipos.

## Alternativas rejeitadas

- **Co-compra derivada dos Pedidos** ("quem comprou X comprou Y"): fiel à copy, self-maintaining,
  mas loja pequena → dados ralos e sugestão automática pode ser ruim. Curadoria do admin dá
  controle; o gatilho `global` cobre o baseline.
- **Fallback algorítmico (categoria/mais vendidos) quando o pool é vazio**: preencheria sempre, mas
  foge da curadoria e pode sugerir lixo. Pool vazio **esconde**; o admin decide o baseline via regra
  `global`.
- **Rotação aleatória por request**: causa o "piscou no F5" (mesmo carrinho, recomendação diferente
  a cada reload). Rotação é **determinística** por janela.
- **Só métrica server-side (sem telemetria de vista)**: impossibilita a supressão anti-fadiga real
  (que conta impressão renderizada) e o CTR. O app reporta `vista`.
- **Recomendação no payload de `GET /carrinhos`**: só logado tem carrinho no servidor → convidado
  ficaria sem recomendação. Endpoint próprio recebe os ids no corpo e serve os dois.
- **Congelar o recomendado como linha especial no pedido** (à la Brinde): recomendação é sugestão,
  não item grátis — o que o cliente compra é linha paga normal; só marca-se a **origem**
  (`recomendacao_id`).

## Emenda (2026-07-03 — implementação #92)

O §9 fixava o endpoint público como `POST /api/recomendacoes`. Ao implementar #92 descobriu-se
que a fatia de domínio (#91) **já registrou** `POST /api/recomendacoes` como o **create do CRUD
admin** (dentro de `Route::middleware('admin')`). Em Laravel, duas rotas `POST` com a mesma URI
não coexistem por auth — a primeira registrada atende tudo e a outra vira rota morta. Colisão real.

**Decisão:** o motor público **aninha sob o carrinho**, espelhando de fato `carrinhos/validacoes`
e `carrinhos/sincronizacoes` (recursos computados que recebem os ids no corpo e servem guest+logado):

- **`POST /api/carrinhos/recomendacoes`** — rank + rotação + supressão; grava `disparo`/`servida`.
- **`POST /api/carrinhos/recomendacoes/impressoes`** — evento `vista`.

Ambas ficam na área **pública** (auth opcional via `sanctum`), lado a lado com `carrinhos/validacoes`
— **não** dentro do grupo `middleware('admin')` nem do grupo que exige login (`carrinhos` GET/itens/
sincronizacoes). O CRUD admin de `/api/recomendacoes` (#91) permanece intacto. O restante do §9
(corpo = ids do carrinho + `device_id`; produtos completos via mapper do catálogo) segue valendo.

## Emenda (2026-07-03 — leitura de métricas #93)

O §8 fixou a **escrita** do funil (`recomendacao_eventos`, 4 tipos) mas nenhum caminho de **leitura**:
#91/#92 gravam eventos e não expõem agregação. O §13 pede "painel de métricas por regra e por
produto", então #93 (Admin CMS) fixa o **contrato de leitura** — reusado depois por #95 (métricas do
Brinde), que espelha este padrão.

**Decisão:** dois endpoints **read-only** no grupo `admin` (`auth:sanctum` + `admin`, `tipo_id=1`),
agregando `recomendacao_eventos` por `GROUP BY`:

- **`GET /api/recomendacoes/metricas`** — visão resumida (dashboard). Funil agregado global +
  quebra **por regra** (`recomendacao_id`) e **por produto recomendado** (`produto_recomendado_id`).
- **`GET /api/recomendacoes/{id}/metricas`** — funil detalhado de **uma** regra + **série temporal
  diária** dos 4 tipos no período.

**Forma do funil (fixa):** counts dos 4 estágios (`disparo`, `servida`, `vista`, `conversao`) + taxas
entre estágios **consecutivos** (`servida/disparo`, `vista/servida`, `conversao/vista`) + headline
`conversao/vista`. Denominador 0 → taxa `null` (não 0, não divisão por zero). Janela **all-time por
padrão**, com filtro de período opcional por `created_at` (`de`/`ate`). O convidado entra pelo
`device_id` (chave fraca, aceita para telemetria — igual §Consequences).

Leitura pura sobre a tabela de eventos; **não** cria migration nem coluna nova (os índices
`(carrinho_id, tipo)` e `(device_id, tipo, created_at)` de #92 já suportam o `GROUP BY`). O §15 já
antecipava o reúso pelo Brinde: este é o contrato que #95 copia.

## Emenda (2026-12-14 — validade, público e segmento #121)

A regra ganha os mesmos recortes do brinde (ADR 0011), sem complicar o motor:

- **`publico`** (`convidado`/`logado`/`ambos`, padrão `ambos`) e **`validade`** (`date` nula; vale até
  o fim do dia em `America/Sao_Paulo`). `Recomendacao::scopeAtivas` passa a filtrar a validade como
  `Brinde::scopeDisponiveis`; o par de públicos de cada identidade sai de `PublicoBrinde::para(?Usuario)`,
  usado pelos dois motores.
- **`segmento_id`** (nulo, FK sem cascade): só com `publico=logado` (fora disso, 422). A regra com
  segmento só entra no ranking para membro do roster de segmento **ativo**
  (`Recomendacao::scopeParaUsuario`, aplicado em `RecomendacaoService` antes do ranker).
- `SegmentosController::destroy` dá 409 enquanto houver recomendação vinculada ao segmento.
