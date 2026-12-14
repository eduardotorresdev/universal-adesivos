# Produto exclusivo — Segmento como unidade de elegibilidade, gating server-side auth-aware, ocultação silenciosa

**Status:** accepted

O dono quer produtos de **exclusividade**: certos produtos só aparecem para certos
clientes. É requisito de **segurança**, não de apresentação — não podemos expor produto
exclusivo a quem não tem acesso, nem sua existência. Hoje o catálogo (`GET /produtos`,
`GET /produtos/{id}`) é **público** (fora do grupo `auth`) e nem sabe quem pergunta;
"promoção"/"lançamento" são estados **derivados** de preço/data, iguais para todos —
nenhum serve de base para restrição de acesso.

## Decisão

Exclusividade é uma **relação armazenada e checada no servidor**, mediada por **Segmento**:

1. **Segmento = grupo nomeado de Clientes**, entidade first-class. Muitos-para-muitos dos
   dois lados: um Cliente pertence a zero+ Segmentos (`segmento_usuario` — Cliente é
   `Usuario` com `tipo_id=2`, sem model próprio, então o pivot usa `usuario_id`); um Produto
   exclusivo é atado a um+ Segmentos (`produto_segmento`). Produto **sem** vínculo de
   segmento é aberto a todos; **com** vínculo vira exclusivo.
2. **Elegibilidade = interseção não-vazia** entre os Segmentos do Cliente e os do Produto,
   resolvida a partir da **identidade do token** (ADR 0008 — dono/papel vem do token, sem
   `/me`). **Visitante** (sem identidade → sem Segmento) nunca é elegível.
3. **Gating por um único scope reusável** (`Produto::visivelPara($cliente)`), aplicado em
   **toda** query que expõe produto — não checagem espalhada. O catálogo público vira
   **auth-aware** (autenticação opcional): sem token → só produtos abertos; com token →
   abertos + exclusivos dos Segmentos do Cliente.
4. **Ocultação é sempre silenciosa.** Para o não-elegível o produto exclusivo **some** da
   lista/busca e o detalhe responde **404** (não vaza nem a existência). Contrasta com a
   reconciliação de produto morto (ADR 0009), que **sinaliza** — exclusividade nunca
   sinaliza.

Gestão (CMS): página **Segmentos** (CRUD + roster de clientes); no form do Produto, um
**multi-select de segmentos** (ligou = exclusivo).

### Refinamentos da fatia de domínio (slice API — CRUD, issue #120)

- **Segmento tem estado `ativo`**, e ele **faz parte do gate de segurança**: a elegibilidade
  conta **só Segmentos ativos**. `ativo=false` é um interruptor que oculta os exclusivos do
  Segmento de **todos** (inclusive membros) sem apagar vínculos — distinto de **excluir**.
  Um produto atado só a Segmentos inativos continua **exclusivo** (não vira aberto): some de
  todos, não vaza. Só vira **aberto** quando fica com **zero** vínculos de Segmento.
- **Excluir Segmento é bloqueado (409) enquanto houver Produto vinculado.** Como remover o
  último vínculo tornaria o produto **aberto** (vazamento silencioso), o admin precisa
  desvincular os produtos antes. Soft delete (padrão dos outros CRUDs). Excluir Segmento com
  só Clientes no roster é permitido.
- **Nome do Segmento não é único** — o admin pode repetir nomes (a identidade é o id).
- **Roster** só admite **Cliente** (`tipo_id=2`); tentar adicionar admin (`1`) ou Contato
  (`3`) → **422**. Adicionar um membro que já está no Segmento é **idempotente** (200,
  `syncWithoutDetaching`), não é conflito.
