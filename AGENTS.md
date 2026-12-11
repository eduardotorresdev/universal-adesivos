@/Users/eduardo/.codex/RTK.md

# Estrutura do repo

- **`api/` é o único app Laravel e a fonte da verdade.** Apesar do nome, serve **o site** (Blade + Vite/React) **e** a **API JSON** consumida pelo app mobile. É o que vai para produção (`.github/workflows/prod.yml`, runbook em `docs/deploy-prod.md`, `working-directory: ./api`, rsync + `make post-deploy`). O antigo `www/` (duplicata herdada) foi **removido** na consolidação — não recriar.
- **`app/`** é o app mobile Expo; consome o `api/` via `EXPO_PUBLIC_API_URL`. Distribuído manualmente por EAS (sem CI).
- O stack Docker de dev é **único** (`api/docker-compose.yml`), orquestrado por `.superset/setup.sh` / `run.sh` / `teardown.sh` (projeto `ua-<hash>` por worktree).

# Telas do app mobile (grafo de navegação)

- Para saber quais telas existem, como se chega nelas e como elas são, use o MCP **`app-screens`** (`.mcp.json` → `app/scripts/screen-graph-mcp.mjs`): `list_screens`, `tree`, `get_screen`/`view_screen` (png + texto visível), `outgoing`/`incoming`, `find_path`, `search`, `check_graph`, `capture_screens`. Sem MCP: `node app/scripts/screen-graph.mjs help`.
- Fonte: `app/docs/screen-graph.json` (telas, transições com `file:line`, estados capturáveis em `shots`). **Mudou navegação (router.push/replace/back, tela nova)? Atualize o JSON e rode `check_graph`.**
- Capturas (`app/docs/screens/`) saem do app web: `app/scripts/dev-web.sh` sobe MySQL (Apple `container`) + `php artisan serve` + Expo web (:8099) **sem Docker**; depois `capture_screens`. Em dev, `/dev/grafo` navega o grafo no navegador.

# Seed Baseline (dados de teste das worktrees)

- **Duas fontes, escolhidas pelo `scripts/setup.sh` (passo 6)**: (1) se `gh` tem acesso ao repo privado **`universal-adesivos-seed`** (`SEED_REPO` sobrescreve), baixa o `baseline.sql` real de lá para `database/seed/baseline.real.sql` (gitignored) e importa esse; (2) sem acesso (ex.: contribuidor do repo público), importa o **seed fictício** versionado em `database/seed/baseline.sql`. Depois roda `migrate` (no-op até existirem migrations novas). Imagens: `php artisan seed:images` (placeholders, idempotente).
- **O seed fictício é gerado, nada vem de produção**: `php artisan seed:ficticio` (`api/app/Console/Commands/SeedFicticio.php`) popula um schema recém-migrado com dados inventados e determinísticos: árvore do catálogo (ADR 0022: tipos com subnível, marcas/modelos de moto inventados, cilindrada, ano, cor, acabamento, tema), produtos com código, variantes (versão + cor) e preços, o segmento exclusivo "Lojistas de Faixas" (Faixas Adesivas), clientes e 20 pedidos. `scripts/seed-ficticio.sh` faz o ciclo todo (schema scratch → `migrate` → `seed:ficticio` → `mysqldump` por cima de `database/seed/baseline.sql`).
- **Credenciais de teste** (senha de todos = `password`; iguais nas duas fontes, em toda worktree):
  - **Painel / CMS** (SPA em `/admin`, auth via `POST /api/login`, que exige `tipo_id=1`): `admin@local.test` ou `user2@example.com`. (`admin@local.test`, não `admin@local` — domínio de um único label falha a validação `yup.email()` do login.)
  - **Loja / Área do Cliente** (web `/login`, `Auth::attempt` com `tipo_id=2`): `user3@example.com` (tem 6 pedidos, entre eles o #27 usado pelo flow `pedido-repetir`). Outros clientes com pedidos: `user13` (membro do segmento exclusivo, vê as Faixas), `user23`, `user47`, `user54`, `user55`, `user57`, `user62`, `user63`, `user65` (todos `@example.com`).
  - **Produto 765** ("Kit Emblema Sirius") existe de propósito: o flow `carrinho-merge-login` depende dele.
  - **Pedidos**: `POST /api/pedidos` (guest checkout) é público; `GET /api/pedidos/table` é a visão global do admin.
  - Use esses usuários em testes/E2E em vez de criar novos.
- **Regra — schema mudou, regere o seed fictício**: ao criar/editar uma migration, rode `scripts/seed-ficticio.sh` e commite o `baseline.sql`. Se não atualizar, o `setup.sh` importa um baseline desatualizado e o schema diverge. (O baseline real, no repo privado, é atualizado por quem o mantém.)
- Dumps crus de produção **nunca** são versionados aqui. O comando `seed:build` (anonimização de dump de prod) foi removido junto com o baseline real; o seed real vive só no repo privado.
- Os seeders JSON antigos (usuários, produtos e categorias, com dados reais de clientes) foram **removidos**; não recriar. Os seeders de referência (`Status`, `Permission`, `Cargo`, `Estado`, `Cidade`, `QuantidadeTipo`) continuam e são chamados pelo `seed:ficticio`.

# API Endpoint Rules

- API endpoints must follow REST resource naming.
- Actions must be modeled as resources, even when they represent operations.
- Use plural resource segments.
- Avoid hyphens in endpoint paths.
- Use `POST /api/syncs`, not `/api/sync`.