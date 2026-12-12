#!/usr/bin/env bash
# Workspace setup for Universal Adesivos. The single Laravel app lives in api/ and serves
# BOTH the website (Blade + Vite/React) AND the JSON API consumed by the Expo app (app/).
# Composer/Artisan run inside the PHP container (host has no PHP); npm runs on the host
# for the Expo app (the php:8.2-apache image has no Node).
set -euo pipefail

cd "$(dirname "$0")/.."

# Shared helpers (detect_lan_ip, set_env_var, read_env) — fonte única em scripts/lib.sh.
# shellcheck source=scripts/lib.sh
. "$(dirname "$0")/lib.sh"

# 1. Env files. Reuse the developer's real .env from the main repo when present,
#    otherwise fall back to the committed examples.
copy_env() {
  local dest="$1" root_src="$2" example="$3"
  [ -f "$dest" ] && return 0
  if [ -n "${SUPERSET_ROOT_PATH:-}" ] && [ -f "$SUPERSET_ROOT_PATH/$root_src" ]; then
    cp "$SUPERSET_ROOT_PATH/$root_src" "$dest"
    echo "Copied $root_src from main repo -> $dest"
  else
    cp "$example" "$dest"
    echo "Created $dest from $example"
  fi
}

# --- Per-worktree isolation -------------------------------------------------
# api/docker-compose.yml has no fixed container_name, so Compose namespaces
# containers by project. Derive a stable, unique Compose project name and a
# host-port offset from this worktree's absolute path, so multiple workspaces
# (and the main repo) run side by side without colliding on names or host ports.
# Deterministic: same worktree always gets the same values (idempotent).
#
# Cada valor é um default por hash que pode ser SOBRESCRITO pelo ambiente: o adapter
# do Conductor (.conductor/conductor.sh) exporta COMPOSE_PROJECT_NAME/APP_PORT/... a
# partir do bloco CONDUCTOR_PORT. Sem essas vars (caminho Superset/local) cai no hash.
WORKTREE_HASH="$(pwd | cksum | cut -d' ' -f1)"
PORT_OFFSET=$(( WORKTREE_HASH % 200 ))
COMPOSE_PROJECT_NAME="${COMPOSE_PROJECT_NAME:-ua-${WORKTREE_HASH}}"
APP_PORT="${APP_PORT:-$(( 8100 + PORT_OFFSET ))}"       # api/ backend (Apache): site + JSON API
ADMINER_PORT="${ADMINER_PORT:-$(( 8400 + PORT_OFFSET ))}"
MAILPIT_PORT="${MAILPIT_PORT:-$(( 8700 + PORT_OFFSET ))}"
DB_HOST_PORT="${DB_HOST_PORT:-$(( 33100 + PORT_OFFSET ))}"  # host-published MySQL port (Laravel talks to db:3306 internally)
VITE_PORT="${VITE_PORT:-$(( 5300 + PORT_OFFSET ))}"

# Persist the project name in the root .env so run.sh / teardown.sh agree on it.
set_env_var .env COMPOSE_PROJECT_NAME "$COMPOSE_PROJECT_NAME"
echo "Worktree isolation -> project=$COMPOSE_PROJECT_NAME backend=$APP_PORT adminer=$ADMINER_PORT db=$DB_HOST_PORT vite=$VITE_PORT"

# The api/ stack is the single Compose project for this worktree. Compose reads
# api/.env (the --project-directory) for the host ports; Laravel reads it too, so
# DB_PORT is fine to keep there (Laravel still connects to db:3306 internally).
dc() { docker compose -p "$COMPOSE_PROJECT_NAME" --project-directory api -f api/docker-compose.yml "$@"; }

# Detect the LAN IP up front: foto URLs are absolute (APP_URL/storage), so APP_URL
# must use the LAN IP (not localhost) to be reachable from a physical device.
# run.sh refreshes it at run time, since the IP can change between setup and run.
LAN_IP="$(detect_lan_ip)"

