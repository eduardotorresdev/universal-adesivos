# Status de pedido — coluna enum, transição livre, histórico append-only e evento de domínio

**Status:** accepted

O design da Área do Cliente mostra um **pipeline** de 4 passos
(`Confirmado → Em separação → Separado → Entregue`) com o momento em que cada passo
foi atingido. O backend não tinha como sustentar isso:

- O status do Pedido era `status_id` → FK na tabela **`status`** genérica, **compartilhada**
  com Produto/Categoria/Banner/Usuário (`Ativo`/`Inativo`/`Criado`/`Em preparação`/`Concluído`).
  São 3 estados de pedido, não os 4 do design, e o vocabulário se mistura com "Ativo" de produto.
- Não havia **histórico de transição**: só `status_id` + `updated_at`. O `times` por passo do
  design era mock — impossível derivar quando cada passo foi atingido.
- Ninguém **emitia** eventos de mudança de status, então nada futuro (notificação push/e-mail,
  analytics, recuperação) podia reagir a "pedido mudou de status".

## Decisão

O status de pedido é uma **máquina de estados própria do domínio de Pedido**, com três peças:

1. **Estado atual = coluna enum no Pedido.** `status_id` (FK na `status` compartilhada) sai;
   entra uma coluna `status` tipada por um **backed enum** PHP:
   `confirmado | em_separacao | separado | entregue | cancelado`. Sem tabela lookup — o
   vocabulário de pedido vive no código, isolado da `status` genérica de produto/banner.
2. **Histórico = tabela append-only `pedido_status_eventos`** (`pedido_id`, `de`, `para`,
   `autor_id`, `created_at`). Toda mudança grava uma linha. Os `times` do pipeline saem
   daqui: para cada passo, o instante em que foi atingido.
3. **Extensão = evento de domínio `PedidoStatusAlterado`** disparado a cada transição.
   Nesta leva não há listener; o evento existe para futuros consumidores (notificação,
   analytics, abandono) reagirem sem tocar no fluxo de transição.

Regras:

- **Transição é livre (any-to-any), sem guarda.** O admin move o pedido para qualquer estado,
  inclusive voltar ou cancelar. Não há validação de ordem. (O pipeline é só a leitura
  linear; o dado por baixo aceita qualquer caminho.) A transição passa por **um único ponto**
  (método no model) que grava o evento e dispara `PedidoStatusAlterado` — nunca um
  `update(['status' => ...])` cru espalhado.
- **Pedido nasce `confirmado`** com o primeiro evento. `POST /pedidos` (checkout, #67) passa a
  setar o estado inicial pelo enum, não mais `status_id = 3`.
- **`cancelado` é terminal de leitura**, não um passo do pipeline: a UI mostra estado cancelado
  distinto, fora da trilha de 4 passos.
- **Quem produz transições é o admin** (SPA `/admin`), via recurso de transição
  `POST /api/pedidos/{id}/transicoes` (ação como recurso, plural, sem hífen — alinhado às
  regras REST e ao ADR 0008: dono/papel vem do token).

## Superfícies afetadas

- **API**: migration `status_id`→`status` + backfill dos pedidos do seed + re-salvar
  `database/seed/baseline.sql`; tabela `pedido_status_eventos`; enum + método de transição +
  evento; `economia` anexada ao Pedido (centralizada no servidor); serialização do status +
  histórico para o app.
- **Admin (CMS)**: UI para mudar o status (produz os eventos).
- **App**: pipeline real a partir de `status` + log de eventos (`modules/orders/logic`).
- **Site cliente (web)**: mostra **só o status atual** as-is (sem pipeline) — fora do foco.

## Consequences

- A `status` genérica deixa de servir Pedido; Produto/Categoria/Banner/Usuário continuam nela.
- `PedidosController::update` (admin) e qualquer escrita de status passam pelo ponto único de
  transição; o histórico nasce consistente.
- O `times` do pipeline é derivado do log: para um pedido com transições livres, cada passo
  exibido usa o **primeiro** evento que atingiu aquele estado.
- Coordenação com **#67** (checkout): o estado inicial vira `confirmado` pelo enum; as duas
  mudanças tocam `POST /pedidos`, então a fatia de status (A) é **bloqueada por #67**.

## Alternativas rejeitadas

- **Mapear app-side os 3 status genéricos atuais** para o pipeline, sem schema novo: barato, mas
  sem histórico/`times` reais e sem ponto de extensão — não sustenta o design nem o futuro.
- **Tabela lookup dedicada `pedido_statuses`** (FK própria): isola o vocabulário, mas adiciona
  join e tabela de referência para um conjunto fixo e pequeno de estados — enum no código é mais
  simples e tipado.
- **Máquina guardada (transições válidas only)**: rejeitada a pedido do dono — o admin precisa
  de liberdade (corrigir engano, pular passo, cancelar de qualquer ponto). A guarda viraria
  atrito operacional; a integridade que importa (todo passo registrado) vem do log, não da guarda.
- **Só evento, sem tabela** (ou só tabela, sem evento): o primeiro perde histórico consultável; o
  segundo perde o ponto de extensão desacoplado. Precisamos dos dois.
