# Brinde "compre e ganhe" — motor de regras gerido por admin, derivado no carrinho, item preço-zero congelado no pedido

**Status:** accepted

O carrinho mostra uma barra "compre e ganhe" (mock: subtotal ≥ R$250 → "ganhou um chaveiro"),
mas hoje é **só banner** — nenhum item grátis entra no carrinho ou no pedido, o produto-brinde é
`id 553` hardcoded e a meta é uma constante no app. Zero suporte no servidor.

É a segunda peça real de **Promoções** (depois do [Cupom](0010-cupom-preso-ao-carrinho-congelado-no-pedido.md)).
O brinde **muda a lista de itens** (adiciona item grátis), não só o total — natureza distinta do
cupom (que abate valor). O "5% 1ª compra" **já foi absorvido pelo Cupom** (`usos_por_cliente=1`) e
não é mecanismo à parte.

## Decisão

Brinde é um **motor de regras gerido pelo admin**, **derivado no carrinho** (não digitado) e
**congelado como Item de pedido preço-zero**.

1. **Modelo — tabela `brindes` (CRUD, espelha Cupom).** Campos: `nome`, `condicao_tipo`
   (backed enum `valor_total | valor_categoria | produto_gatilho`), `condicao_valor` (nullable, R$
   p/ `valor_total`/`valor_categoria`), `condicao_categoria_id` (nullable, p/ `valor_categoria`),
   `condicao_produto_id` + `condicao_quantidade` (nullable, p/ `produto_gatilho` — "leve N"),
   `brinde_produto_id` (o item grátis), `brinde_quantidade` (default 1), `publico`
   (enum `convidado | logado | ambos`), `limite_total` (nullable), `limite_por_cliente` (nullable),
   `prioridade` (int), `ativo`, `validade` (nullable), soft-delete. **Várias regras ativas coexistem.**

2. **Três gatilhos.** `valor_total`: subtotal do carrinho ≥ `condicao_valor`. `valor_categoria`:
   subtotal **dos itens da categoria** ≥ `condicao_valor`. `produto_gatilho`: presença do
   `condicao_produto_id` com quantidade ≥ `condicao_quantidade`.

3. **Base do limiar = subtotal BRUTO** (preços atuais, antes do cupom). Brinde e Cupom são
   **independentes**: o desconto do cupom **não** derruba o carrinho abaixo da meta do brinde.

4. **Conflito (2+ regras batem) = UM brinde por carrinho.** Vence a **maior `prioridade`**; empate
   de prioridade → **melhor pro cliente** (maior `brinde_produto.price × brinde_quantidade`).
   **Não empilha.**

5. **Escala = binária.** 1 brinde por regra atingida, **não multiplica** com o volume (R$500 numa
   meta de R$250 dá 1 chaveiro, não 2; 6 unidades num gatilho de 3 dá 1 brinde).

6. **Público + limite (tabela `brinde_resgates`: `brinde_id`, `usuario_id` nullable, `pedido_id`,
   `created_at`).**
   - `publico=logado` → só Cliente logado qualifica; teto **por Cliente** (`limite_por_cliente`,
     conta por `usuario_id`). Guest **não vê** o brinde (sem erro — brinde é automático, não pedido).
   - `publico=convidado` → teto **total global** (`limite_total`, conta todos os resgates, sem identidade).
   - `publico=ambos` → **cai na régua de visitante**: governa o **teto global** (`limite_total`),
     não o per-cliente (misturar guest impede rastreio individual).
   Enforcement no derive (montar o carrinho), no `carrinhos/validacoes` e no checkout (grava
   `brinde_resgates` na **mesma transação** do pedido). Teto estourado → brinde **some na
   revalidação**, igual cupom inválido.

7. **Brinde é estado DERIVADO, não linha editável.** O servidor recomputa o brinde de
   `subtotal`/itens a cada `GET /carrinhos`, `validacoes` e checkout — **não** há linha em
   `carrinho_itens` que o cliente edite/remova. Remover o item-gatilho tira o brinde sozinho. O
   payload do carrinho ganha o brinde ganho (produto+qtd) e, p/ `valor_total`, um hint de
   **próximo brinde** (`falta` R$) para a barra de progresso.

