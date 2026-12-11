#!/usr/bin/env bash
# Preflight do deploy de produção — SOMENTE LEITURA (go/no-go).
#
# Roda da máquina local, fala com prod por SSH (host do ~/.ssh/config) e
# imprime OK/WARN/FAIL por checagem. Sai != 0 se houver qualquer FAIL:
# nesse caso NÃO deploya.
#
#   scripts/prod-preflight.sh            # host padrão: universaladesivos.com.br
#   PROD_HOST=outro scripts/prod-preflight.sh
set -euo pipefail

cd "$(dirname "$0")/.."

HOST="${PROD_HOST:-universaladesivos.com.br}"
DOCROOT="${PROD_DOCROOT:-public_html}"
PHP=/opt/cpanel/ea-php82/root/usr/bin/php

HTACCESS_SHA="$(shasum -a 256 api/.htaccess | cut -d' ' -f1)"

# --- checagens remotas -------------------------------------------------------
remote_script() {
  cat <<'REMOTE'
set -u
cd ~/"$DOCROOT" || { echo "FAIL 1 docroot ~/$DOCROOT inexistente"; exit 0; }

# 1. PHP
v="$($PHP -r 'echo PHP_VERSION;' 2>/dev/null || true)"
case "$v" in 8.2.*) echo "OK 1 PHP $v";; *) echo "FAIL 1 PHP '$v' (esperado 8.2.x)";; esac

# 2. Espaço (quota em KB): folga >= 3x o tamanho do docroot
size_kb="$(du -sk . 2>/dev/null | cut -f1)"
read -r used limit < <(quota -w 2>/dev/null | awk 'NR>2 && $3+0>0 {print $2+0, $3+0; exit}')
if [ -n "${limit:-}" ]; then
  free_kb=$((limit - used))
  if [ "$free_kb" -ge $((size_kb * 3)) ]; then
    echo "OK 2 espaço livre $((free_kb/1024)) MB (docroot $((size_kb/1024)) MB)"
  else
    echo "FAIL 2 espaço livre $((free_kb/1024)) MB < 3x docroot ($((size_kb/1024)) MB)"
  fi
else
  echo "WARN 2 quota ilegível; docroot $((size_kb/1024)) MB — conferir df: $(df -h ~ | tail -1)"
fi

# 3. .env
envval() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | tr -d '"' ; }
missing=""
for k in APP_KEY DB_DATABASE DB_USERNAME DB_PASSWORD MAIL_HOST MAIL_USERNAME MAIL_PASSWORD; do
  [ -n "$(envval $k)" ] || missing="$missing $k"
done
[ -z "$missing" ] && echo "OK 3 .env com chaves obrigatórias" || echo "FAIL 3 .env sem:$missing"
[ "$(envval APP_ENV)" = production ] && echo "OK 3 APP_ENV=production" || echo "FAIL 3 APP_ENV=$(envval APP_ENV)"
[ "$(envval APP_DEBUG)" = false ] && echo "OK 3 APP_DEBUG=false" || echo "FAIL 3 APP_DEBUG=$(envval APP_DEBUG)"

# 4-6, 11, 14: consultas ao banco (Laravel bootado com o .env de prod)
tmp="$(mktemp /tmp/ua-preflight-XXXX.php)"
cat > "$tmp" <<'PHPCODE'
<?php
chdir($argv[1]);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
try { DB::connection()->getPdo(); } catch (\Throwable $e) { echo "FAIL 4 banco não conecta: {$e->getMessage()}\n"; exit; }
echo "OK 4 banco conecta (".DB::connection()->getDatabaseName().")\n";

$rodadas = DB::table('migrations')->pluck('migration')->all();
$arquivos = array_map(fn ($f) => basename($f, '.php'), glob('database/migrations/*.php'));
$pendentes = array_diff($arquivos, $rodadas);
echo (count($pendentes) ? "FAIL 4 migrations pendentes no código atual: ".implode(', ', $pendentes) : "OK 4 ".count($rodadas)." migrations aplicadas, nenhuma pendente")."\n";

if (Schema::hasColumn('pedidos', 'status_id')) {
    $ids = DB::table('pedidos')->distinct()->pluck('status_id')->map(fn ($v) => (int) $v)->all();
    $fora = array_diff($ids, [3, 4, 5]);
    $dist = json_encode(DB::table('pedidos')->selectRaw('status_id, count(*) c')->groupBy('status_id')->pluck('c', 'status_id'));
    echo (count($fora) ? "FAIL 5 pedidos.status_id fora do mapeamento (3/4/5): ".implode(',', $fora)." $dist" : "OK 5 pedidos.status_id ⊂ {3,4,5} $dist")."\n";
} else {
    echo "WARN 5 pedidos.status_id já não existe (migration de status já aplicada?)\n";
}
$semEmail = DB::table('usuarios')->whereNull('email')->count();
echo "OK 5 usuarios: ".DB::table('usuarios')->count()." (email nulo: $semEmail); UNIQUE(telefone_normalizado,tipo_id) nasce vazio\n";

