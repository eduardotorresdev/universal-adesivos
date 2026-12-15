# Deploy de produção (site + API)

- **Onde roda:** HostGator, servidor **br250** (`br250.hostgator.com.br`, IP do site `192.185.221.160`).
  - App em `~/public_html` (caminho completo no secret `PROD_DEPLOY_PATH`); backups do banco em `~/backups`. PHP do CLI: `/opt/cpanel/ea-php82/root/usr/bin/php`.
  - Em 11/12/2026 a HostGator migrou a conta do **br1032** (IP `162.241.203.230`) para o br250. O servidor antigo ficou com a conta suspensa: se o site cair na página `suspendedpage.cgi`, confira se os NS do domínio no registro.br são `ns250`/`ns251.hostgator.com.br`.
- **Como subir (site + app):** Actions → **Release** (`.github/workflows/release.yml`) → *Run workflow*, na `main`. É **uma aprovação só** (job `gate`, environment `production`); depois ele chama, do mesmo commit:
  - o **site** (`prod.yml`): testes (`web.yml`), backup do banco, manutenção, rsync + `make post-deploy`, sai da manutenção e smoke test (só `200` passa, e a página de suspensão reprova);
  - o **app** (`mobile.yml`, perfil `test`): jest + tsc, Android no alpha do Play e iOS no TestFlight (o iOS só com a variável `IOS_ENABLED=true`).
  - Os checkboxes `site` e `app` (ligados por padrão) pulam o que não mudou. Um lado falhar não derruba o outro.
- **Só o site ou só o app, à parte:** **Deploy site** (`prod.yml`) e **Mobile** (`mobile.yml`) continuam com *Run workflow* próprio, cada um com a sua aprovação. O input `gated`, que tira a segunda aprovação, existe só no `workflow_call` (quem chama é o `release.yml`, já aprovado); pelo *Run workflow* direto ele não existe, e o job pede aprovação sempre.
- **Secrets** (do repositório; o environment `production` só guarda a aprovação e a regra de branch): `PROD_DEPLOY_HOST` (`br250.hostgator.com.br`), `PROD_DEPLOY_PORT` (22), `PROD_DEPLOY_USER`, `PROD_DEPLOY_PATH`, `PROD_DEPLOY_KEY` + `PROD_DEPLOY_PASS` (chave `deploy_ci`, só do CI, autorizada em cPanel → SSH Access).
- **Não há QA.** O deploy do repo `universal-adesivos-legado` está **desativado** (ele apontava para o br1032); não reative.
