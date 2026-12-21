# Login social só casa Cliente existente (sem auto-provisão)

**Status:** accepted (revisado em 2026-12-21: cadastro com aprovação, ver abaixo)

A loja **não tem cadastro aberto**: quem cria **Cliente** (`tipo_id=2`) é o admin. O
**login social** (Google/Apple) preserva essa regra — ele **só autentica um Cliente que
já existe**; nunca cria conta.

O casamento é por **e-mail verificado** na primeira vez e, a partir daí, pela **Conta
social** (par `provedor`+`sub`): o `sub` é estável e não depende de o e-mail continuar
igual.

## Primeira vez: confirmação por e-mail (revisão 2026-10-01, #152)

A primeira versão criava a Conta social direto no primeiro login (_link-on-first-use_).
Isso confia cegamente no provedor: quem controlar uma conta Google com o mesmo e-mail
(ex.: um Workspace que recicla o endereço de um ex-funcionário) entraria na conta do
Cliente. Agora, quando o `sub` ainda não tem Conta social:

- A API manda ao **e-mail do cadastro do Cliente** um link assinado
  (`URL::temporarySignedRoute`, 60 min) com `usuario`+`provedor`+`sub`, no máximo um
  e-mail a cada 5 min por Cliente.
- O **GET** do link só pergunta "Ativar login com Google para fulano@gmail.com?"; a
  Conta social nasce no **POST** do formulário (scanners de e-mail abrem links, não
  enviam formulários). Fica no log com o IP.
- A resposta da API no primeiro uso é **sempre** `202` com "Se houver uma conta com este
  e-mail, enviamos um link…", exista ou não o Cliente (anti-enumeração, #160). Por isso
  não há mais a mensagem "Não encontramos uma conta, fale com o admin".
- Mais de um Cliente ativo com o e-mail (não deveria acontecer depois de #159) →
  nada é enviado e fica um aviso no log.

## Revisão 2026-12-21: cadastro com aprovação antes do preço

A loja passou a ter **cadastro aberto com aprovação**: o lojista se cadastra
(`POST /api/cadastros`, `/cadastro` no site), nasce `pendente` e só vê preço depois que a
equipe aprova no painel. Com isso o login social deixa de ser só "casar Cliente existente":

- **E-mail verificado sem Cliente** → `202` com `code: cadastro_necessario`, `email` e
  `nome` (Google). O app abre o cadastro da loja já preenchido e reenvia o **mesmo
  `id_token`** no `POST /api/cadastros`, no lugar da senha. O servidor verifica o token de
  novo, usa o e-mail **do token** (não o do corpo) e cria o Cliente pendente com a Conta
  social já ligada (sem senha). Identidade já ligada a um Cliente → `422`.
  A resposta leva também `confirmacao_pendente: true` e uma `message` que se basta (aponta o
  cadastro no site): o app antigo das lojas não conhece `code` e só mostra a mensagem.
- **E-mail com Cliente** → igual a antes: link de confirmação ao e-mail do cadastro.
- **Anti-enumeração (#160):** a diferença entre as duas respostas revela se o e-mail tem
  conta, mas o próprio `POST /api/cadastros` já responde "Já existe uma conta com este
  e-mail"; o social não revela nada a mais (decisão do PO). O login por e-mail/senha segue
  sem revelar.
- **Apple com e-mail oculto (relay)** segue como abaixo: não casa nem cadastra (evita um
  segundo Cliente para quem já tem conta com o e-mail real); quem quiser ocultar o e-mail
  se cadastra com e-mail e senha.

## O problema do Apple

O Google sempre devolve e-mail verificado. O **Apple** devolve o e-mail **só na
primeiríssima autorização** e deixa o usuário escolher "Ocultar meu e-mail", entregando
um relay `@privaterelay.appleid.com`. Esse relay **não casa** com o e-mail real que o
admin cadastrou — então um Cliente que oculta o e-mail no Apple **não é encontrado**.

Decisão: nesse caso o relay não casa com nenhum Cliente e a API responde 202 com a orientação
específica (dizer isso não revela conta, porque o relay nunca casa); a tela do app deve orientar a usar "Compartilhar meu e-mail"
na Apple. (O Apple ficou para a rodada da App Store — ver ADR 0005.) Aceitamos essa limitação em nome da regra
"o admin é dono de quem existe".

## Consequences

- Um Cliente criado pelo admin pode logar por Google/Apple **sem nunca ter definido
  senha** — a Conta social basta (desde que ele tenha acesso ao e-mail do cadastro para
  confirmar a primeira vez). E-mail/senha e login social coexistem no mesmo Cliente.
- O e-mail é normalizado (lowercase/trim) no casamento para evitar falso-negativo.
- Login social emite os mesmos tokens Sanctum do login e-mail/senha e **só** resolve
  `tipo_id=2` — nunca concede acesso de admin.
- Cliente que oculta o e-mail no Apple e não tem Conta social ainda vinculada fica de
  fora; o caminho de contorno (vincular Apple de dentro de uma sessão já logada) fica
  como evolução futura, não nesta leva.

## Alternativas rejeitadas

- **Auto-provisionar** o Cliente no primeiro login social, sem os dados da loja: viola
  "sem cadastro aberto" (até 2026-12) e, depois, deixaria na fila do painel um cadastro sem
  loja, documento e cidade para decidir.
- **Allowlist por domínio** para criar contas: ainda é cadastro aberto, só que velado.
- **Criar a Conta social direto no primeiro login** (versão original deste ADR): ver
  "Primeira vez" acima.
- **Pedir o e-mail do cadastro na tela** para casar o Apple-relay: abre vetor de
  account-takeover (reivindicar conta digitando um e-mail, sem provar posse).
