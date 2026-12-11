# Contato — guest vira usuário sem acesso (tipo 3) na própria tabela `usuarios`, dedup por telefone, consentimento append-only

**Status:** accepted

Campanhas de marketing precisam de uma **audiência mensageável** e de **atribuição por
pessoa** (quem clicou, quem comprou). Hoje o guest checkout não cria identidade: `nome` e
`telefone` vão direto no `pedido` (`PedidosController::create`), sem registro reaproveitável
— não há a quem enviar campanha nem como ligar dois pedidos do mesmo comprador. `usuarios` só
conhece `tipo_id=1` (admin) e `tipo_id=2` (Cliente), ambos com `email`+`senha` obrigatórios.

## Decisão

Existe uma terceira forma de identidade — o **Contato** — e ela mora na **mesma tabela
`usuarios`**, não numa tabela paralela:

1. **Contato = `tipo_id=3`** ("sem acesso"): pessoa mensageável sem login. `email` e `senha`
   passam a **nullable** (migration) — um Contato nasce só com `nome`, `telefone` e
   `telefone_normalizado`. Não loga em lugar nenhum (nem app nem painel); o gate de acesso
   continua sendo `tipo_id` + `status_id`, então um Contato nunca autentica.
2. **`telefone_normalizado` (indexado) é a chave** de dedup e de mensageria. Normalização =
   só dígitos + DDI. O guest checkout, ao fechar, **cria ou reusa** um Contato por esse
   telefone.
3. **Reuso só entre Contatos (tipo 3).** Se o telefone casar com um **Cliente (tipo 2)**, o
   pedido do guest **não** é anexado àquele Cliente — senão qualquer um se passaria por um
   Cliente digitando o número (segurança). O Cliente logado já se identifica pela sessão.
4. **Guest→Cliente é promoção do mesmo row.** Se o Contato depois vira Cliente (o admin cria
   acesso), o **mesmo `usuarios.id`** flipa para `tipo_id=2` e ganha `email`/`senha` — uma só
   identidade, histórico de pedidos preservado. Nunca se duplica a pessoa.
5. **Consentimento é uma tabela append-only `consentimentos`** (`usuario_id`, `canal` enum
   `whatsapp|notificacoes`, `acao` enum `optin|optout`, `origem` — ex. `checkout`/`onboarding`,
   `created_at`). O estado atual de um canal é a **última linha** por `(usuario_id, canal)`.
   Nada de flag booleana mutável: precisa provar **quando** consentiu e **quando** revogou
   (Meta/LGPD).

## Superfícies afetadas

- **API**: migration `email`/`senha` nullable + coluna `telefone_normalizado` (index) em
  `usuarios`; tabela `consentimentos`; guest checkout (`PedidosController::create`) passa a
  resolver/criar o Contato e gravar consentimento a partir do form; re-salvar
  `database/seed/baseline.sql`.
- **App**: form de finalização (guest) ganha o checkbox de opt-in de WhatsApp; o onboarding do
  Cliente logado grava opt-in/perfil (ver ADR 0017).
- **CMS**: listagem de Clientes passa a conviver com Contatos (tipo 3) — filtro por tipo;
  o admin pode promover um Contato a Cliente.

## Consequences

- `usuarios` deixa de ser "só quem loga": passa a conter também audiência sem acesso. Toda
  query que assume "usuário = alguém que autentica" precisa filtrar `tipo_id` (o gate de login
  já filtra, mas relatórios/joins devem estar cientes).
- Um Contato sem `email` nunca dispara os fluxos que dependem de e-mail (reset de senha, etc.)
  — correto, ele não tem acesso.
- Dois compradores que dividem o mesmo telefone (ex. marido/esposa) colidem num só Contato —
  aceito: o telefone é o identificador de mensageria, e a alternativa (nome+telefone) duplica
  Contato a cada erro de digitação de nome.

## Alternativas rejeitadas

- **Tabela `contatos` separada de `usuarios`**: mantém a auth table limpa, mas duplica a
  identidade e transforma guest→Cliente num sync entre duas tabelas (e em qual delas mora o
  pedido?). Uma identidade só é mais simples e preserva histórico no flip.
- **Não persistir Contato; derivar audiência no envio** (Clientes opt-in ∪ telefones de
  pedidos guest): zero migração, mas sem dedup real, sem perfil por pessoa e sem atribuição
  estável — não sustenta campanha nem ROI.
- **Dedup por nome+telefone**: mais estrito, mas erro de digitação no nome fura o reuso e
  reprolifera Contato.
- **Consentimento como flag booleana `recebe_promocoes`**: mais leve, mas não comprova o
  consentimento para a Meta nem guarda trilha de revogação — insuficiente para LGPD.
