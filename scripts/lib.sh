#!/usr/bin/env bash
# Helpers compartilhados pelos scripts de worktree (setup/run/teardown).
# Fonte única consumida por .superset (config.json) e .conductor (conductor.sh).
# Apenas define funções — não roda nada ao ser carregado via `source`.

# Detect this machine's LAN IP so the Expo app works on a physical device
# (localhost on a phone points to the phone itself). Falls back to localhost.
detect_lan_ip() {
  local ip="" iface
  if command -v ipconfig >/dev/null 2>&1; then            # macOS
    iface="$(route -n get default 2>/dev/null | awk '/interface:/{print $2; exit}')"
    [ -n "$iface" ] && ip="$(ipconfig getifaddr "$iface" 2>/dev/null)"
    [ -z "$ip" ] && ip="$(ipconfig getifaddr en0 2>/dev/null)"
    [ -z "$ip" ] && ip="$(ipconfig getifaddr en1 2>/dev/null)"
  fi
  if [ -z "$ip" ] && command -v hostname >/dev/null 2>&1; then   # Linux fallback
    ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
  fi
  echo "${ip:-localhost}"
}

# Set/replace a KEY=VALUE in an env file, preserving the other lines.
set_env_var() {
  local file="$1" key="$2" value="$3"
  [ -f "$file" ] || : > "$file"
  if grep -q "^${key}=" "$file"; then
    # `|| true`: grep -v sai com 1 quando filtra todas as linhas (arquivo de 1 linha),
    # o que mataria o script inteiro sob `set -e`.
    grep -v "^${key}=" "$file" > "$file.tmp" || true
    mv "$file.tmp" "$file"
  fi
  # Guarantee a trailing newline before appending: the source .env may lack one,
  # which would glue the new var onto the last line (e.g. `DB_PORT=3306FOO=bar`)
  # and corrupt both keys.
  [ -s "$file" ] && [ -n "$(tail -c1 "$file")" ] && printf '\n' >> "$file"
  printf '%s=%s\n' "$key" "$value" >> "$file"
}

# Read a single KEY's value from an env file (last occurrence wins).
read_env() { grep -E "^$2=" "$1" 2>/dev/null | tail -1 | cut -d= -f2-; }
