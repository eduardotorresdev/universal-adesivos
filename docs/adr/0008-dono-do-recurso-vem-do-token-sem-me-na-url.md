# O dono de um recurso vem do token — sem `/me/` na URL, sem `usuario_id` no corpo

**Status:** accepted

As regras REST do projeto (recurso no plural, sem hífen, ação como recurso) não
diziam **onde mora a identidade do dono** de um recurso. Na prática surgiram dois
desvios:

- **`/me/` na URL**: `clientes/me`, `clientes/me/pedidos` e os favoritos do
  `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md` (`clientes/me/favoritos`).
- **`usuario_id` no corpo**: `POST /api/pedidos` aceita `usuario_id` no body
  (`nullable|integer|exists:usuarios,id`) e confia nele.

`/me/` é um **pseudo-recurso** (RPC-ish): o principal autenticado já está no token,
não precisa virar segmento de URL. E `usuario_id` no corpo é **spoofável** — o
`exists` só valida que o id existe, não que ele é de quem está chamando; qualquer
cliente forja um pedido em nome de qualquer Cliente.

## Decisão

O **dono** de um recurso é sempre o **principal autenticado**, derivado do **token
Sanctum**. Nunca um segmento `/me/` na URL; nunca um `usuario_id` (de quem escreve)
no corpo.

- **Leitura** — coleções "do dono" são recursos **top-level escopados pelo token**:
  - `GET /api/pedidos` → os Pedidos do Cliente autenticado (substitui `clientes/me/pedidos`).
  - `GET /api/carrinhos` → o Carrinho do Cliente (já nasce assim no ADR 0007).
  - `GET /api/favoritos` → os Favoritos do Cliente (substitui `clientes/me/favoritos`).
  - `GET /api/clientes` (perfil do próprio) substitui `clientes/me` — ou um recurso
    `perfis` dedicado; a forma exata fica para a migração, a regra é: **sem `/me/`**.
- **Escrita** — a posse vem do token, não do corpo:
  - `POST /api/pedidos` deriva `usuario_id` do token quando há sessão; o corpo
    **não** carrega `usuario_id` de quem escreve. **Convidado** (sem token) segue
    informando `nome` + `telefone`.
- **Visões administrativas/globais** são recursos **distintos e explícitos** (ex.
  `GET /api/pedidos/table` = visão global do admin), nunca o mesmo path com
  comportamento ambíguo por papel. Quando um mesmo path precisa servir papéis
  diferentes, o escopo é o do **papel do token** e está documentado no endpoint.

## Consequences

- Os endpoints `clientes/me/*` existentes (perfil `GET`/`PUT`, `pedidos` `GET`, e
  os favoritos do ADR 0006) viram **dívida de migração** para o namespace top-level.
  Esta ADR **supersede a parte de naming** do ADR 0006: os favoritos passam a
  `GET`/`POST /api/favoritos`, `DELETE /api/favoritos/{produto_id}` e
  `POST /api/favoritos/sincronizacoes` — a **lógica** (buffer + merge) não muda,
  só o path. As issues de Favoritos já publicadas (#63/#64) ficam desatualizadas no
  path e precisam de ajuste antes de implementar.
- Esta ADR **retira do backlog** a "assimetria `/me/`" que o ADR 0007 tinha deixado
  em aberto: a direção é **eliminar** `/me/`, não tolerar. O Carrinho já está conforme.
- `POST /api/pedidos`: **remover `usuario_id` do corpo aceito** e passar a aplicar
  **`auth:sanctum` opcional** — token presente ⇒ `usuario_id` vem do token e
  `usuario_id` no corpo é rejeitado; sem token ⇒ convidado (`nome` + `telefone`
  obrigatórios). Travado por feature test: o caminho convidado **não regride** e o
  spoof de `usuario_id` fica **impossível**.
- `GET /api/pedidos/{id}` hoje tem **duas** implementações (`ClientePedidosController::show`
  filtrando por dono e `PedidosController::show` do admin). Consolidar sob uma regra
  única de autorização: **dono OU admin**.
- A migração de leitura (`pedidos`/`favoritos`/perfil para top-level) **não** é desta
  leva (o Fluxo 3 atual cobre só o checkout). Esta ADR fixa o **alvo** e a **dívida**;
  cada migração entra como fatia própria.

## Alternativas rejeitadas

- **Manter `/me/`** por consistência com o que já existe: perpetua o pseudo-recurso e
  diverge da spec REST do próprio projeto.
- **Um endpoint por papel sem documentar o escopo**: comportamento ambíguo, difícil de
  autorizar e testar.
- **`usuario_id` no corpo com checagem extra** (`== token`): redundante — se há token,
  o corpo é desnecessário; se não há, é convidado. Some com o campo.
