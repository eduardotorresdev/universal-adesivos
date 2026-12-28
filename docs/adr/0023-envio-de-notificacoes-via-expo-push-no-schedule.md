# ADR 0023: Envio das notificações no app pela Expo Push API, num comando do schedule

## Status

**Aceita** (13/12/2026, issue #102). Substitui em parte a ADR 0017 §1: o canal "notificações no app" deixa de ser dry-run e passa a enviar de verdade. WhatsApp continua sem envio.

## Contexto

As campanhas do CMS (ADR 0017) só existiam como rascunho. O app já registra um **token Expo** por aparelho (`device_tokens`, upsert pelo token) e prod roda numa **hospedagem compartilhada** (HostGator) que só tem crontab: sem worker de fila nem processo contínuo. O crontab já chama `schedule:run` a cada minuto.

## Decisão

1. **Transporte: Expo Push API** (`POST https://exp.host/--/api/v2/push/send`, HTTP com o `Http` do Laravel, sem SDK), não FCM/APNs direto: o app já tem token Expo e a Expo cuida de FCM/APNs. Lotes de até 100 mensagens. `EXPO_ACCESS_TOKEN` é opcional (só se o projeto ligar a segurança reforçada de push). Trocar de transporte depois é trocar `App\Services\Campanha\ExpoPush`.
2. **Sem fila.** `POST /api/campanhas/{id}/envios` só **reserva** a campanha (`rascunho → enviando`, update atômico; 0 linhas afetadas = 409). O comando `campanhas:enviar` (`everyMinute()->withoutOverlapping(5)`) envia em lotes, para sozinho aos ~40 s, e a próxima execução continua de onde parou. Atraso máximo de ~1 min.
3. **No máximo uma vez por aparelho.** `campanha_envios` tem `UNIQUE(campanha_id, device_token_id)`. Cada lote grava as reservas `pendente` **antes** de chamar a Expo e depois o ticket (`ok`/`erro`). O próximo lote pega o público `WHERE NOT EXISTS` em `campanha_envios`. Se o processo morrer no meio, as `pendente` não são reenviadas e contam como erro: para marketing, perder é melhor que duplicar. Quando a Expo não devolve os tickets do lote:
   - **429, 500, 502, 503** (a Expo respondeu e recusou): nada foi aceito; as reservas do lote são apagadas e a próxima execução tenta de novo. Sem progresso por 30 min, a campanha vira `falhou`.
   - **Timeout, falha de conexão e 504**: são ambíguos, porque a Expo pode ter aceitado e a resposta se perdido. O lote conta como erro e nunca é reenviado.
   - **Demais 4xx** (payload inválido etc.): repetir não adianta; o lote conta como erro e a campanha vira `falhou` na hora.
   - Com `PUSH_TOO_MANY_EXPERIENCE_IDS` o lote é dividido por projeto; um grupo que falhar vira erro só para ele, sem desfazer os grupos já aceitos.
4. **Token `DeviceNotRegistered` é apagado** (no ticket e no recibo; `campanhas:recibos` a cada 15 min confere `/push/getReceipts`). Outros erros de recibo (ex.: `InvalidCredentials`, `MismatchSenderId`, FCM/APNs mal configurado) são gravados em `campanha_envios.erro` e logados, porque o envio aparece como aceito mas nada chega. Como o token é UNIQUE com upsert, o app re-registra se voltar a ter permissão. O histórico em `campanha_envios` fica com `device_token_id` nulo.
5. **Público** (`CampanhaPublico`): aparelho sem login entra em `global` e `fora_de_segmento` (se aceitou ofertas); em `segmento` só entram membros de segmentos **ativos** (ADR 0015), e quem só está em segmento inativo conta como "fora de segmento". Sai quem tem como último consentimento de `notificacoes` um `optout`. Em qualquer alvo (e no envio de teste) só entra aparelho com aceite gravado (`device_tokens.aceite_ofertas_em`, interruptor "Ofertas por notificação" do app, desligado por padrão): permitir notificações no sistema não basta, e versões do app sem o interruptor ficam de fora. O aceite não passa de uma conta para outra no mesmo aparelho. Avisos de conta (aprovação de cadastro) não usam esse filtro.
6. **Escopo do envio**: campanha recorrente ou com `agendado_para` no futuro dá 422 (agendar é outra issue). Campanha só de WhatsApp não tem envio. Campanha fora de `rascunho` não é editada (409) e só pode ser removida se tiver `falhou`. O envio usa a versão salva; o painel avisa quando há edição não salva. O "enviar teste" manda na hora para os aparelhos de um e-mail informado, sem reservar nem mudar o status.

## Consequências

- Nada novo no servidor além do crontab que já existe; nenhuma env obrigatória.
- Um envio interrompido perde o lote em andamento em vez de duplicar.
- Os contadores da campanha são "aceitos pelo serviço de notificações" (a Expo), não "entregues"; o recibo serve para limpar tokens e diagnosticar credenciais. Na UI o canal segue como "notificações no app" (ADR 0017), sem nome de fornecedor.
- O app publicado não trata o toque na notificação: tocar só abre o app. Deep link, imagem, telemetria de clique e teto de frequência (ADR 0017 §2, §3, §6) ficam para depois.
