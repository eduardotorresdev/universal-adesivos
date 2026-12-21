# Deploy de produção (site + API)

- **Onde roda:** HostGator, servidor **br250** (`br250.hostgator.com.br`, IP do site `192.185.221.160`).
  - App em `~/public_html` (caminho completo no secret `PROD_DEPLOY_PATH`); backups do banco em `~/backups`. PHP do CLI: `/opt/cpanel/ea-php82/root/usr/bin/php`.
  - Em 11/12/2026 a HostGator migrou a conta do **br1032** (IP `162.241.203.230`) para o br250. O servidor antigo ficou com a conta suspensa: se o site cair na página `suspendedpage.cgi`, confira se os NS do domínio no registro.br são `ns250`/`ns251.hostgator.com.br`.
- **Como subir (site + app):** Actions → **Release** (`.github/workflows/release.yml`) → *Run workflow*, na `main`. É **uma aprovação só** (job `gate`, environment `production`); depois ele chama, do mesmo commit:
  - o **site** (`prod.yml`): testes (`web.yml`), backup do banco, manutenção, rsync + `make post-deploy`, sai da manutenção e smoke test (só `200` passa, e a página de suspensão reprova);
  - o **app** (`mobile.yml`, perfil `test`): jest + tsc, Android no alpha do Play e iOS no TestFlight (o iOS só com a variável `IOS_ENABLED=true`).
  - Os checkboxes `site` e `app` (ligados por padrão) pulam o que não mudou. Um lado falhar não derruba o outro.
- **Só o site ou só o app, à parte:** **Deploy site** (`prod.yml`) e **Mobile** (`mobile.yml`) continuam com *Run workflow* próprio, cada um com uma aprovação (o job `gate` deles, environment `production`). O input `gated`, que pula esse gate, existe só no `workflow_call` (quem chama é o `release.yml`, já aprovado); pelo *Run workflow* direto ele não existe, e o gate pede aprovação sempre.
- **Dois environments:**
  - `production`: **só a aprovação** (revisor obrigatório + branch policy). Nenhuma secret.
  - `production-deploy`: onde rodam os jobs que usam secrets (deploy do site, build/envio do Android e do iOS). Sem revisor, branch policy **só `main`**, com as **secrets de deploy dentro**. Assim, um workflow de outra branch não lê as secrets.
- **Secrets de deploy:** `PROD_DEPLOY_HOST` (`br250.hostgator.com.br`), `PROD_DEPLOY_PORT` (22), `PROD_DEPLOY_USER`, `PROD_DEPLOY_PATH`, `PROD_DEPLOY_KEY` + `PROD_DEPLOY_PASS` (chave `deploy_ci`, só do CI, autorizada em cPanel → SSH Access); app: `EXPO_TOKEN`, `GOOGLE_SERVICES_JSON`, `PLAY_SERVICE_ACCOUNT_JSON`, `ASC_API_KEY_P8`, `IOS_DIST_P12_BASE64`, `IOS_DIST_P12_PASSWORD` (se houver), `IOS_PROVISIONING_PROFILE_BASE64`. A variável `IOS_ENABLED` fica no repositório (não é secret).
- **Não há QA.** O deploy do repo `universal-adesivos-legado` está **desativado** (ele apontava para o br1032); não reative.

### Trava "cadastro com aprovação antes do preço" (`APROVACAO_PRECO`)

- **O que faz, ligada:** visitante e cliente não aprovado veem o catálogo **sem preço** (o preço sai da resposta da API e do site), não têm carrinho e não fecham pedido (`POST /api/pedidos` exige cliente aprovado: o checkout de convidado deixa de existir). Admin e cliente aprovado seguem como hoje.
- **Desligada (padrão):** tudo exatamente como antes da feature, inclusive o checkout de convidado. O cadastro e a fila de aprovação do painel funcionam com ela desligada.
- **Ordem para ligar** (o app antigo mostra "R$ NaN" e erra no carrinho com a trava ligada):
  1. todos os PRs da feature em prod (site) e o **build novo do app publicado nas lojas** (Android alpha e TestFlight/App Store);
  2. ligar a trava no servidor.
- **Ligar:** no `.env` do servidor (`PROD_DEPLOY_PATH`), `APROVACAO_PRECO=true`, depois `php artisan config:clear` (PHP do CLI acima; o deploy não cacheia a config). Não precisa de deploy.
- **Desligar:** `APROVACAO_PRECO=false` (ou apagar a linha) e `php artisan config:clear`.
- Conferir: como visitante, `curl -s https://universaladesivos.com.br/api/produtos | grep -c '"price"'` dá `0` com a trava ligada e mais que `0` desligada.
- Conferir o site também: `curl -s https://universaladesivos.com.br/ | grep -c 'R\$'` dá `0` com a trava ligada (a vitrine do visitante não mostra nem o preço "de" das promoções).

### Mover as secrets do repositório para o `production-deploy` (DevOps, uma vez)

Até o passo 3, os jobs já rodam no `production-deploy` e leem as secrets **do repositório** (o GitHub cai nelas quando o environment não tem a sua). Nada quebra entre o merge e a mudança; a proteção só passa a valer no passo 4.

1. **Criar e travar o environment** (se o primeiro run depois do merge já o criou, só configurar): Settings → Environments → `production-deploy`: sem revisor; *Deployment branches and tags* → *Selected branches and tags* → `main`. Conferir que o `production` segue com revisor + branch policy.
2. **Copiar as secrets para o environment**, com os mesmos nomes e valores (o GitHub não mostra os valores do repositório; eles estão na pasta de credenciais): `gh secret set NOME --env production-deploy < arquivo` (ou `--body`), uma por secret da lista acima.
   - Conferir: `gh api repos/eduardotorresdev/universal-adesivos/environments/production-deploy/secrets --jq '.secrets[].name'`.
3. **Validar**: disparar o **Release** (ou o **Deploy site** e o **Mobile**). Com as duas cópias, vale a do environment: se passar, as do environment estão certas.
4. **Apagar as do repositório**: `gh secret delete NOME` (repositório, sem `--env`), uma por secret. `gh api repos/eduardotorresdev/universal-adesivos/actions/secrets --jq '.secrets[].name'` deve sair vazio.
   - Se algo falhar depois: recriar a secret no `production-deploy` (não no repositório) e disparar de novo.