8. **Congela como Item de pedido preço-zero.** No fechamento o brinde vira uma **linha de pedido
   real** com `preco = 0`, `quantidade`, flag `brinde = true`, **fora** de subtotal/economia/desconto/
   total; grava-se também `brinde_id` (qual regra) p/ analytics. É snapshot: regra editada/expirada/
   excluída ou produto-brinde trocado **não** muda pedidos passados. **Linha sempre aditiva** — nunca
   mexe na linha paga, mesmo se o gatilho for o próprio produto-brinde (cliente fica com 1 pago + 1 grátis).

9. **Produto-brinde indisponível** (soft-deleted / fora de linha) no momento de conceder → **regra
   desliga sozinha**: sem brinde, sem erro pro cliente (server checa produto vivo no derive/checkout).

10. **Admin (CMS).** CRUD completo de brindes em `/api/brindes` (SPA `/admin`, `tipo_id=1`):
    listar, criar, editar, ativar/desativar, soft-delete.

11. **App.** Barra de progresso **real** no carrinho (progresso/`falta` vêm do servidor, não da
    constante `giftGoal`) + linha de brinde na revisão (item preço-0, servidor = verdade). Lógica no
    `modules/cart` (o brinde é atributo derivado dos totais do carrinho). Aposenta `giftProduct`/
    `giftGoal` mock.

## Superfícies afetadas

- **API**: migrations `brindes`, `brinde_resgates`, coluna/flag `brinde` (+ `brinde_id` p/ analytics)
  na linha de pedido (`PedidoProduto`); backed enums `condicao_tipo`/`publico`; CRUD `/api/brindes`;
  derive do brinde nos totais de `GET /carrinhos` + extensão de `validacoes`; enforcement (público +
  limite + estoque) + freeze + escrita de `brinde_resgates` no `POST /pedidos`;
  **re-salvar `database/seed/baseline.sql`**.
- **Admin (CMS)**: tela de CRUD de brindes.
- **App**: `modules/cart` calcula/exibe o brinde a partir dos totais do servidor; barra real no
  carrinho; linha de brinde na revisão; remove o mock `giftProduct`/`giftGoal`.

## Consequences

