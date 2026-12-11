#!/usr/bin/env bash
# Adapter do Conductor: traduz as variáveis injetadas pelo Conductor para o que os
# scripts/ esperam e despacha. scripts/ é a fonte única, compartilhada com .superset
# (.superset/config.json aponta para os mesmos scripts).
#
# O Superset não precisa de adapter: já injeta SUPERSET_ROOT_PATH e, sem overrides de
# porta, scripts/setup.sh cai no fallback por hash do pwd. Aqui sobrescrevemos esse
# fallback com o bloco de portas que o Conductor aloca (CONDUCTOR_PORT..+9), para o
# Conductor rastrear as portas que entregou.
set -euo pipefail

cd "$(dirname "$0")/.."

# setup.sh reaproveita .env reais do repo principal via SUPERSET_ROOT_PATH.
[ -n "${CONDUCTOR_ROOT_PATH:-}" ] && export SUPERSET_ROOT_PATH="$CONDUCTOR_ROOT_PATH"

# Bloco de 10 portas do workspace: CONDUCTOR_PORT até CONDUCTOR_PORT+9.
if [ -n "${CONDUCTOR_PORT:-}" ]; then
  export APP_PORT="$CONDUCTOR_PORT"                 # api/ backend (site + JSON API)
  export ADMINER_PORT="$(( CONDUCTOR_PORT + 1 ))"
  export DB_HOST_PORT="$(( CONDUCTOR_PORT + 2 ))"   # MySQL publicado no host
  export VITE_PORT="$(( CONDUCTOR_PORT + 3 ))"
fi

# Nome do projeto Compose a partir do workspace, sanitizado para [a-z0-9_-].
if [ -n "${CONDUCTOR_WORKSPACE_NAME:-}" ]; then
  slug="$(printf '%s' "$CONDUCTOR_WORKSPACE_NAME" | tr '[:upper:]' '[:lower:]' | tr -c 'a-z0-9_-' '-')"
  export COMPOSE_PROJECT_NAME="ua-${slug}"
fi

case "${1:-}" in
  setup)   exec ./scripts/setup.sh ;;
  run)     exec ./scripts/run.sh ;;
  archive) exec ./scripts/teardown.sh ;;   # archive do Conductor == teardown
  *) echo "uso: $0 {setup|run|archive}" >&2; exit 2 ;;
esac
