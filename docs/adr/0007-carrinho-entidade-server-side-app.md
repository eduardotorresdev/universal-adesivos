# Carrinho como entidade server-side do app (ciclo de vida), buffer de convidado + merge no login — site segue client-side

**Status:** accepted

O **Carrinho** é a cesta de compra de um **Cliente** antes de virar **Pedido**. Hoje ele
é puramente client-side (no app, estado em memória do `PlaygroundProvider`; no site,
estado do navegador) e o servidor só o conhece no checkout — `POST /api/carrinhos/validacoes`
confere preços/quantidades e `POST /api/pedidos` o converte num Pedido. Não existe tabela
de carrinho.

Agora que existe **sessão real** de Cliente (ver
`docs/adr/0005-verificacao-id-token-sessao-polimorfica.md`), o **app** passa a ter um
carrinho **por Cliente no servidor**, para (a) seguir o Cliente entre aparelhos e (b)
abrir caminho para rastrear **carrinho abandonado**. Isso espelha o modelo de Favoritos
(ver `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md`), com duas diferenças
deliberadas: o carrinho é uma **entidade com ciclo de vida** (não uma lista de ids), e
seus endpoints **não** moram sob `clientes/me/*`.

## Decisão

- **Convidado** (sem sessão): o carrinho vive num **buffer local** do dispositivo
  (AsyncStorage, espelhando `lib/recentSearchesStorage`). Toggle local, sem rede.
- **Login**: o app envia o buffer de uma vez para
  `POST /api/carrinhos/sincronizacoes` com `{ itens: [...] }`. O merge é por **Produto**
  (a linha é única por produto); numa colisão, a **quantidade do buffer sobrescreve** a do
  servidor (última intenção do dispositivo vence). O app então **limpa o buffer**.
- **Logado**: o **servidor é a fonte da verdade**. O buffer fica vazio/ignorado; as
  mutações vão direto para a API com update otimista e **revalidação SWR** em todo lugar
  que renderiza o carrinho.
- **Logout**: o buffer **recomeça vazio** — não copiamos o carrinho do servidor de volta
  para o local. O carrinho do Cliente **fica preservado** no servidor para o próximo login.
- **Site**: **sem regressão** — o carrinho do site continua **client-side** e intocado.
  Os endpoints novos abaixo são **app-only**. Os compartilhados (`carrinhos/validacoes`,
  `POST /api/pedidos`) não mudam de contrato.

## Ciclo de vida

Um carrinho é uma **entidade** com status: **aberto** → **convertido** (no checkout, ligado
ao Pedido criado) ou **abandonado** (largado, marcado depois). Há **um carrinho aberto por
Cliente** por vez; ao mexer, reusa o aberto ou cria um. No checkout bem-sucedido o aberto
vira **convertido** e o próximo nasce vazio. **Carrinhos não são apagados** — convertidos e
abandonados ficam como histórico (base para recuperação/analytics).

## Modelagem

- Tabela `carrinhos` (`id`, `usuario_id`, `status` [aberto|convertido|abandonado],
  `convertido_pedido_id` nullable, `created_at`, `updated_at`). Um aberto por Cliente:
  `unique(usuario_id)` **onde** `status = aberto`. `Cliente` é `Usuario tipo_id=2`.
- Tabela `carrinho_itens` (`id`, `carrinho_id`, `produto_id`, `quantidade_produto_id`
  [a **Embalagem** escolhida], `quantidade`, timestamps) com
  `unique(carrinho_id, produto_id)` — um Produto no máximo uma vez; trocar a embalagem
  **sobrescreve** a linha.
