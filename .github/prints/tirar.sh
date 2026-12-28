#!/usr/bin/env bash
# Tira os prints nos dois aparelhos. Cada tela é independente: a falha de uma não derruba as outras.
# Uso: tirar.sh <App.app> <pasta de saída>   (PAUSA=segundos de espera pelas fotos, padrão 8)
set -uo pipefail
app=$1 saida=$2 aqui=$(cd "$(dirname "$0")" && pwd)
runtime=com.apple.CoreSimulator.SimRuntime.iOS-26-5
falhas=()

aparelho() { # nome-da-pasta tipo-do-simulador telas...
  local pasta=$1 tipo=$2 udid tela; shift 2
  mkdir -p "$saida/$pasta"
  udid=$(xcrun simctl create "prints-$pasta" "$tipo" "$runtime") &&
    xcrun simctl bootstatus "$udid" -b &&
    xcrun simctl install "$udid" "$app" || { falhas+=("$pasta: simulador"); return; }
  # Barra de status padrão de loja: 9:41, bateria e sinal cheios. Se falhar, o print sai mesmo assim.
  xcrun simctl status_bar "$udid" override --time 9:41 --batteryState charged --batteryLevel 100 \
    --dataNetwork wifi --wifiMode active --wifiBars 3 --cellularMode active --cellularBars 4 || true
  for tela in "$@"; do
    if maestro --device "$udid" test --debug-output "$saida/debug/$pasta-$tela" "$aqui/flows/$tela.yaml" &&
      sleep "${PAUSA:-8}" &&
      xcrun simctl io "$udid" screenshot --type=png "$saida/$pasta/$tela.png" &&
      magick "$saida/$pasta/$tela.png" -alpha off "PNG24:$saida/$pasta/$tela.png"; then
      echo "ok: $pasta/$tela"
    else
      falhas+=("$pasta/$tela")
      # O que estava na tela quando falhou, para corrigir o flow (não vai para a loja).
      mkdir -p "$saida/debug"
      xcrun simctl io "$udid" screenshot "$saida/debug/$pasta-$tela-falha.png" || true
      rm -f "$saida/$pasta/$tela.png"
    fi
  done
  xcrun simctl shutdown "$udid" || true
}

aparelho iphone "iPhone 17 Pro Max" filtro foto conta interesses
aparelho ipad "iPad Pro 13-inch (M5)" filtro foto conta

((${#falhas[@]} == 0)) || { printf 'falhou: %s\n' "${falhas[@]}" >&2; exit 1; }
