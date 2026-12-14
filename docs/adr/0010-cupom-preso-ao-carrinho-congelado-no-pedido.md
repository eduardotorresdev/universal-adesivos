# Cupom — desconto gerido por admin, preso ao carrinho, congelado no pedido

**Status:** accepted (emendado 2026-07-02 — ver "## Emenda")

O design do carrinho/checkout mostra um campo de cupom (mock `MOTO10` = 10%), empilhado
com um "5% 1ª compra" — tudo client-side, sem nada no servidor. Não existe tabela, endpoint
ou coluna de cupom/desconto hoje: o único "desconto" do backend é `prev_price`→`price` por
embalagem, que é **só economia de display** e nunca abate o total cobrado.

Esta é a primeira peça real de **Promoções**. Os outros mecanismos mockados (5% 1ª compra,
brinde "compre e ganhe", cross-sell) são itens próprios, fora deste ADR.

## Decisão

Cupom é um **desconto gerido pelo admin**, **preso ao carrinho** e **congelado no pedido**.

1. **Modelo (médio).** `cupons`: `codigo` (único, case-insensitive, guardado normalizado),
   `tipo` (backed enum `percent | fixed`), `valor`, `ativo`, `validade` (nullable),
   `valor_minimo` do pedido (nullable), `usos_por_cliente` (nullable; `null` = ilimitado).
   Sem escopo por categoria/produto. O `valor`/`valor_minimo` mexem sobre o **subtotal**
   (preços atuais); `percent` aplica %, `fixed` abate R$.

2. **Cupom mora no carrinho, não num endpoint de validação isolado.** Coluna
   `cupom_codigo` (+ `cupom_id` nullable) no `carrinhos`. Aplicar/remover:
   `POST /api/carrinhos/cupons {codigo}` (aplica **e** valida — 422 se inválido, senão
   devolve os totais com `desconto`) e `DELETE /api/carrinhos/cupons`. O
   `POST /api/carrinhos/validacoes` (pré-checkout) **revalida** o cupom junto com os preços.
   `GET /api/carrinhos` devolve `{itens, totais:{subtotal,desconto,total}, cupom}`.

3. **Um cupom por pedido — não empilha.** O carrinho carrega no máximo um cupom; aplicar
   outro substitui. (O caso "ganhei cupom de 1ª compra" é só *qual* cupom, não dois ao mesmo tempo.)

4. **Limite por Cliente via `cupom_usos`** (`cupom_id`, `usuario_id`, `pedido_id`, `created_at`),
   gravado na **mesma transação** do checkout. A contagem `(cupom, cliente) < usos_por_cliente`
   é checada no apply, no `validacoes` e no `POST /pedidos`. **Não há detecção real de
   "primeira compra"**: um cupom de 1ª compra é só `usos_por_cliente = 1` — se o Cliente já
   comprou antes e recebeu o cupom depois, vale igual.

5. **Convidado × limite.** Cupom **com** `usos_por_cliente` definido **exige login** (sem
   `usuario_id` não há como rastrear) — convidado recebe 422 "faça login". Cupom **ilimitado**
   o convidado usa normal, carregando o código no buffer local e no corpo de `validacoes` e
   `POST /pedidos`. Mantém guest+cupom para os cupons abertos; o limite vale só onde há identidade.

6. **Pedido congela o cupom.** No fechamento gravam-se `cupom_codigo` + `desconto` (R$ calculado)
   no `pedidos`, mais `cupom_id` nullable só p/ analytics. **Total cobrado = subtotal − desconto
   (mínimo 0).** A fonte da verdade é o campo congelado, **não** o cupom atual (que pode ser
   editado/expirado/excluído depois) — espelha os preços já congelados do pedido.

7. **`desconto` (cupom) ≠ `economia`.** `economia` (Σ `prev_price − price`) continua sendo
   display informativo do catálogo e **não** abate nada; `desconto` do cupom é o único que reduz
   o total. O resumo mostra os dois separados: subtotal + economia (info) + desconto + total.

8. **Admin (CMS).** CRUD completo de cupons em `/api/cupons` (SPA `/admin`, `tipo_id=1`):
   listar, criar, editar, ativar/desativar, soft-delete.

