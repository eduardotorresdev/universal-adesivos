# Universal Adesivos

Loja de acessórios para motos (adesivos, capas, manetes, carteiras, etc.). O app
mobile (`app/`) e o site/CMS consomem a mesma API (`api/`). Este glossário fixa a
linguagem do domínio — não é spec nem registro de decisões (essas vivem em
`docs/adr/`).

## Language

### Catálogo

**Produto**:
Item vendável do catálogo. A marca é "Adesivos", mas o catálogo tem capas de banco,
manetes, carteiras e outros — produto é o termo guarda-chuva.
_Avoid_: adesivo (é um tipo de produto, não sinônimo), item, SKU.

**Código**:
Identificador numérico do produto, exibido como "Cód. N". É o próprio `id` do
produto — não existe coluna/atributo de código separado.
_Avoid_: SKU, referência.

**Categoria**:
Agrupamento linear de produtos usado na navegação. Distinto de **Filtro** (taxonomia
facetada e compositiva — ver `docs/adr/0001-categorizacao-facetada.md`).

**Embalagem**:
Opção de compra de um **Produto** — um par rótulo + preço (ex.: "Unidade", "Cartela
c/ 10", "Embalagem c/ 10"). Um produto tem uma ou mais; cada uma pode ter um **preço
anterior** (sinaliza promoção). O cliente escolhe uma embalagem e uma quantidade dela.
_Avoid_: quantidade (é como o DB/CMS chama — `quantidades`), pkg/pacote (alias só do código).

**Relevância**:
Ordenação do catálogo por um **score composto** de vários sinais, não uma regra única. Cada
sinal (exclusivo, promoção, recência/lançamento, favoritos, mais vendidos, poucos vendidos,
**match de interesse**) é um **scorer** com peso próprio; a ordem é a soma ponderada. É
**personalizada** quando há identidade (entram os sinais do **Cliente**/**Contato** —
interesse do onboarding, favoritos, histórico); o **Visitante** recebe só os sinais globais.
Os pesos são calibráveis, não fixos no conceito. Ver
`docs/adr/0018-ordenacao-relevancia-pipeline-scorers-personalizado.md`.
_Avoid_: mais buscados (é um sinal, não o todo — ver Busca), popularidade (idem), ranking
(genérico), ordenação (é o efeito; relevância é o critério).

### Exclusividade

**Produto exclusivo**:
**Produto** cujo acesso é restrito a um ou mais **Segmentos** — visível (na lista e no
detalhe) só para o **Cliente elegível**. Ao contrário de promoção/lançamento (estados
**derivados** de preço/data, iguais para todos), exclusividade é uma **relação armazenada
e checada no servidor**: é regra de **segurança**, não de apresentação. Um produto é
exclusivo quando está atado a ≥1 Segmento; sem vínculo, é aberto a todos.
_Avoid_: privado, restrito, VIP (voz de marca, não a entidade), oculto (é o efeito p/ quem não pode ver).

**Segmento**:
Grupo nomeado de **Clientes**, usado como unidade de elegibilidade a **Produtos
exclusivos**. Relação muitos-para-muitos dos dois lados: um Cliente pertence a zero+
Segmentos; um Produto exclusivo é atado a um+ Segmentos. Criado e povoado pelo **admin**.
Tem um estado **ativo/inativo**: só o Segmento **ativo** concede elegibilidade — um
Segmento **inativo** é um interruptor que oculta seus exclusivos de **todos** (inclusive
dos próprios membros) sem apagar o vínculo. Não confundir com **excluir** o Segmento
(que removeria os vínculos e, se fosse o único, tornaria o produto **aberto** — por isso
excluir é bloqueado enquanto houver Produto vinculado).
_Avoid_: grupo (sozinho é genérico), tag/etiqueta (isso é a marca visual "Exclusivo"), turma, tier.

**Cliente elegível** (a um Produto exclusivo):
**Cliente** que compartilha ≥1 **Segmento ativo** com o produto — a **Elegibilidade** é a
interseção não-vazia entre os Segmentos do Cliente e os do Produto, contando **apenas
Segmentos ativos**. Um vínculo por Segmento **inativo** não elegibiliza (o produto some
até para o membro). Só o elegível vê e compra. Calculada no servidor a partir da
identidade do token
(`docs/adr/0008-dono-do-recurso-vem-do-token-sem-me-na-url.md`). **Visitante** (sem
identidade → sem Segmento) nunca é elegível.
_Avoid_: inscrito (sugere auto-inscrição), assinante, autorizado (mais amplo).

### Busca

**Busca**:
Localização de produtos por texto livre, casando por **título e código**, tolerante
a múltiplas palavras e a acentos (o usuário não precisa escrever exatamente). Roda
contra a API, não sobre dados locais.

**Busca recente**:
Termo que o usuário usou e que o levou a **abrir um produto** a partir dos resultados.
É memória local do dispositivo, não um dado do servidor.
_Avoid_: histórico (sugere algo do servidor/por usuário).

**Mais buscados**:
Ranking dos termos mais buscados pelo conjunto de usuários. Conceito do servidor,
ainda sem dado real (a tela não exibe a seção até existir esse dado).
_Avoid_: populares, em alta, trending.

### Autenticação

**Cliente**:
Pessoa/empresa que compra na loja (`tipo_id=2`). É quem loga no app e na Área do
Cliente do site. Não há **cadastro aberto**: quem cria Cliente é o admin (`tipo_id=1`,
que loga só no painel). A maioria é revenda, por isso a UX às vezes diz "lojista" —
isso é só voz de marca, não uma entidade à parte.
_Avoid_: lojista (é só a cópia), usuário (ambíguo com o admin), conta.

**Contato**:
Pessoa **mensageável sem acesso** (`tipo_id=3`) — nasce quando um **convidado** fecha um
**Pedido** informando `nome`+`telefone` e aceita ser contatado. Não loga em lugar nenhum;
existe para ser **audiência de Campanha** e para dar **atribuição por pessoa** (ligar cliques
e compras a um mesmo comprador). É reencontrado pelo **telefone normalizado** (só dígitos +
DDI) — a mesma pessoa no próximo checkout reusa o Contato, nunca duplica. Vive na **mesma
tabela** que o **Cliente** (`usuarios`, com `email`/`senha` nulos); se o admin lhe der acesso,
o **mesmo registro** vira Cliente (`tipo_id=2`), preservando o histórico. Casar o telefone com
um Cliente existente **não** anexa o pedido a ele (seria passar-se por outro). Ver
`docs/adr/0016-contato-identidade-unica-audiencia-guest-tipo3.md`.
_Avoid_: lead (jargão de CRM), usuário anônimo (ele tem nome/telefone), convidado (esse é quem
ainda não virou Contato), cadastro (Contato não tem acesso).

**Login social**:
Autenticar como **Cliente** via um **provedor de identidade** externo (Google/Apple),
sem senha. Como não há cadastro aberto, o login social **só casa um Cliente já
existente** — nunca cria conta (ver `docs/adr/0004-login-social-so-casa-cliente.md`).
_Avoid_: cadastro social, signup, registrar.

**Provedor de identidade**:
Serviço externo que atesta a identidade do **Cliente** (Google, Apple). Devolve um
identificador estável (`sub`) e, às vezes, o e-mail — o Apple só manda o e-mail na
primeira autorização e pode ocultá-lo atrás de um relay.
_Avoid_: provedor (sozinho é ambíguo com fornecedor), OAuth, SSO.

**Conta social**:
O vínculo entre um **Cliente** e uma identidade num **provedor** (o par
`provedor`+`sub`, mais o e-mail que veio do provedor). Um Cliente pode ter mais de
uma (Google **e** Apple), mas só uma por provedor. É criada quando o Cliente confirma,
pelo link enviado ao e-mail do cadastro, o primeiro login social, e usada nos próximos
para reencontrar o Cliente sem depender do e-mail.
_Avoid_: conta Google/Apple (isso é do lado do provedor), vínculo, integração.

### Conta do Cliente

**Perfil**:
Os dados cadastrais do próprio **Cliente** que ele vê e edita na tela "Minha conta":
identidade (pessoa física/jurídica, CPF/CNPJ, RG/IE), contato (telefone, WhatsApp),
**endereço** e acesso (e-mail e senha). É a visão editável do Cliente sobre si mesmo —
distinto de **Cliente** (a entidade/identidade que o admin cria). Como não há cadastro
aberto, editar o Perfil nunca cria um Cliente; só atualiza o existente da sessão.
_Avoid_: conta (é o rótulo da tela, não o dado), cadastro (é a ação de criar, que é do admin).

**Canal de atendimento**:
Meio pelo qual o **Cliente** fala com a loja — WhatsApp, telefone ou e-mail — exibido na
tela Atendimento e acionável por deep link (`wa.me`, `tel:`, `mailto:`). É contato da
empresa (mesmo para todos), não dado do Cliente.
_Avoid_: suporte, SAC, fale conosco.

### Favoritos

**Favorito**:
**Produto** que um **Cliente** salvou para rever depois. É a nível de **Produto**, não
de **Embalagem** — guarda só qual produto, nunca a escolha de compra. Um produto só
pode estar favoritado uma vez por Cliente (toggle). A lista é própria de cada Cliente
e vive no servidor (ver `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md`).
_Avoid_: curtida/like, wishlist, salvo (use favorito), favoritar embalagem.

**Buffer de favoritos**:
Lista de **Favoritos** de um usuário **ainda sem sessão** (convidado). É memória local
do dispositivo, não dado do servidor. Ao logar, o buffer é **mesclado** (união) na lista
do **Cliente** no servidor e então **zerado**; daí em diante o servidor é a fonte da
verdade e o buffer permanece vazio enquanto houver sessão. No logout recomeça vazio (não
recebe cópia da lista do servidor).
_Avoid_: favoritos anônimos (sugere que persistem por conta própria), cache de favoritos.

### Carrinho

**Carrinho**:
Cesta de compra de um **Cliente** — **Itens de carrinho** reunidos antes de virarem um
**Pedido**. No **app**, é uma **entidade do servidor por Cliente**, com ciclo de vida
(**aberto** → **convertido** no checkout, ou **abandonado** se largado); só há um aberto
por vez. Um **convidado** mantém um **buffer** local até logar, quando ele é mesclado no
carrinho do Cliente. No **site**, o carrinho é client-side e **não** persiste no servidor
(ver `docs/adr/0007-carrinho-entidade-server-side-app.md`).
_Avoid_: cesta, sacola (use carrinho), pedido (é o que o carrinho vira no checkout).

**Item de carrinho**:
Uma **linha** do **Carrinho**: um **Produto** numa **Embalagem** escolhida, com uma
quantidade. Um Produto aparece no **máximo uma vez** por carrinho — trocar a embalagem
**sobrescreve** a linha, não cria outra. Em Produto com **Variações**, a linha detalha
a quantidade por combinação.
_Avoid_: produto do carrinho, linha de pedido (essa pertence ao **Pedido**, já fechado).

**Variação**:
Opção que o cliente escolhe **dentro** de um **Produto** (ex.: modelo KS/ES, cor). O
Produto define **grupos de opção**; a linha de carrinho/pedido carrega o **detalhamento**
da quantidade por combinação ("2× KS / Azul, 1× ES / Preto") e sua quantidade é a soma
dele. Não tem preço nem estoque próprios e **não** cria outra linha (ver
`docs/adr/0019-variacoes-de-produto-detalhamento-na-linha.md`).
_Avoid_: SKU, variante (não há entidade), filtro (isso é compatibilidade, ADR 0001).

**Categoria exclusiva**:
**Categoria** vinculada inteira a um **Segmento** (`categoria_segmento`): todos os seus
Produtos — inclusive os cadastrados depois — pertencem ao Segmento. O gating continua
por Produto (ADR 0015); a categoria só some das listas para quem não vê nenhum produto dela.

**Carrinho abandonado**:
**Carrinho** que ficou **aberto** e sem atividade, nunca convertido em **Pedido**. É
conceito do **servidor** (status + última atividade) para recuperação/analytics futuros;
existe só para o carrinho do **app** — o do site não é rastreado. Não há expiração
automática nesta leva.
_Avoid_: carrinho perdido, expirado.

**Validação de carrinho**:
Conferência no **servidor** de que os preços e as embalagens do **Carrinho** ainda batem
com o catálogo. O servidor é a verdade de preço. Tem duas formas: a **stateless**
(`carrinhos/validacoes`), que confere uma cesta enviada pelo cliente (carrinho client-side
do site e gate de checkout) e devolve os valores atualizados; e a **reconciliação na
leitura** do carrinho server-side do app — o `GET /carrinhos` remapeia a **Embalagem** por
valor (silencioso quando o pacote sobrevive, **sinaliza** quando sumiu de fato), mostra o
preço vivo e **oculta** produto morto, sem virar histórico (isso é o **Pedido**). Ver
`docs/adr/0009-carrinho-auto-cura-reconciliacao-na-leitura.md`.
_Avoid_: checagem de estoque (é uma parte, não o todo), recálculo.

### Pedidos

**Pedido**:
Compra **fechada** por um **Cliente** (ou por um **convidado**) — o que o **Carrinho** vira
no **Checkout**. Tem um dono (vindo da **sessão**, quando logado) ou `nome`+`telefone` (quando
convidado), uma lista de **Itens de pedido** e um **status** que avança. É **histórico**: nasce
com os preços/embalagens do catálogo no instante do fechamento e **não** acompanha mudanças
posteriores do catálogo.
_Avoid_: compra (use pedido), ordem, carrinho (é o que vira pedido).

**Item de pedido**:
Uma **linha** de um **Pedido**: um Produto (título e código **copiados**), uma **Embalagem**
e um preço **congelados** no fechamento, e uma quantidade. Diferente do **Item de carrinho**,
que é editável e segue o catálogo — o item de pedido é registro, não muda se o produto mudar
depois.
_Avoid_: item de carrinho (esse é vivo), produto do pedido, linha do carrinho.

**Checkout**:
O ato de transformar o **Carrinho** num **Pedido**: revisar os itens, **revalidar o preço** no
servidor e confirmar. Para **Cliente** logado o pedido **amarra na sessão** (o dono vem do token,
nunca do corpo — ver `docs/adr/0008-dono-do-recurso-vem-do-token-sem-me-na-url.md`) e o carrinho
**aberto** vira **convertido**; para **convidado** exige `nome`+`telefone` e não há carrinho no
servidor. Não há etapa de pagamento nesta fase.
_Avoid_: finalizar (é o rótulo do botão), fechar conta, pagamento.

**Status do pedido**:
O ponto do **Pedido** num conjunto fixo de estados: `confirmado` → `em separação` → `separado`
→ `entregue`, mais `cancelado` (terminal). É vocabulário **próprio de Pedido** (não a tabela
`status` genérica de produto/banner). A transição é **livre** — o admin move para qualquer estado,
inclusive voltar ou cancelar — e o quadro de 4 passos (**Pipeline**) é só a leitura linear disso
(ver `docs/adr/0013-status-de-pedido-maquina-com-historico-e-eventos.md`).
_Avoid_: status (sozinho é ambíguo com o de produto), fase, etapa.

**Pipeline do pedido**:
A visão de progresso do **Status do pedido** como 4 passos com o momento em que cada um foi
atingido. Os momentos vêm do **Histórico de status** (não de campos no Pedido). `cancelado` não é
passo do pipeline — aparece como estado distinto. No **app** e no **admin** mostra o pipeline; no
**site do cliente** mostra só o status atual.
_Avoid_: linha do tempo, esteira, rastreio.

**Histórico de status**:
O registro **append-only** de toda mudança de **Status do pedido** (de qual estado, para qual,
quando, por quem). É a fonte dos momentos do **Pipeline** e o gancho para reações futuras
(notificação, analytics), via um **evento de domínio** disparado a cada transição.
_Avoid_: auditoria (mais amplo), timeline.

**Repetir pedido**:
Re-comprar um **Pedido** antigo aos **preços e estado atuais do catálogo** — não é clonar o
pedido **congelado**. Monta um **Carrinho** a partir das **referências atuais** dos **Itens de
pedido** (o Produto vivo, via `original_id`, mesma **Embalagem** e quantidade) e leva o **Cliente**
à conferência antes de confirmar; o preço vivo só aparece na **Validação de carrinho**. Item cujo
Produto **sumiu** (soft-deleted, sem ref atual) é **pulado** com aviso; se a Embalagem congelada não
existe mais no Produto vivo, usa-se uma Embalagem atual e sinaliza-se a troca. É ação sobre o
Carrinho, não uma cópia do Pedido.
_Avoid_: recomprar (use repetir), refazer/duplicar pedido (sugere clone congelado), reordenar.

### Promoções

**Cupom**:
Código que o **admin** cria e o cliente digita para abater o total do **Pedido**. Tem um tipo
(**percentual**, inteiro 1–100, ou **valor fixo**), pode ter validade, **valor mínimo** de pedido
e até **dois limites de uso** (ver **Limite global** e **Limite por Cliente**). Mora no **Carrinho**
(aplica-se um por vez, não empilha) e é **congelado** no Pedido no fechamento — código + **Desconto**
calculado viram registro, imunes a edição/expiração posterior do cupom. Cupom com **limite por
Cliente** exige login; cupom só com **limite global** (ou sem limite) o **convidado** também usa
(ver `docs/adr/0010-cupom-preso-ao-carrinho-congelado-no-pedido.md`).
_Avoid_: voucher, código promocional, desconto (esse é o efeito, não o cupom), promoção (guarda-chuva).

**Limite global (do cupom)**:
Teto **total** de resgates de um **Cupom**, independente de quem usa ("vale pros N primeiros
pedidos"). Vale para **convidado e Cliente** logado. Ausente = ilimitado. Distinto do **Limite
por Cliente**: este conta por identidade, aquele conta o cupom inteiro.
_Avoid_: estoque do cupom, quantidade.

**Limite por Cliente (do cupom)**:
Teto de resgates de um **Cupom** por identidade `(cupom, Cliente)`. Como precisa de identidade,
**exige login** — **convidado** não pode usar cupom que tenha esse limite. Ausente = ilimitado.
_Avoid_: limite por usuário, uso único (é o caso `= 1`, não o termo).

**Desconto**:
O abatimento em R$ que um **Cupom** aplica sobre o **subtotal** — o único valor que **reduz o total
cobrado** (total = subtotal − desconto, mínimo 0). Distinto de **Economia**: economia é o quanto o
catálogo já está mais barato (Σ `preço anterior − preço`), só informativo, **não** abate nada. O
resumo mostra os dois separados.
_Avoid_: economia (é outra coisa), abatimento, off.

**Resgate (de cupom)**:
Um uso concreto de um **Cupom** num **Pedido** — uma linha de `cupom_usos` gravada na transação do
checkout, ligando cupom + Pedido + (quando logado) **Cliente**, ou nome/telefone quando **convidado**.
É o que os dois limites contam (**Limite global** = total de resgates; **Limite por Cliente** =
resgates por identidade) e a fonte das métricas do cupom no CMS: nº de resgates, quem resgatou e o
**Desconto** total gerado (Σ `desconto` congelado dos Pedidos). Distinto de **uso** genérico.
_Avoid_: uso (ambíguo), redenção, aplicação (aplicar é pôr no Carrinho; resgatar é fechar o Pedido).

**Brinde**:
Item **grátis** que uma regra "compre e ganhe" acrescenta ao **Pedido** quando o **Carrinho** cumpre
uma condição — subtotal do carrinho, subtotal de uma **Categoria**, ou presença de um **Produto**
gatilho em certa quantidade. É **derivado** (o servidor o calcula, o cliente não digita nada) e vive
no Carrinho como estado recomputado, nunca como **Item de carrinho** editável. Cada regra mira um
**público** (convidado, logado ou ambos) e pode ter teto de uso (global ou por **Cliente**). Quando
mais de uma regra bate, o cliente ganha **um** brinde (maior prioridade; empate → o de maior valor) —
não empilha. No fechamento **congela** como uma linha de pedido de **preço zero** (marcada como
brinde), aditiva e fora de subtotal/**Desconto**/**Economia**/total. É medido por um funil de eventos
(**disparo** → **servida** → **vista** → **conversão**) — o topo vive em `brinde_eventos`
(disparo/servida no derive, vista na impressão) e a conversão é reconciliada de `brinde_resgates`, sem
evento duplicado (ver `docs/adr/0011-brinde-compre-e-ganhe-motor-de-regras-derivado.md`).
_Avoid_: cortesia, mimo, item grátis (use brinde), desconto (brinde muda a lista de itens, não o total).

**Recomendação**:
Produto que o servidor **sugere** ao **Cliente** a partir do que ele tem no **Carrinho** ("clientes
também compraram"). É **curada** — o **admin** cadastra regras (um **gatilho** por Produto, Categoria
ou global → um Produto sugerido, com prioridade) e o servidor ranqueia o pool por **similaridade**
com o carrinho (Categoria/Filtro partilhados) → gatilho → prioridade. Não é desconto nem **Brinde**:
não muda total nem adiciona item grátis — só sugere. O que o Cliente aceita vira **Item de carrinho**
comum (compra paga); no **Pedido** a linha só marca a origem (qual regra recomendou). A escolha é
**rotacionada** de forma estável (mesmo carrinho no mesmo dia = mesma sugestão) e medida por um funil
de eventos (**disparo** → **servida** → **vista** → **conversão**) — ver
`docs/adr/0012-recomendacao-cross-sell-curada-disparada-pelo-carrinho.md`.
_Avoid_: cross-sell (é o nome do mecanismo, não o termo), "também compraram"/co-compra (sugere
derivação de Pedidos — a nossa é curada), sugestão genérica, indicação.

### Marketing

**Campanha**:
Ação de divulgação que o **admin** cria e dispara por um ou mais **canais** — **WhatsApp** e
**notificações no app** — para uma **audiência**, divulgando produtos/promoções (com ou sem
imagem), podendo carregar um **Cupom**. Tem **agendamento** (envio único ou **recorrente**, com
cadência e janela de duração) e é medida por um funil server-side (**enviada** → **entregue** →
**clique** → **conversão**) que sustenta **custo** e **ROI**. Ver
`docs/adr/0017-campanha-canais-adapter-dryrun-atribuicao-telemetria-server.md`.
_Avoid_: broadcast/blast (mecanismo, não a entidade), push (é o canal, e "push" é jargão —
para o usuário é "notificação no app"), disparo (é um evento do funil), newsletter.

**Consentimento**:
O registro **append-only** de que um **Cliente**/**Contato** aceitou (**opt-in**) ou recusou
(**opt-out**) receber marketing por um **canal**, com origem (onboarding/checkout) e data. O
estado vigente de um canal é a **última** manifestação. É pré-requisito para enviar **Campanha**
e prova de conformidade (Meta/LGPD).
_Avoid_: permissão (ambíguo com permissão de SO/RBAC), inscrição, aceite genérico, flag de
promoção.

**Canal**:
O meio de entrega de uma **Campanha**: **WhatsApp** (API oficial da Meta) ou **notificação no
app** (FCM). Cada canal tem **alcance** próprio (WhatsApp exige telefone; notificação exige
device token registrado), **consentimento** próprio e **custo** próprio. O envio real fica
atrás de um adapter que começa em **dry-run** (mede sem enviar) até haver credencial.
_Avoid_: push/FCM/HSM (jargão técnico — na UI do usuário é "notificação no app"/"WhatsApp"),
mídia, plataforma.

**Audiência**:
O conjunto de destinatários de uma **Campanha**, escolhido por um de três modos — por
**Segmento**(s), **global** (todos), ou **fora de qualquer segmento** — misturando **Cliente**
e **Contato**. O **alcance** (quantos de fato recebem) é menor: filtra por **consentimento** e
por poder-entregar naquele **canal**. O **preview de entrega** mostra esse número alcançável,
não o tamanho cru do grupo.
_Avoid_: lista (sugere estática/manual), público (usado em Brinde para convidado/logado — outra
coisa), mailing, target.

**Atribuição**:
A regra que liga uma venda a uma **Campanha**: **last-touch** por **clique** (pedido do
Contato/Cliente dentro de uma **janela** após clicar no **link rastreado** → última campanha
clicada) **mais** crédito determinístico quando o **Cupom** da campanha é usado. É a base do
"quanto rendeu" e do **ROI** (receita atribuída − gasto).
_Avoid_: conversão (é o evento; atribuição é a regra que credita), tracking (genérico), origem.

**Link rastreado**:
A URL que a **Campanha** envia, portando um **token opaco por destinatário**; abri-la registra
o evento de **clique** (server-side) e faz **deep-link** para o produto/promoção. O token é
opaco de propósito — id cru de **Contato** seria incrementável e vazaria/forjaria destinatário.
_Avoid_: UTM (é a técnica de query param; aqui é token opaco), short link, rastreador.

### Onboarding

**Onboarding**:
O fluxo em etapas que recebe o **Cliente** no primeiro acesso: pergunta o **perfil de
interesse**, oferece o **Cupom** de primeira compra (só quando existe um cupom ativo de código
`PRIMEIRACOMPRA`), coleta **consentimento** de marketing e dá as boas-vindas. É pulável e roda
uma vez (marcado como concluído no Cliente).
_Avoid_: tutorial, walkthrough, cadastro (o Cliente já existe; onboarding não cria conta).

**Perfil de interesse**:
Os atributos que o **Cliente** declara no **Onboarding** — **tipo de negócio** e **categorias**
de interesse — guardados como dados do próprio Cliente/**Contato**. Alimentam a **Relevância**
personalizada; **não** o classificam automaticamente em **Segmento** (o roster de Segmento
segue manual, ADR 0015). Distinto de **Perfil** (dados cadastrais editáveis da conta).
_Avoid_: preferências (vago), segmento (não é — Segmento é montado pelo admin), tags.