# 2. api/.env — created from inline defaults on first run, then host ports + URLs set.
#    Compose reads this file (the --project-directory) for the host-published ports.
#    DB_HOST_PORT (not DB_PORT!) is the host port: Laravel ALSO reads this .env, and a
#    DB_PORT key here would make it connect to db:<host port> instead of db:3306 inside
#    the network. Leaving DB_PORT unset lets Laravel default to 3306 (the in-network port).
#    FILESYSTEM_DISK=public: Foto::url() resolves via the `public` disk (storage/app/public
#    -> public/storage symlink), served over HTTP at APP_URL/storage. Without it the disk
#    defaults to `local` and image URLs never resolve.
if [ ! -f api/.env ]; then
  cat > api/.env <<'EOF'
APP_NAME="Universal Adesivos"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost
LOG_CHANNEL=stack
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=docker
DB_USERNAME=docker
DB_PASSWORD=docker
FILESYSTEM_DISK=public
CACHE_DRIVER=file
QUEUE_CONNECTION=sync
SESSION_DRIVER=file
EOF
  echo "Created api/.env"
fi
set_env_var api/.env FILESYSTEM_DISK "public"
set_env_var api/.env APP_URL         "http://${LAN_IP}:${APP_PORT}"
set_env_var api/.env APP_PORT        "$APP_PORT"
set_env_var api/.env ADMINER_PORT    "$ADMINER_PORT"
set_env_var api/.env MAILPIT_PORT    "$MAILPIT_PORT"
set_env_var api/.env DB_HOST_PORT    "$DB_HOST_PORT"
set_env_var api/.env VITE_PORT       "$VITE_PORT"
# Mail -> mailpit (serviço do compose, sem envio real; UI em MAILPIT_PORT). Sem isso Laravel
# cai no SMTP default e todo fluxo que manda e-mail (recuperação de senha, pedido) dá 500.
set_env_var api/.env MAIL_MAILER      "smtp"
set_env_var api/.env MAIL_HOST        "mailpit"
set_env_var api/.env MAIL_PORT        "1025"
set_env_var api/.env MAIL_USERNAME    "null"
set_env_var api/.env MAIL_PASSWORD    "null"
set_env_var api/.env MAIL_ENCRYPTION  "null"
set_env_var api/.env MAIL_FROM_ADDRESS "naoresponda@universaladesivos.test"
set_env_var api/.env MAIL_FROM_NAME   '"Universal Adesivos"'
# CMS (resources/cms) axios baseURL — relative so it works from localhost, the LAN
# IP, or any host the browser used to load the page, same-origin, no CORS needed.
# Without this, `yarn build`/`yarn dev` bake in an undefined baseURL and every CMS
# request silently 404s against the SPA route instead of the API.
set_env_var api/.env VITE_API_URL    "/api"
# E2E (Playwright) loga dezenas de vezes com o mesmo admin: sobe o teto dos throttles de login e da API só no dev local.
set_env_var api/.env LOGIN_POR_MINUTO "1000"
set_env_var api/.env API_POR_MINUTO   "10000"

# Expo app -> points to THIS worktree's api/ backend via the LAN IP.
[ -f app/.env ] || cp app/.env.example app/.env
set_env_var app/.env EXPO_PUBLIC_API_URL "http://${LAN_IP}:${APP_PORT}"
echo "Expo EXPO_PUBLIC_API_URL -> http://${LAN_IP}:${APP_PORT}"

# 3. Bring up the stack (build the image on first run). Networks/volumes are namespaced
#    by the Compose project, so each workspace gets its own database volume.
dc up -d --build

# 4. Wait until MySQL accepts connections OVER TCP FROM THE app CONTAINER — the same
#    path `php artisan migrate` uses. A `mysqladmin ping` inside the db container only
#    proves the local socket is up, which it is during MySQL's first-boot init phase
#    (started with --skip-networking); the server then restarts with networking. Probing
#    via the app's PDO waits for that real, network-reachable server, avoiding the
#    "Connection refused" race on migrate the db-side ping would let through.
echo "Waiting for MySQL (TCP reachable from the app container)..."
for _ in $(seq 1 90); do
  if dc exec -T app php -r 'try { new PDO("mysql:host=db;port=3306", "root", "mysql"); } catch (Throwable $e) { exit(1); }' >/dev/null 2>&1; then
    break
  fi
  sleep 2