9. **App.** Campo de cupom real na revisão (aplica via `POST /carrinhos/cupons`, total vem do
   servidor). Remove o **5% 1ª compra** do cálculo **e esconde o banner** (item diferido — mostrar
   desconto que o servidor não cobra mente o total). Lógica de cupom mora no `modules/cart`
   (o cupom é atributo do carrinho e o desconto entra nos totais do carrinho).

## Superfícies afetadas

- **API**: migrations `cupons`, `cupom_usos`, coluna `cupom_codigo`/`cupom_id` em `carrinhos`,
  colunas `cupom_codigo`/`desconto`/`cupom_id` em `pedidos`; backed enum `tipo`; endpoints
  `POST`/`DELETE /carrinhos/cupons` + extensão de `validacoes` + CRUD `/api/cupons`; enforcement
  + freeze + escrita de `cupom_usos` no `POST /pedidos`; **re-salvar `database/seed/baseline.sql`**.
- **Admin (CMS)**: tela de CRUD de cupons.
- **App**: `modules/cart` ganha aplicar/remover cupom + desconto nos totais; revisão usa o desconto
  real e remove o mock do 5%.

## Consequences

- O carrinho (#65) ganha coluna nova; o checkout (#67) passa a congelar cupom/`desconto` e a
  escrever `cupom_usos`. A fatia de cupom-no-carrinho/checkout **depende** do carrinho e do checkout.
- No merge guest→login (`carrinhos/sincronizacoes`), o cupom do buffer é **revalidado**; se virar
  inválido sob a identidade (ex. limite já atingido, ou exige login e agora há login mas estourou),
  é **descartado** do carrinho do Cliente.
- O total do pedido deixa de ser só `Σ(price×qty)`: passa a `subtotal − desconto`. Acessores do
  `Pedido` expõem subtotal, desconto e total.

## Alternativas rejeitadas

- **Endpoint de validação dedicado `POST /api/cupons/validacoes`** (espelhando `carrinhos/validacoes`):
  preterido — o cupom é estado do carrinho, então mora nele e o `validacoes` do carrinho já o cobre;
  evita um segundo lugar para validar a mesma coisa.
- **Só FK `cupom_id` no pedido, recalculando o desconto na leitura**: perde o snapshot — cupom editado/
  expirado/excluído mudaria pedidos passados. O pedido é histórico; congela o `desconto`.
- **Rastrear uso do convidado pelo `telefone`**: chave fraca de identidade, fácil de burlar; melhor
  exigir login onde o limite importa.
- **Detecção real de "primeira compra"** para o 5%/1ª-compra: rígido e fora de escopo; o limite
  `usos_por_cliente` cobre o caso de forma mais simples e geral.
- **Modelo mínimo** (só código + % + ativo) ou **rico** (limite global, escopo por categoria, janela
  dupla de datas): o médio cobre o uso real (revenda de acessórios) sem join/tabela de escopo extra.
- **Empilhar cupons**: rejeitado — um por pedido; aplicar outro substitui.

## Emenda (2026-07-02) — dois limites e tracking do convidado

O board de discovery do dono revisou a política de limite. Duas decisões deste ADR
mudam; o resto (preso ao carrinho, congelado no pedido, um por pedido, `desconto` ≠
`economia`, CRUD admin) segue igual.

1. **Dois limites, não um.** O cupom passa a ter **dois tetos independentes**, cada um
   `nullable` (`null` = ilimitado):
   - **`usos_totais`** — teto **global** de resgates do cupom, independente de quem usa
     ("vale pros N primeiros"). Vale para **convidado e logado**.
   - **`usos_por_cliente`** — teto **por identidade** `(cupom, Cliente)`. Como precisa de
     `usuario_id`, **exige login**; convidado com esse limite recebe 422 "faça login".

   Um cupom pode ter os dois, um, ou nenhum. Isso **substitui** a regra antiga
   "convidado só usa cupom sem limite": o convidado agora usa cupom de **limite global**
   normalmente (o teto global não precisa de identidade). Só o limite **por-cliente**
   é que barra o convidado. Reabilita o campo "limite global" que o *modelo rico* havia
   descartado — mas só ele, sem escopo por categoria/produto.

2. **Tracking do convidado por nome+telefone (revertido).** A rejeição de "rastrear
   convidado por telefone" cai: `cupom_usos` passa a aceitar `usuario_id` **nulável** +
   `nome`/`telefone` do convidado, para atribuição/métrica de quem resgatou. **Não** é
   usado como chave de enforcement do limite por-cliente (esse continua exigindo login);
   é registro/analytics de resgate do convidado sob limite global.

**Divisão por fatia.** A tabela `cupons` (fatia **#81**, domínio + CRUD admin) declara os
dois campos (`usos_totais`, `usos_por_cliente`). Toda **contagem e enforcement** de ambos
os limites — e a escrita de `cupom_usos` (incl. nome/telefone do convidado) — é **#82**
(cupom no carrinho + checkout). #81 não conta nada.

## Adendo (2026-07-07) — o caminho do app (#84)

A fatia **#84** liga o app ao cupom real. Registra **como** o app consome o contrato,
sem reabrir nenhuma decisão acima:

- **Dois caminhos de aplicar, por identidade.** *Logado* aplica **autoritativo** via
  `POST /carrinhos/cupons` — a resposta do servidor (`CartReconciler::view`) substitui o
  cache do carrinho; 422 `CUPOM_*` vira `couponError`. *Convidado* não tem Sanctum, então
  aplicar chama `POST /carrinhos/validacoes` (preview ao vivo: traz `desconto`/`total` +
  `cupom_erro`) e guarda **só o código** num store local (`ua:guest:cupom`); o `desconto`
  é re-previsto, nunca persistido.
- **Sem otimismo.** Aplicar/remover são mutações autoritativas (botão em *loading* até a
  resposta). `fixed` é capado ao subtotal → um palpite otimista mentiria o total.
- **Totais como função pura.** `computeCartTotals(itens, { desconto })` é a fonte única de
  apresentação (carrinho, revisão, sucesso): `subtotal`/`economia` derivam dos itens,
  `desconto` é injetado pela borda (servidor logado; preview do `validacoes` no guest),
  `total = max(0, subtotal − desconto)`. Mutações de item não deixam os totais stale — só o
  `desconto` fica "colado" até re-aplicar/revalidar.
- **Campo nas duas telas.** Cupom aparece na **Revisão** e no **carrinho (tab)**; ambas
  refletem os mesmos `totais` do `useCart`. O `−R$` mostrado é o `desconto` em reais (não `%`).
- **Login migra o cupom.** `useLoginCliente` manda o código do buffer no
  `POST /carrinhos/sincronizacoes {itens, cupom_codigo}`; o servidor revalida e auto-heala
  (some silencioso se inválido para a identidade), e os stores guest (buffer + cupom) são zerados.
- **Checkout do convidado.** `POST /pedidos` inclui `cupom_codigo` do store; 422 `CUPOM_*`
  vira erro tipado (nem sucesso, nem stale), o store guest é limpo e o carrinho invalida
  (auto-heal). Uma fonte de mensagens PT-BR (`couponMessage`) serve tanto o 422 quanto o
  `cupom_erro`.
- **Mock morto removido.** O "5% 1ª compra" era o componente `FirstBuyBanner`, renderizado em
  lugar nenhum (não havia `MOTO10` nem matemática de 5%). Deletado — nada de desconto
  client-side que o servidor não cobre.

Só front: nenhuma migration nova, o `baseline.sql` não muda.

## Emenda — pedido cancelado devolve o uso do cupom (#148)

Decisão do dono em 14/12, no mesmo modelo do brinde (ADR 0011, #120):

1. Os limites `usos_totais` e `usos_por_cliente` **ignoram usos de pedido cancelado** (scope
   `CupomUso::naoCancelado`, trait `Models\Concerns\DePedidoNaoCancelado`, o mesmo do
   `BrindeResgate`). O valor é **derivado**: o `cupom_usos` não é apagado e não há listener. Se o
   pedido deixar de estar cancelado, o uso volta a contar. O que decide é o status: pedido excluído
   (soft delete) e não cancelado continua contando.
2. **Trava no checkout:** o `POST /pedidos` chama `CupomResolver::resolve(..., travar: true)`, que trava
   a linha do cupom (`FOR UPDATE`, serializa os checkouts do mesmo cupom até o commit) e conta os
   usos com `FOR UPDATE`, que lê o valor atual e não o snapshot. Antes não havia trava: dois checkouts
   simultâneos podiam passar do limite. Aplicar no carrinho, a view e `validacoes` seguem sem trava
   (só leem).
3. As métricas do cupom no CMS (`GET /api/cupons/{id}/metricas`) não mudam nesta leva.
