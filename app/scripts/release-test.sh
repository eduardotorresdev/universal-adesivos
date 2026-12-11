#!/usr/bin/env bash
#
# release-test.sh — build local + submit de uma versão de TESTE.
#
#   Android -> AAB assinado -> Google Play, track "internal"
#   iOS     -> IPA assinado -> TestFlight
#
# Tudo roda na sua máquina (eas build --local) e o submit é grátis.
# NÃO usa EAS Build na nuvem, então não há custo de build.
#
# Uso:
#   ./scripts/release-test.sh            # ambos (android + ios)
#   ./scripts/release-test.sh android    # só Android
#   ./scripts/release-test.sh ios        # só iOS
#   BUILD_ONLY=1 ./scripts/release-test.sh android   # builda mas não envia
#
# Pré-requisitos (ver RELEASING.md): npx eas login, npx eas init,
# e as credenciais em app/credentials/.

set -euo pipefail

PROFILE="test"
PLATFORM_ARG="${1:-all}"
EAS="${EAS_BIN:-npx --yes eas-cli}"

cd "$(dirname "$0")/.."          # garante que rodamos a partir de app/
OUT_DIR="build"
mkdir -p "$OUT_DIR"

bold() { printf '\033[1m%s\033[0m\n' "$1"; }
info() { printf '\033[1;34m▸ %s\033[0m\n' "$1"; }

release_platform() {
  local platform="$1" ext output
  case "$platform" in
    android) ext="aab" ;;
    ios)     ext="ipa" ;;
    *) echo "plataforma inválida: $platform" >&2; exit 1 ;;
  esac
  output="${OUT_DIR}/${platform}-${PROFILE}.${ext}"

  bold "=== ${platform} :: build local (profile=${PROFILE}) ==="
  $EAS build \
    --platform "$platform" \
    --profile "$PROFILE" \
    --local \
    --non-interactive \
    --output "$output"

  if [[ "${BUILD_ONLY:-0}" == "1" ]]; then
    info "BUILD_ONLY=1 — pulando submit. Artefato: ${output}"
    return
  fi

  bold "=== ${platform} :: submit ($([[ $platform == ios ]] && echo TestFlight || echo 'Play internal')) ==="
  $EAS submit \
    --platform "$platform" \
    --profile "$PROFILE" \
    --path "$output" \
    --non-interactive
  info "${platform}: enviado."
}

case "$PLATFORM_ARG" in
  android|ios) release_platform "$PLATFORM_ARG" ;;
  all)         release_platform android; release_platform ios ;;
  *) echo "uso: $0 [android|ios|all]" >&2; exit 1 ;;
esac

bold "✓ release de teste concluído."