done

# 5. PHP dependencies and app key (inside the app container).
dc exec -T app composer install --no-interaction --prefer-dist
grep -q '^APP_KEY=base64:' api/.env || dc exec -T app php artisan key:generate
dc exec -T app php artisan config:clear
# Linux (bind mount sem a tradução de uid do Docker Desktop): o www-data do container
# não escreve em storage/ e bootstrap/cache do host, e toda página 500a no laravel.log.
dc exec -T app chmod -R a+rwX storage bootstrap/cache

# 6. Seed baseline. Duas fontes, nesta ordem:
#    (a) repo privado `universal-adesivos-seed` (baseline real sanitizado), baixado com `gh`
#        quando o dev tem acesso (SEED_REPO sobrescreve; arquivo baseline.sql na raiz do repo);
#    (b) database/seed/baseline.sql, o seed FICTÍCIO versionado aqui (gerado por
#        scripts/seed-ficticio.sh), usado sem acesso ao repo privado.
#    Importa uma vez num banco vazio e depois `migrate` (no-op se o baseline já registra as
#    migrations; aplica as novas se o baseline for mais velho que o código).
SEED_REPO="${SEED_REPO:-eduardotorresdev/universal-adesivos-seed}"
BASELINE="database/seed/baseline.sql"
REAL_BASELINE="database/seed/baseline.real.sql" # gitignored
TABLE_COUNT="$(dc exec -T db mysql -uroot -pmysql -N -e \
  "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='docker';" 2>/dev/null | tr -d '[:space:]' || echo 0)"
if [ "${TABLE_COUNT:-0}" = "0" ]; then
  # Só baixa o real com o banco vazio (modo raw: o arquivo passa de 1 MB, a contents API não o devolve no JSON).
  if command -v gh >/dev/null 2>&1 && gh api "repos/$SEED_REPO/contents/baseline.sql" -H 'Accept: application/vnd.github.raw' > "$REAL_BASELINE.tmp" 2>/dev/null && [ -s "$REAL_BASELINE.tmp" ]; then
    mv "$REAL_BASELINE.tmp" "$REAL_BASELINE"
    BASELINE="$REAL_BASELINE"
    echo "Seed: baseline REAL baixado de $SEED_REPO."
  else
    rm -f "$REAL_BASELINE.tmp"
    echo "Seed: sem acesso a $SEED_REPO (gh ausente/sem permissão) — usando o seed fictício versionado."
  fi
  echo "Importando baseline ($BASELINE)..."
  dc exec -T db mysql -uroot -pmysql docker < "$BASELINE"
else
  echo "Baseline já importado — pulando import."
fi
dc exec -T app php artisan migrate --force

# 7. Placeholder images: create the public/storage symlink and fetch one placeholder
#    per foto (idempotent — the baseline carries paths, not files; skips files present).
# Link relativo: também serve fora do container (app/scripts/dev-web.sh).
dc exec -T app ln -sfn ../storage/app/public public/storage
dc exec -T app php artisan seed:images

# 8. Site frontend assets. api/ serves Blade views with @vite directives, which need
#    public/build/manifest.json — without it every site page 500s. Yarn runs on the host
#    (the php:8.2-apache image has no Node). Mirrors prod (prod.yml runs `yarn build`).
( cd api && yarn install --frozen-lockfile && yarn build )

# 9. Expo app dependencies (npm — app/ uses package-lock.json).
( cd app && npm install )

# Os artisan acima rodam como root no container e criam storage/logs/laravel.log sem escrita
# para o Apache (www-data): sem este ajuste final, a 1ª exceção vira 500 sem log.
dc exec -T app chown -R www-data:www-data storage bootstrap/cache

echo "Setup complete."
echo "  api (site + API): http://localhost:${APP_PORT}  |  Adminer: http://localhost:${ADMINER_PORT}  |  Mailpit: http://localhost:${MAILPIT_PORT}"
echo "Run button (scripts/run.sh): sobe o api/, atualiza o IP da LAN e roda o Expo."
echo "          Expo aponta para http://${LAN_IP}:${APP_PORT}"
