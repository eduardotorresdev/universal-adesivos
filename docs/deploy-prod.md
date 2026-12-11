# Deploy de produção (site + API)

- **Onde roda:** HostGator, conta cPanel `unive579`, servidor **br250** (`br250.hostgator.com.br`, IP do site `192.185.221.160`).
  - App em `/home2/unive579/public_html`; backups do banco em `~/backups`. PHP do CLI: `/opt/cpanel/ea-php82/root/usr/bin/php`.
  - Em 11/12/2026 a HostGator migrou a conta do **br1032** (`/home3`, IP `162.241.203.230`) para o br250. O servidor antigo ficou com a conta suspensa: se o site cair na página `suspendedpage.cgi`, confira se os NS do domínio no registro.br são `ns250`/`ns251.hostgator.com.br`.
- **Como subir:** Actions → **Release** (`.github/workflows/prod.yml`) → *Run workflow*. Ele roda os testes (`web.yml`), faz backup do banco, entra em manutenção, faz rsync + `make post-deploy`, sai da manutenção e roda o smoke test (só `200` passa, e a página de suspensão reprova).
- **Secrets** (environment `production`): `PROD_DEPLOY_HOST` (`br250.hostgator.com.br`), `PROD_DEPLOY_PORT` (22), `PROD_DEPLOY_USER`, `PROD_DEPLOY_PATH`, `PROD_DEPLOY_KEY` + `PROD_DEPLOY_PASS` (chave `deploy_ci`, só do CI, autorizada em cPanel → SSH Access).
- **Não há QA.** O deploy do repo `universal-adesivos-legado` está **desativado** (ele apontava para o br1032); não reative.
