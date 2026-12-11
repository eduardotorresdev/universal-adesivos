@/Users/eduardo/.codex/RTK.md

# Estrutura do repo

- **`api/` é o único app Laravel e a fonte da verdade.** Apesar do nome, serve **o site** (Blade + Vite/React) **e** a **API JSON** consumida pelo app mobile. É o que vai para produção (`.github/workflows/prod.yml`/`qa.yml`, `working-directory: ./api`, rsync + `make post-deploy`). O antigo `www/` (duplicata herdada) foi **removido** na consolidação — não recriar.
- **`app/`** é o app mobile Expo; consome o `api/` via `EXPO_PUBLIC_API_URL`. Distribuído manualmente por EAS (sem CI).
- O stack Docker de dev é **único** (`api/docker-compose.yml`), orquestrado por `.superset/setup.sh` / `run.sh` / `teardown.sh` (projeto `ua-<hash>` por worktree).

# Telas do app mobile (grafo de navegação)

- Para saber quais telas existem, como se chega nelas e como elas são, use o MCP **`app-screens`** (`.mcp.json` → `app/scripts/screen-graph-mcp.mjs`): `list_screens`, `tree`, `get_screen`/`view_screen` (png + texto visível), `outgoing`/`incoming`, `find_path`, `search`, `check_graph`, `capture_screens`. Sem MCP: `node app/scripts/screen-graph.mjs help`.
- Fonte: `app/docs/screen-graph.json` (telas, transições com `file:line`, estados capturáveis em `shots`). **Mudou navegação (router.push/replace/back, tela nova)? Atualize o JSON e rode `check_graph`.**
- Capturas (`app/docs/screens/`) saem do app web: `app/scripts/dev-web.sh` sobe MySQL (Apple `container`) + `php artisan serve` + Expo web (:8099) **sem Docker**; depois `capture_screens`. Em dev, `/dev/grafo` navega o grafo no navegador.

# Seed Baseline (dados de teste das worktrees)

- O seed de testes vem de `database/seed/baseline.sql` (na raiz, fora do `api/` para não vazar no rsync de prod) — um snapshot **sanitizado e amostrado** de produção (estrutura + dados anonimizados + tabela `migrations`), versionado no repo. Dados de PII já vêm anonimizados; nada é sanitizado em tempo de setup.
- `setup.sh` importa o baseline num banco vazio e roda `migrate` (no-op até existirem migrations novas, pois o baseline já registra todas as migrations aplicadas). Imagens são preenchidas por `php artisan seed:images` (placeholders do picsum, idempotente).
- **Credenciais de teste** (senha de todos = `password`; emails determinísticos, iguais em toda worktree):
  - **Painel / CMS** (SPA em `/admin`, auth via `POST /api/login`, que exige `tipo_id=1`): `admin@local.test` ou `user2@example.com`. (`admin@local.test`, não `admin@local` — domínio de um único label falha a validação `yup.email()` do formulário de login e nunca loga pela UI, só via API direta.)
  - **Loja / Área do Cliente** (web `/login`, `Auth::attempt` com `tipo_id=2`): `user3@example.com` (tem 6 pedidos). Outros clientes com pedidos: `user13`, `user23`, `user47`, `user54`, `user55`, `user57`, `user62`, `user63`, `user65` (todos `@example.com`).
  - **Pedidos**: os 20 pedidos do seed são todos vivos e ligados a esses clientes, então a Área do Cliente vem populada. `POST /api/pedidos` (guest checkout) é público; `GET /api/pedidos/table` é a visão global do admin.
  - O seed amostra só registros **vivos e conectados** (sem soft-deleted) de usuários/pedidos — Eloquent esconde soft-deleted, então eles seriam inúteis como fixture. Use esses usuários em testes/E2E em vez de criar novos.
- **Regra — schema mudou, atualize o baseline**: ao criar/editar uma migration, **re-salve o baseline**. Como o banco local já é sanitizado (nasceu do baseline), o refresh é só re-dumpar o local por cima do baseline, sem re-anonimizar:

  ```bash
  PROJECT="$(grep '^COMPOSE_PROJECT_NAME=' .env | cut -d= -f2)"
  docker compose -p "$PROJECT" --project-directory api -f api/docker-compose.yml \
    exec -T db mysqldump -uroot -pmysql \
    --no-tablespaces --complete-insert --skip-extended-insert docker \
    > database/seed/baseline.sql
  ```

  Se não atualizar, `setup.sh` importa um baseline desatualizado e o schema diverge de novo (foi o que causou a worktree perdida no passado).
- Dumps crus de produção **nunca** são versionados (ficam em `database/dumps/` na raiz, gitignored). A anonimização inicial é feita uma vez via `php artisan seed:build` (comando em `api/`) contra uma cópia do dump; o comando existe só para re-anonimizar um eventual dump novo de prod.
- Os seeders JSON antigos (usuários, produtos e categorias, com dados reais de clientes) foram **removidos**; os dados de teste vêm só do seed acima. Não recriar.

# API Endpoint Rules

- API endpoints must follow REST resource naming.
- Actions must be modeled as resources, even when they represent operations.
- Use plural resource segments.
- Avoid hyphens in endpoint paths.
- Use `POST /api/syncs`, not `/api/sync`.