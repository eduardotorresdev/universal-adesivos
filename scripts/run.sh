#!/usr/bin/env bash
# Run button entrypoint, compartilhado por .superset (config.json) e .conductor
# (conductor.sh run). This branch's deliverable is the Expo app, so Run launches Expo
# (not the site's Vite server). It ensures THIS worktree's api/ backend stack is up,
# REFRESHES the LAN IP in app/.env on every run (the IP can change between `setup` and
# now), then starts Expo. EXPO_PUBLIC_* is inlined at Metro start, so the value must be
# correct before boot — hence we rewrite it here and start with --clear.
#
# Não calcula portas: lê COMPOSE_PROJECT_NAME/APP_PORT já persistidos por setup.sh em
# .env/api/.env, então funciona igual sob hash (Superset) ou CONDUCTOR_PORT (Conductor).
set -euo pipefail

cd "$(dirname "$0")/.."

# Shared helpers (detect_lan_ip, set_env_var, read_env) — fonte única em scripts/lib.sh.
# shellcheck source=scripts/lib.sh
. "$(dirname "$0")/lib.sh"

if [ ! -f api/.env ] || [ ! -f .env ]; then
  echo "Falta api/.env ou .env — rode o setup primeiro." >&2
  exit 1
fi

PROJECT="$(read_env .env COMPOSE_PROJECT_NAME)"
APP_PORT="$(read_env api/.env APP_PORT)"
if [ -z "$PROJECT" ] || [ -z "$APP_PORT" ]; then
  echo "COMPOSE_PROJECT_NAME ou APP_PORT ausentes — rode o setup primeiro." >&2
  exit 1
fi

# Make sure the api/ backend is running for this worktree.
DC=(docker compose -p "$PROJECT" --project-directory api -f api/docker-compose.yml)
"${DC[@]}" up -d

# Refresh the Expo target with the current LAN IP + this worktree's api port.
LAN_IP="$(detect_lan_ip)"
set_env_var app/.env EXPO_PUBLIC_API_URL "http://${LAN_IP}:${APP_PORT}"

# Keep the API's APP_URL on the same host: foto URLs are absolute (APP_URL/storage),
# so they must point at the LAN IP too, or a physical device can't load images.
CUR_APP_URL="$(read_env api/.env APP_URL)"
WANT_APP_URL="http://${LAN_IP}:${APP_PORT}"
if [ "$CUR_APP_URL" != "$WANT_APP_URL" ]; then
  set_env_var api/.env APP_URL "$WANT_APP_URL"
  "${DC[@]}" exec -T app php artisan config:clear >/dev/null 2>&1 || true
fi
echo "Expo -> http://${LAN_IP}:${APP_PORT}  (simulador usa localhost; este IP é p/ device físico)"

cd app
[ -d node_modules ] || npm install
exec npx expo start --clear