- Recursos **app-only** (sob `auth:sanctum`, top-level `carrinhos` — carrinho **implícito
  pelo token**, sem `clientes/me/*`):
  - `GET /api/carrinhos` — o carrinho **aberto** do Cliente como objeto
    `{ id, status, itens (Produtos completos + Embalagem + quantidade), totais, updated_at }`.
  - `POST /api/carrinhos/itens` `{ produto_id, quantidade_produto_id, quantidade }` —
    **upsert** da linha (idempotente por produto).
  - `PATCH /api/carrinhos/itens/{produto_id}` `{ quantidade, quantidade_produto_id }` —
    muda quantidade e/ou troca a embalagem.
  - `DELETE /api/carrinhos/itens/{produto_id}` — remove a linha.
  - `DELETE /api/carrinhos/itens` — **limpa** o carrinho (o "Limpar" da tela).
  - `POST /api/carrinhos/sincronizacoes` `{ itens }` — o merge do login.
  - `POST /api/carrinhos/validacoes` — **já existe**, reaproveitado (preço/estoque).
- Itens endereçados por **`produto_id`**, não pelo id da linha — o app raciocina por
  Produto e não precisa conhecer o id da linha (igual ao `DELETE` de Favoritos).

## Consequences

- Novas migrations → **re-salvar `database/seed/baseline.sql`** (regra do projeto), senão o
  setup das worktrees diverge do schema.
- O merge dispara no sucesso de **qualquer** criação de sessão (e-mail/senha **ou** social),
  reaproveitando o ponto único de login no `AuthProvider`.
- A transição **aberto → convertido** acontece no `POST /api/pedidos` para Cliente logado —
  isso é trabalho do **fluxo Pedidos** (o checkout), mas referencia a tabela `carrinhos`
  criada aqui.
- O app ganha `modules/cart/{logic,queries,services}` + `lib/cartStorage`; o
  `PlaygroundProvider` **deixa de ser dono do carrinho** — e, como os favoritos já saíram
  dele (ADR 0006), o provider **some de vez**.
- O buffer guarda um **snapshot leve** por linha (refs + título/imagem/label/preço) para
  render offline imediato, mas **revalida via SWR** sempre que o carrinho é exibido; o
  servidor é a verdade de preço no validate/checkout.
- Assimetria com Favoritos (que mora em `clientes/me/favoritos`): aceita de propósito — o
  carrinho herda o namespace top-level `carrinhos` que **já existia** (`carrinhos/validacoes`),
  e o time prefere evitar `/me/` nos recursos novos.

## Fora desta leva (trilhos futuros — ver `planning.md`)

- **Detecção e recuperação de abandono**: job que marca `aberto` → `abandonado` por
  inatividade e notifica (e-mail/push). Aqui entram só os **campos** que sustentam isso.
- **Promoções do carrinho**: brinde "compre e ganhe" (meta R$ 250), cross-sell ("clientes
  também compraram"), cupom, desconto de 1ª compra. São mock no design, sem motor de regras
  no servidor — ficam num épico próprio. A UI fica stub/escondida até existir o dado.

## Alternativas rejeitadas

- **Carrinho 100% client-side para todos** (server só valida + converte em Pedido, como
  hoje): mais simples, mas joga fora sync entre aparelhos e qualquer rastreio de carrinho
  abandonado — que é justamente o que se quer habilitar.
- **Saco implícito sem entidade** (só `carrinho_itens` por Cliente, sem linha de carrinho
  com status/timestamps): não suporta histórico nem o estado `abandonado` sem migration
  depois; os campos entram agora para evitar re-tocar o baseline.
- **Endpoints sob `clientes/me/carrinho`**: consistente com Favoritos, mas reintroduz o
  `/me/` que o time decidiu evitar; o namespace top-level `carrinhos` já existia.
- **Linha única por (produto + embalagem)**: trataria a mesma peça em embalagens diferentes
  como itens separados — mais "correto" em tese, mas o coração da UI (e o stepper da tela)
  é por Produto, com a embalagem como atributo trocável da linha.
- **Persistir o carrinho do site no servidor também**: ampliaria o escopo e arriscaria
  regressão no checkout web já em produção; o ganho (abandono/sync) é mirado no app.