- **Duas superfícies de escrita para Produto↔Segmento**, cada uma no dono natural da sua UI:
  o **roster de Clientes** vive no lado do Segmento (`POST/DELETE /api/segmentos/{id}/clientes`);
  o vínculo de **Produtos** existe nos dois lados — **produto-side** `PUT /api/produtos/{id}/segmentos`
  (sync do set inteiro, casa 1:1 com o multi-select do form de Produto do #122) **e**
  **segmento-side** `POST/DELETE /api/segmentos/{id}/produtos` (gerir da página do Segmento).
  Ambos operam sobre o mesmo pivot `produto_segmento`.
- **Escrita de vínculo é admin-only.** Como ligar produto↔segmento é o que define
  exclusividade (segurança), o novo `PUT /api/produtos/{id}/segmentos` entra sob o grupo
  `admin` (`tipo_id=1`). Isso expôs — e esta leva **corrige** — um gap pré-existente: as
  rotas de escrita de `produtos` (`store/update/destroy/table`) estavam no grupo externo
  `auth:sanctum` (qualquer logado, incl. Cliente), não no grupo `admin`; passam para dentro
  do `admin`.

## Superfícies afetadas

- **API (gating — segurança, app E site)**: scope `visivelPara` em catálogo, busca e
  detalhe (auth opcional); **favoritos** (esconde exclusivo perdido, como soft-deleted);
  **carrinho** (dropa item exclusivo não-elegível na reconciliação da leitura e no merge do
  buffer do convidado; idem na validação stateless do site); **recomendação** (filtra o pool
  — nunca sugere exclusivo a não-elegível); **repetir pedido** (pula item exclusivo
  não-elegível, contado no aviso genérico de indisponível — ver emenda abaixo);
  **banners/links** (sem checagem automática — ver emenda abaixo). Migrations `segmentos`, `segmento_usuario`, `produto_segmento` + re-salvar
  `database/seed/baseline.sql`.
- **CMS**: página Segmentos (CRUD + roster); multi-select de segmentos no form de Produto.
- **App**: tag **Exclusivo** + **moldura/borda premium** no card e destaque na interna;
  empilha com precedência **Exclusivo > Promoção > Lançamento**.
- **Site cliente (web)**: **gating** nesta leva (a vitrine do site precisa passar pela mesma
  query gated); **visual/tag** fica para leva seguinte.

## Consequences

- Endpoints antes 100% públicos passam a ler a identidade quando presente; o comportamento
  padrão sem token permanece (só produtos abertos), então não quebra o convidado.
- Elegibilidade é avaliada **a cada request** (vem do scope vivo) — revogar um Cliente de um
  Segmento tem efeito imediato, sem cache a invalidar.
- Um Cliente que fez pedido de produto exclusivo e depois perdeu o Segmento vê o item sumir
  de "repetir pedido" só com o aviso genérico — aceito (a alternativa vazaria o produto).

## Emenda (issue #119)

- **Repetir pedido não é silencioso**: o item exclusivo não-elegível é pulado e entra na
  mesma contagem dos itens sumidos (`skippedCount`), que o app mostra como aviso genérico
  ("N itens indisponíveis foram removidos" / "Nenhum item deste pedido está mais
  disponível"). Aceito: o aviso não distingue exclusivo de produto morto, então não vaza
  a existência nem a exclusividade.
- **Banner com link para produto exclusivo não é checado.** O link do banner é texto livre
  e só o site o renderiza; o site não tem URL própria de produto (o detalhe abre em modal
  a partir da vitrine) e o app não exibe banners. Não há formato de link reconhecível para
  o CMS cruzar com `produto_segmento`, então não há aviso ao salvar. Cuidado operacional:
  não divulgar produto exclusivo em banner (é público). Se surgir uma URL de produto
  (rota no site ou deep link exibido em banner), o `BannersController` passa a avisar
  ao salvar quando o destino for exclusivo.

## Emenda (#121, #122) — Segmento também recorta regras

O Segmento deixa de ser só gate de produto: recomendação (#121) e brinde (#122) podem ser
restritos a um Segmento (`segmento_id`, só com público logado). A elegibilidade é a mesma
deste ADR (membro do roster de Segmento **ativo**; visitante nunca), num scope único
(`RestritoPorSegmento::scopeParaUsuario`). A recusa também é silenciosa: o não-membro só não vê a
regra. Excluir Segmento dá 409 também enquanto houver recomendação ou brinde vinculado, como já
era com produto.

## Alternativas rejeitadas

- **Allowlist direta Cliente↔Produto** (sem Segmento): mais simples, mas vira trabalho manual
  N×M quando "uma turma vê vários produtos" — Segmento reaproveita o grupo. (Considerado e
  rejeitado na deliberação.)
- **Visível-com-cadeado** (teaser bloqueado): rejeitado — expõe existência do produto, fere o
  requisito de segurança.
- **Checagem de acesso espalhada** por controller: rejeitada — um scope central é a única
  forma de garantir que nenhuma superfície nova vaze por esquecimento.
- **Reusar "promoção/lançamento"** ou uma flag booleana no Produto: não sustenta "quais
  clientes" — exclusividade é relacional (Cliente↔Produto via Segmento), não um atributo.
