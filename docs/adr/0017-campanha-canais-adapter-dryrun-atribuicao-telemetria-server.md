# Campanha de marketing — canais atrás de adapters (dry-run primeiro), atribuição last-touch + cupom, telemetria server-side

**Status:** accepted. §1 substituído em parte pela [ADR 0023](0023-envio-de-notificacoes-via-expo-push-no-schedule.md): "notificações no app" envia de verdade pela Expo Push API.

O dono quer um módulo de **Campanhas**: o admin divulga produtos/promoções (com ou sem
imagem) por **WhatsApp** (API oficial de marketing da Meta) e por **notificações no app**
(FCM), medindo cliques, compras provenientes, custo previsto, gasto real e receita gerada.
Nada disso existe — push, WhatsApp outbound e i18n são greenfield; a única telemetria hoje é
por-domínio (`brinde_eventos`, `recomendacao_eventos`). Os dois canais dependem de contas e
aprovações **externas** (WABA aprovada, templates HSM, projeto Firebase), que travariam a
entrega se fossem pré-requisito.

## Decisão

1. **Envio atrás de um adapter de canal, começando em dry-run.** `WhatsAppChannel` e
   `NotificacaoAppChannel` implementam uma interface comum de envio; o driver inicial é
   **dry-run/manual** (registra o que enviaria e o custo nocional, não chama a Meta/FCM). As
   credenciais reais entram depois, trocando o driver, **sem re-arquitetar** o domínio. Todo o
   resto (audiência, telemetria, custo, atribuição) é testável sem conta externa.
2. **Telemetria da campanha é server-side**, no padrão `*_eventos`: `campanha_eventos`
   (`tipo` enum `enviada|entregue|clique|conversao`, `campanha_id`, `usuario_id`,
   `canal`, `created_at`). O **clique** é um hit de servidor num **link rastreado** com
   **token opaco por destinatário** (não id cru — id incrementável vazaria/forjaria outro
   Contato); o link registra o evento e faz deep-link pro produto/promo. `entregue` vem de
   webhook do canal (fase com credencial real). **Não há evento de impressão client-side** —
   o clique já é o sinal, então a campanha não precisa do funil server+client que brinde/
   recomendação usam para "vista".
3. **Atribuição de venda = last-touch por clique + crédito determinístico por cupom.** Um
   pedido do Contato dentro de uma **janela configurável** (default 7 dias) após o clique é
   atribuído à **última** campanha clicada; **além** disso, se a campanha carrega um **Cupom**
   e o pedido o usa, isso é uma conversão **determinística** daquela campanha. "Quanto rendeu"
   = Σ dos pedidos atribuídos.
4. **Custo e ROI derivam de preço configurável por canal.** `canal_custos` (preço por unidade
   por canal, editável no admin — o preço de conversa da Meta varia; FCM ≈ 0). **Preview de
   custo** = destinatários alcançáveis × preço. **Gasto** = envios × preço. **ROI** = receita
   atribuída − gasto.
5. **Audiência tem 3 modos** — por **Segmento**(s) (ADR 0015), **global**, e **fora de
   qualquer segmento** — e mistura **Cliente (tipo 2)** e **Contato (tipo 3)** (ADR 0016). O
   **preview de entrega** conta **alcançáveis por canal**, não o tamanho cru: respeita o
   consentimento (última linha em `consentimentos`) e o alcance (WhatsApp exige telefone;
   notificação exige device token registrado).
6. **Agendamento: pontual + recorrente.** Uma campanha é envio único agendável **ou**
   recorrente (cadência diária/semanal/mensal dentro de uma janela início–fim; precisa
   scheduler/fila). Um **teto de frequência por Contato** (máx N mensagens/período) guarda o
   opt-in de queima.

## Superfícies afetadas

- **API**: entidade `Campanha` (conteúdo, canal(is), imagem opcional, links de produto/promo,
  cupom opcional, alvo, agendamento) + `campanha_eventos` + `canal_custos`; interface de canal
  + drivers dry-run; endpoint de link rastreado (token opaco → registra clique → deep-link);
  resolução de audiência e preview de entrega; job de atribuição (janela) + reconciliação por
  cupom; scheduler de recorrentes; teto de frequência. Registro de **device token** por
  usuário (nova tabela) para o canal de notificação. Migrations + re-salvar `baseline.sql`.
- **CMS**: página **Campanhas** (CRUD + aba de métricas, no molde de Recomendações) — compõe
  mensagem, escolhe canal/alvo/agendamento/cupom, vê preview de custo e de entrega, e o painel
  de resultado (enviados, cliques, conversões, gasto, receita, ROI). Página/edição de
  `canal_custos`.
- **App**: registra device token; renderiza a notificação; resolve o deep-link do link
  rastreado para a tela de produto/promo. A UI chama o canal de **"notificações no app"**
  (nunca "push"/"FCM") — vocabulário do usuário.

## Consequences

- Endpoints de envio nunca dependem da Meta/FCM para o time desenvolver e testar; a virada
  para produção é trocar o driver e prover credenciais + templates aprovados.
- Como o clique é server-side via token opaco, um destinatário que compartilha o link com
  outra pessoa "empresta" sua atribuição — aceito para v1 (o token é por-destinatário, não
  por-clique-único).
- A atribuição last-touch pode creditar uma campanha por um pedido que aconteceria de qualquer
  forma; o crédito por cupom mitiga superestimando menos. É a mesma imprecisão de qualquer
  atribuição de marketing — assumida.

## Alternativas rejeitadas

- **Integração real Meta WABA + FCM já nesta leva**: trava a entrega em aprovação externa
  (WABA, templates HSM) e contas Firebase — sem ganho de domínio sobre a versão dry-run.
- **Atribuição só por cupom** (determinística): subestima (ignora quem clicou e comprou sem
  cupom). **Só last-touch** perde o sinal forte do cupom. Os dois juntos cobrem mais.
- **Any-touch / multi-touch**: divide crédito entre campanhas — mais "justo", muito mais
  complexo de reportar e de explicar o ROI; não compensa em v1.
- **Link com id de Contato cru em query param**: simples, mas id incrementável vaza/forja
  destinatário — token opaco fecha isso.
- **Tabela genérica de eventos/telemetria** para reusar entre campanha/brinde/recomendação:
  rejeitada — o repo já padronizou `*_eventos` por domínio; uma tabela genérica perderia os
  FKs e índices específicos que cada funil precisa.