- O carrinho (#65) passa a devolver brinde derivado nos totais; o checkout (#67) passa a congelar a
  linha de brinde e escrever `brinde_resgates`. A fatia brinde-no-carrinho/checkout **depende** do
  carrinho e do checkout (como no Cupom).
- A linha de pedido ganha a dimensão `brinde` (preço 0, não somável): acessores de subtotal/total do
  Pedido **ignoram** linhas de brinde; a contagem de itens as inclui.
- No merge guest→login (`carrinhos/sincronizacoes`), o brinde é **recomputado** sob a nova
  identidade: um brinde `logado` que o guest não via passa a valer; um teto por-cliente já atingido
  o remove. Como é derivado, não há estado de brinde no buffer para reconciliar — só os itens.
- Barra de progresso só é bem-definida p/ `valor_total`; p/ `valor_categoria`/`produto_gatilho` o
  servidor devolve o brinde ganho (ou nada) sem hint de "faltam R$X".

## Alternativas rejeitadas

- **Brinde como linha editável em `carrinho_itens`** (com preço 0): o cliente poderia remover/duplicar
  e o estado divergiria da regra. Brinde é **derivado**, recomputado — nunca material no buffer.
- **Só `brinde_id` no pedido, resolvendo o item na leitura**: perde o snapshot — regra editada/produto
  trocado mudaria pedidos antigos. O pedido é histórico; congela a linha preço-0.
- **Escala multiplicativa** (2× meta = 2 brindes): mais generoso mas mexe em estoque e foge do mock;
  binário cobre o uso real da revenda.
- **Empilhar brindes** (todos os que batem): furo de margem; um por carrinho, resolvido por prioridade.
- **Config única** (uma linha de settings, 1 limiar + 1 produto): não suporta os 3 gatilhos nem troca
  de campanha com histórico; a tabela CRUD (espelhando Cupom) cobre sem custo extra de modelo.
- **Rastrear limite do convidado por telefone**: chave fraca (igual rejeitado no Cupom); p/ guest o
  teto é **global** (conta resgates, não identidade). *Revertida pela emenda "Limites independentes
  do público" abaixo.*
- **Bloquear checkout quando o produto-brinde some**: atrito desnecessário; a regra desliga em silêncio.

## Emenda — telemetria (funil disparo → servida → vista → conversão, #95)

O Brinde já gravava `brinde_resgates` (= conversão) mas não tinha o **topo do funil**. #95 estende o
Brinde com o **mesmo funil de 4 estágios do cross-sell** (ADR 0012 §15 já antecipou isto), **sem
reabrir o design acima**. Decisões:

1. **Tabela própria `brinde_eventos`** (espelha `recomendacao_eventos`), **não** reuso da tabela do
   cross-sell — os domínios são distintos e cada um evolui sozinho. Colunas: `tipo` (enum
   `disparo | servida | vista`), `brinde_id` (nullable FK, nullOnDelete), `produto_brinde_id`
   (nullable FK → `produtos`), `usuario_id` (nullable), `device_id` (nullable), `carrinho_id`
   (nullable), `created_at`; índices `(carrinho_id, tipo)` e `(device_id, tipo, created_at)`.

2. **Enum de 3 tipos — SEM `conversao`.** A conversão **não** é um evento próprio: é
   **reconciliada de `brinde_resgates`** na leitura de métricas (COUNT por `brinde_id`, com o eixo
   por-produto vindo do JOIN em `brindes.brinde_produto_id`). O schema guarda só o topo e **não
   duplica** a conversão — 1 resgate = 1 conversão, sempre. Preferido a "4 tipos mas nunca escreve
   `conversao`" para o schema não mentir.

3. **disparo/servida no derive; vista no endpoint.** `disparo` = 1 por **regra candidata batida**;
   `servida` = 1 para a **vencedora** (`ganho`). Gravados nas superfícies que **mostram o carrinho ao
   cliente**: `GET /carrinhos` (logado) e `POST /carrinhos/validacoes` (guest+logado, atribui por
   `device_id`). O derive (`BrindeResolver::avaliar`) passou a expor as `batidas` já computadas; um
   `BrindeEventoRecorder` fino faz a escrita. `vista` vem de `POST /api/carrinhos/brindes/impressoes`
   (público, espelha `carrinhos/recomendacoes/impressoes`).

4. **Volume por chamada, sem dedupe** (igual ao cross-sell). Como `avaliar()` roda em vários pontos,
   a gravação de disparo/servida é **opt-in por superfície**: só `GET /carrinhos` e `validacoes`
   registram; os demais chamadores de `CartReconciler::view()` (add/edição de item, cupom — que chama
   `view()` 2×, sync) **não** registram, para não inflar a telemetria com operações que não são uma
   impressão do carrinho. As taxas do funil são **relativas**. O **checkout não grava** disparo/servida
   (lá a métrica é a conversão, via `brinde_resgates`).

5. **Métricas (admin).** `GET /api/brindes/metricas` (funil global + por regra + por produto-brinde +
   série diária 30d) e `GET /api/brindes/{id}/metricas` (funil + série da regra) **reutilizam
   `MetricasRecomendacaoService`** (agnóstico de domínio): promoveu-se `agruparPor` a um método público
   `porChave(iterable, campo)` — `porRegra`/`porProduto` do cross-sell passam a delegar nele, sem
   mudança de saída.

6. **Fatia server-only.** O POST de `vista` a partir da **barra real do app** é **adiado para #90**
   (que reconstrói a barra); #95 não toca em `app/`. O merge guest→login (`carrinhos/sincronizacoes`)
   **não** registra telemetria (não é uma impressão explícita). A tela CMS que consome as métricas é
   escopo de #89/futuro.

7. **Baseline.** Migration nova (`brinde_eventos`) → `database/seed/baseline.sql` re-salvo.

## Emenda — limites independentes do público (substitui o §6 quanto aos limites)

Motivo: o admin cadastrou "1 no total" entendendo "1 por cliente"; a régua por público (logado →
por cliente, convidado/ambos → só total) não dava como limitar o convidado individualmente.

1. `limite_total` e `limite_por_cliente` valem **juntos e independentes, para qualquer público**:
   - `limite_total` preenchido → `COUNT(brinde_resgates)` global `< limite_total`;
   - `limite_por_cliente` preenchido → `COUNT` dos resgates **daquele cliente** `< limite_por_cliente`.
2. **Identidade do cliente** = `usuario_id` do logado **ou** o id do Contato (`usuarios.tipo_id=3`) do
   convidado, deduplicado por telefone. `BrindeResolver::avaliar(..., ?int $clienteId = null)`
   (default `$user?->id`); `brinde_resgates.usuario_id` passa a gravar `usuario_id ?? contato_id`.
3. **Sem identidade** (preview do convidado em `carrinhos/validacoes`, ainda sem telefone) → o limite
   por cliente **não se aplica** no preview. A checagem real é no checkout; se o brinde mostrado não for
   concedido, o front avisa (resposta de `POST /pedidos` traz `brinde`).
4. Sem migration (colunas já existiam). O público continua só decidindo **quem qualifica**.

## Emenda — pedido cancelado devolve o limite (#120)

1. As duas contagens do teto (`limite_total` e `limite_por_cliente`) **ignoram resgates de pedido
   cancelado** (scope `BrindeResgate::naoCancelado`). O valor é **derivado**: cancelar não apaga o
   resgate e não há listener; descancelar (se um dia existir) volta a ocupar a vaga sozinho.
2. Fonte única: `BrindeResolver::dentroDoTeto`. O checkout reusa o mesmo método na recontagem
   (`travar: true`): trava a linha do brinde (`FOR UPDATE`), que serializa os checkouts do mesmo
   brinde, e refaz **as duas** contagens com `FOR UPDATE`, que lê o valor atual e não o snapshot da
   transação. Assim o duplo envio do mesmo cliente também é barrado no `limite_por_cliente`, não só
   o `limite_total`.
3. A telemetria (conversão = `brinde_resgates`) continua contando o resgate do pedido cancelado; não
   muda nesta leva.

## Emenda — brinde restrito a um segmento (#122)

Mesmo recorte da recomendação (ADR 0012, emenda #121):

- **`brindes.segmento_id`** (nulo, FK sem cascade): só com `publico=logado` (fora disso, 422;
  um PUT que troca o público para não-logado limpa o segmento). O CMS mostra o select de segmento
  só para "Só logado".
- O brinde com segmento só é candidato para membro do roster de segmento **ativo**. O
  `BrindeResolver` usa o mesmo scope da recomendação (`paraUsuario`, trait
  `Models\Concerns\RestritoPorSegmento`, que também aplica `PublicoBrinde::para`).
- O segmento restringe **quem qualifica**; os limites (total e por cliente) seguem independentes.
- `SegmentosController::destroy` dá 409 enquanto houver brinde vinculado ao segmento.

## Emenda — limite por cliente por mês (#154)

Caso do dono: a "caixa de grampo" sai **1 por pedido** acima do mínimo, **no máximo 1 por cliente por
mês**, e o `limite_total` é o estoque reservado para a promoção.

- **`brindes.limite_por_cliente_periodo`** (`sempre` | `mes`, enum `PeriodoLimiteBrinde`, default
  `sempre`): a janela do `limite_por_cliente`. Com `sempre` nada muda em relação às regras existentes.
- Com `mes`, a contagem por cliente considera só os resgates **criados no mês corrente do calendário de
  Brasília** (`today('America/Sao_Paulo')->startOfMonth()` até o mês seguinte, convertido para o fuso
  do app), ainda sem os de pedido cancelado (`DePedidoNaoCancelado`) e com a mesma recontagem
  `lockForUpdate` do checkout (#120/#133). No mês seguinte, o cliente ganha de novo.
- O `limite_total` segue global e de vida toda (é o estoque da promoção).
- **Dica** (#117): sem brinde no carrinho, se uma regra mensal ficou de fora **só** pelo limite do
  cliente no mês (e valeria aqui: gatilho batido ou regra por valor total), a resposta traz
  `brinde_ja_ganho_no_mes` (`{brinde_id, nome, produto}`; em `totais` no `GET /carrinhos`, no topo em
  `carrinhos/validacoes`). App e site mostram "Você já ganhou este brinde este mês".
- CMS: seletor "no total / por mês" ao lado de "Limite por cliente"; a lista mostra "1 por cliente por mês".
