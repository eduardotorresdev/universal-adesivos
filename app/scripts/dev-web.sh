#!/usr/bin/env bash
# Sobe o app no WEB (Expo) + backend api/ SEM Docker — base do grafo de telas
# (docs/screen-graph.json) e das capturas (scripts/screen-shots.mjs).
#
#   - MySQL: Apple `container` (macOS 26+); cai pro docker se não houver. Importa o
#     baseline (database/seed/baseline.sql) só se o banco estiver vazio.
#   - Laravel: `php artisan serve` com o PHP local, apontando DB_HOST/DB_PORT pro container
#     via env (não mexe no api/.env).
#   - Expo web na porta WEB_PORT (default 8099; 8081 costuma ser a API).
#
# Uso:   ./scripts/dev-web.sh          # sobe tudo (idempotente) e fica em background
#        ./scripts/dev-web.sh stop     # derruba api + expo + mysql
# Logs:  /tmp/ua-dev-web/{api,expo}.log
set -euo pipefail

cd "$(dirname "$0")/../.."
# shellcheck source=../../scripts/lib.sh
. scripts/lib.sh

APP_PORT="$(read_env api/.env APP_PORT)"; APP_PORT="${APP_PORT:-8186}"
DB_PORT="$(read_env api/.env DB_HOST_PORT)"; DB_PORT="${DB_PORT:-33186}"
WEB_PORT="${WEB_PORT:-8099}"
DB_NAME="ua-mysql-${DB_PORT}"
LOGS=/tmp/ua-dev-web
mkdir -p "$LOGS"

if command -v container >/dev/null 2>&1; then CT=container; else CT=docker; fi

if [ "${1:-}" = "stop" ]; then
  pkill -f "artisan serve --host=0.0.0.0 --port=${APP_PORT}" || true
  pkill -f "0.0.0.0:${APP_PORT}" || true   # o `php -S` filho do artisan serve
  pkill -f "expo start --web --port ${WEB_PORT}" || true
  $CT stop "$DB_NAME" >/dev/null 2>&1 || true
  echo "parado."
  exit 0
fi

MYSQL=(mysql -h127.0.0.1 -P"$DB_PORT" -uroot -pmysql)

# 1) MySQL
if ! "${MYSQL[@]}" -e "select 1" >/dev/null 2>&1; then
  if $CT inspect "$DB_NAME" >/dev/null 2>&1; then
    $CT start "$DB_NAME" >/dev/null
  else
    $CT run -d --name "$DB_NAME" -p "${DB_PORT}:3306" \
      -e MYSQL_ROOT_PASSWORD=mysql -e MYSQL_DATABASE=docker -e MYSQL_USER=docker -e MYSQL_PASSWORD=docker \
      docker.io/library/mysql:8.4 >/dev/null
  fi
  echo -n "aguardando MySQL"
  for _ in $(seq 1 60); do "${MYSQL[@]}" -e "select 1" >/dev/null 2>&1 && break; echo -n .; sleep 2; done; echo
fi
if [ "$("${MYSQL[@]}" -N -e "select count(*) from information_schema.tables where table_schema='docker'" 2>/dev/null)" = "0" ]; then
  echo "importando baseline…"
  "${MYSQL[@]}" docker < database/seed/baseline.sql 2>/dev/null
fi

# 2) Laravel
# Sem Docker não há Mailpit (host.docker.internal:1025): e-mails vão para o log.
export DB_HOST=127.0.0.1 DB_PORT APP_URL="http://localhost:${APP_PORT}" MAIL_MAILER=log
(cd api && php artisan migrate --force >/dev/null)
# public/storage criado pelo stack Docker aponta para /var/www/html/... — sem Docker as
# imagens dariam 404. Link relativo serve aos dois.
if [ ! -e api/public/storage ]; then
  rm -f api/public/storage
  ln -s ../storage/app/public api/public/storage
fi
if ! curl -s -m 5 -o /dev/null "http://localhost:${APP_PORT}/api/produtos"; then
  # Redireciona o grupo inteiro (não só o comando): senão o bash do `cd && …` fica vivo
  # segurando o stdout de quem chamou e um `dev-web.sh | …` nunca termina.
  (cd api && exec nohup php artisan serve --host=0.0.0.0 --port="$APP_PORT") > "$LOGS/api.log" 2>&1 < /dev/null &
  sleep 2
fi

# 3) Expo web — no browser a API é localhost (o .env embute EXPO_PUBLIC_API_URL no bundle).
if [ "$(read_env app/.env EXPO_PUBLIC_API_URL)" != "http://localhost:${APP_PORT}" ]; then
  set_env_var app/.env EXPO_PUBLIC_API_URL "http://localhost:${APP_PORT}"
  pkill -f "expo start --web --port ${WEB_PORT}" || true
  CLEAR=--clear
fi
if ! curl -s -m 5 -o /dev/null "http://localhost:${WEB_PORT}/"; then
  # Sem CI=1: em modo CI o Metro desliga o watch e edições não recarregam. stdin=/dev/null
  # já basta para o Expo não ficar interativo.
  (cd app && BROWSER=none exec nohup ./node_modules/.bin/expo start --web --port "$WEB_PORT" ${CLEAR:-}) > "$LOGS/expo.log" 2>&1 < /dev/null &
  echo -n "aguardando Expo web"
  for _ in $(seq 1 90); do curl -s -m 5 -o /dev/null "http://localhost:${WEB_PORT}/" && break; echo -n .; sleep 2; done; echo
fi

echo "API  http://localhost:${APP_PORT}"
echo "Web  http://localhost:${WEB_PORT}   (grafo: http://localhost:${WEB_PORT}/dev/grafo)"
