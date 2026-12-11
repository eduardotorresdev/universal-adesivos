#!/usr/bin/env bash
# E2E do app (Maestro). Sobe o backend api/ desta worktree, embute o EXPO_PUBLIC_API_URL
# correto, builda/instala o app Release e executa os flows em .maestro/flows.
#
# Por que Release: um dev build (Metro) abre o launcher + dev-menu do expo-dev-client por
# cima da tela. Os flows têm uma guarda que fecha esses overlays se aparecerem
# (.maestro/subflows/dismiss-dev-overlays.yaml), mas o caminho suportado é o Release
# (JS embutido, sem Metro nem overlays).
#
# Por que buildar AQUI: o Release **embute** EXPO_PUBLIC_API_URL no bundle no momento do
# build. Como o IP da máquina muda de rede pra rede, buildar com um .env desatualizado
# deixa o app apontando pra um host inalcançável e o login trava. Por isso o script alinha
# o .env e builda na sequência. Pule com SKIP_BUILD=1 se já buildou com o host atual.
#
# Host alcançável a partir do device (estável, independente do IP da LAN):
#   - iOS Simulator: localhost  (o simulador compartilha a rede do host).
#   - Android Emulator: 10.0.2.2 (alias do host dentro do emulador).
#
# Maestro CLI: https://maestro.mobile.dev  →  curl -Ls https://get.maestro.mobile.dev | bash
#
# Uso:   ./scripts/e2e.sh [ios|android]    (default: ios)
#        SKIP_BUILD=1 ./scripts/e2e.sh     (não rebuilda; assume app já instalado e atual)
#        EMAIL=outro@cliente SENHA=… ./scripts/e2e.sh
set -euo pipefail

cd "$(dirname "$0")/.."
# shellcheck source=scripts/lib.sh
. "$(dirname "$0")/lib.sh"

PLATFORM="${1:-ios}"

if ! command -v maestro >/dev/null 2>&1; then
  echo "Maestro não encontrado. Instale: curl -Ls https://get.maestro.mobile.dev | bash" >&2
  exit 1
fi
if [ ! -f api/.env ] || [ ! -f .env ]; then
  echo "Falta api/.env ou .env — rode o setup primeiro." >&2
  exit 1
fi

# Backend api/ desta worktree no ar.
PROJECT="$(read_env .env COMPOSE_PROJECT_NAME)"
APP_PORT="$(read_env api/.env APP_PORT)"
DC=(docker compose -p "$PROJECT" --project-directory api -f api/docker-compose.yml)
"${DC[@]}" up -d

# Host que o simulador/emulador consegue alcançar (estável, sem depender do IP da LAN).
case "$PLATFORM" in
  ios)     APP_HOST="localhost" ;;
  android) APP_HOST="10.0.2.2" ;;
  *) echo "Plataforma inválida: $PLATFORM (use ios|android)" >&2; exit 1 ;;
esac
set_env_var app/.env EXPO_PUBLIC_API_URL "http://${APP_HOST}:${APP_PORT}"

# Builda/instala o Release com o EXPO_PUBLIC_API_URL recém-alinhado (o bundle embute o
# valor no momento do build). Pule com SKIP_BUILD=1 se já buildou com o host atual.
if [ -z "${SKIP_BUILD:-}" ]; then
  echo "Buildando app Release (${PLATFORM}) com API http://${APP_HOST}:${APP_PORT}…"
  if [ "$PLATFORM" = "ios" ]; then
    (cd app && ./node_modules/.bin/expo run:ios --configuration Release)
  else
    (cd app && ./node_modules/.bin/expo run:android --variant release)
  fi
fi

# Roda os flows. EMAIL/SENHA sobrescrevem os defaults do config.yaml se exportados.
MAESTRO_ARGS=()
[ -n "${EMAIL:-}" ] && MAESTRO_ARGS+=(-e "EMAIL=${EMAIL}")
[ -n "${SENHA:-}" ] && MAESTRO_ARGS+=(-e "SENHA=${SENHA}")

echo "Rodando flows Maestro (${PLATFORM})…"
# `${arr[@]+...}` evita "unbound variable" sob `set -u` quando o array está vazio
# (nenhum EMAIL/SENHA exportado — aí usamos os defaults do config.yaml).
maestro test ${MAESTRO_ARGS[@]+"${MAESTRO_ARGS[@]}"} .maestro/flows