$semFoto = DB::table('pedido_produtos as pp')->whereNull('pp.deleted_at')
    ->whereNotExists(fn ($q) => $q->from('fotos')->whereColumn('fotos.foto_id', 'pp.id')->where('fotos.foto_type', 'like', '%PedidoProduto'))->count();
$semEmb = DB::table('pedido_produtos as pp')->whereNull('pp.deleted_at')
    ->whereNotExists(fn ($q) => $q->from('quantidade_produtos as qp')->whereColumn('qp.produto_id', 'pp.id')->where('qp.produto_type', 'like', '%PedidoProduto'))->count();
echo ($semFoto || $semEmb ? "WARN" : "OK")." 6 pedido_produtos sem foto: $semFoto, sem embalagem: $semEmb (a correção da Área do Cliente cobre)\n";

$jobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
echo ($jobs ? "WARN 11 $jobs job(s) na fila" : "OK 11 fila vazia")."\n";

echo "OK 14 último pedido: ".DB::table('pedidos')->max('created_at')." | pedidos: ".DB::table('pedidos')->count()."\n";
PHPCODE
$PHP "$tmp" "$PWD" 2>&1 | grep -E '^(OK|WARN|FAIL) ' || echo "FAIL 4 script de banco falhou"
rm -f "$tmp"

# 7. .htaccess do docroot == api/.htaccess do repo (o rsync sobrescreve)
remote_sha="$(sha256sum .htaccess 2>/dev/null | cut -d' ' -f1)"
[ "$remote_sha" = "$HTACCESS_SHA" ] && echo "OK 7 .htaccess idêntico ao do repo" \
  || echo "FAIL 7 .htaccess difere do api/.htaccess (o deploy vai sobrescrever) — rode: ssh HOST cat ~/$DOCROOT/.htaccess | diff - api/.htaccess"

# 8. Arquivos só-servidor
for f in .env storage .user.ini .well-known; do
  [ -e "$f" ] && echo "OK 8 presente: $f" || echo "WARN 8 ausente: $f"
done
[ -L public/storage ] && echo "OK 8 symlink public/storage -> $(readlink public/storage)" || echo "WARN 8 public/storage não é symlink"
echo "OK 8 uploads em storage/app: $(find storage/app -type f 2>/dev/null | wc -l) arquivos"

# 9. Hashes git dos arquivos de código (comparados localmente com o histórico)
find app bootstrap/app.php config database lang resources routes -type f 2>/dev/null \
  | while read -r f; do echo "HASH $(git hash-object "$f") $f"; done

# 10. Escrita
for d in storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache; do
  [ -w "$d" ] && echo "OK 10 gravável: $d" || echo "FAIL 10 não gravável: $d"
done

# 11. Cron
c="$(crontab -l 2>/dev/null | grep -vE '^\s*(#|$)' || true)"
[ -n "$c" ] && echo "OK 11 crontab: $(echo "$c" | wc -l) linha(s) — $(echo "$c" | tr '\n' ';' | cut -c1-200)" || echo "OK 11 crontab vazio"
REMOTE
}

remote_out="$(remote_script | ssh -o BatchMode=yes "$HOST" \
  "DOCROOT='$DOCROOT' PHP='$PHP' HTACCESS_SHA='$HTACCESS_SHA' bash -s")"

# --- 9: arquivos de prod sem equivalente no histórico do git (hotfix manual?) --
unknown="$(echo "$remote_out" | awk '/^HASH /{print $2, $3}' \
  | while read -r h f; do git cat-file -e "$h" 2>/dev/null || echo "$f"; done)"
checks="$(echo "$remote_out" | grep -v '^HASH ')"
if [ -z "$unknown" ]; then
  checks="$checks"$'\n'"OK 9 todo arquivo de código em prod existe no histórico do git"
else
  checks="$checks"$'\n'"WARN 9 $(echo "$unknown" | wc -l | tr -d ' ') arquivo(s) em prod sem equivalente no git (hotfix manual? revisar antes): $(echo "$unknown" | head -20 | tr '\n' ' ')"
fi

# --- 12: secrets do workflow de produção --------------------------------------
secrets="$(gh secret list 2>/dev/null | awk '{print $1}')"
missing=""
for s in PROD_DEPLOY_HOST PROD_DEPLOY_USER PROD_DEPLOY_PATH PROD_DEPLOY_KEY PROD_DEPLOY_PASS; do
  echo "$secrets" | grep -qx "$s" || missing="$missing $s"
done
[ -z "$missing" ] && checks="$checks"$'\n'"OK 12 secrets PROD_* presentes" || checks="$checks"$'\n'"FAIL 12 secrets ausentes:$missing"

echo "$checks" | sort -t' ' -k2,2n -s
echo
fails="$(echo "$checks" | grep -c '^FAIL' || true)"
warns="$(echo "$checks" | grep -c '^WARN' || true)"
echo "Resumo: $fails FAIL, $warns WARN"
[ "$fails" -eq 0 ]
