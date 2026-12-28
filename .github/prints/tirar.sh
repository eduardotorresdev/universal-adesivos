#!/usr/bin/env bash
# Tira os prints nos dois aparelhos. Cada tela é independente: a falha de uma não derruba as outras.
# Uso: tirar.sh <App.app> <pasta de saída>   (PAUSA=segundos de espera pelas fotos, padrão 8; SO=iphone|ipad roda um só; TELAS="conta" só essas)
set -uo pipefail
app=$1 saida=$2 aqui=$(cd "$(dirname "$0")" && pwd)
runtime=com.apple.CoreSimulator.SimRuntime.iOS-26-5
falhas=()
export MAESTRO_DRIVER_STARTUP_TIMEOUT=300000

# Roda com prazo em segundos; estourou, mata o grupo inteiro (o maestro deixa filhos). O macOS não tem `timeout`.
limite() {
  perl -e '$t = shift; $p = fork // die; if (!$p) { setpgrp; exec @ARGV; exit 127 }
    $SIG{ALRM} = sub { print STDERR "estourou ${t}s: @ARGV\n"; kill "KILL", -$p }; alarm $t;
    waitpid $p, 0; exit($? & 127 ? 124 : $? >> 8)' "$@"
}

fluxo() { # udid pasta tela tentativa
  limite 600 maestro --device "$1" test --debug-output "$saida/debug/$2-$3-$4" "$aqui/flows/$3.yaml"
}

aparelho() { # nome-da-pasta tipo-do-simulador telas...
  local pasta=$1 tipo=$2 udid tela; shift 2
  [[ -z "${SO:-}" || "$SO" == "$pasta" ]] || return 0
  mkdir -p "$saida/$pasta"
  udid=$(xcrun simctl create "prints-$pasta" "$tipo" "$runtime") &&
    limite 600 xcrun simctl bootstatus "$udid" -b &&
    limite 180 xcrun simctl install "$udid" "$app" || { falhas+=("$pasta: simulador"); return; }
  # Barra de status padrão de loja: 9:41, bateria e sinal cheios. Se falhar, o print sai mesmo assim.
  xcrun simctl status_bar "$udid" override --time 9:41 --batteryState discharging --batteryLevel 100 \
    --dataNetwork wifi --wifiMode active --wifiBars 3 --cellularMode active --cellularBars 4 || true
  # Aquecimento: a primeira abertura do driver e do app logo após o boot é a lenta; o resultado não importa.
  limite 600 maestro --device "$udid" test --debug-output "$saida/debug/$pasta-aquecimento" "$aqui/flows/_abrir.yaml" || true
  for tela in ${TELAS:-"$@"}; do
    echo "$(date +%T) começando $pasta/$tela"
    # Duas tentativas: no iPad recém-ligado a primeira abertura do app (e do driver) costuma falhar.
    if { fluxo "$udid" "$pasta" "$tela" 1 || fluxo "$udid" "$pasta" "$tela" 2; } &&
      sleep "${PAUSA:-8}" &&
      limite 60 xcrun simctl io "$udid" screenshot --type=png "$saida/$pasta/$tela.png" &&
      magick "$saida/$pasta/$tela.png" -alpha off "PNG24:$saida/$pasta/$tela.png"; then
      echo "ok: $pasta/$tela"
    else
      falhas+=("$pasta/$tela")
      # O que estava na tela quando falhou, para corrigir o flow (não vai para a loja).
      mkdir -p "$saida/debug"
      limite 60 xcrun simctl io "$udid" screenshot "$saida/debug/$pasta-$tela-falha.png" || true
      rm -f "$saida/$pasta/$tela.png"
    fi
  done
  xcrun simctl shutdown "$udid" || true
}

aparelho iphone "iPhone 17 Pro Max" filtro foto conta interesses
aparelho ipad "iPad Pro 13-inch (M5)" filtro foto conta

((${#falhas[@]} == 0)) || { printf 'falhou: %s\n' "${falhas[@]}" >&2; exit 1; }
