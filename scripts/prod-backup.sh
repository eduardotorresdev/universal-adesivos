#!/usr/bin/env bash
# Backup completo de produção, antes de qualquer deploy.
#
# No servidor, em ~/backups/prod-<AAAAMMDD-HHMM>/:
#   db-<banco>.sql.gz   dump completo (single-transaction, rotinas, triggers, eventos)
#   db-rowcounts.txt    COUNT(*) exato por tabela (referência para restore)
#   public_html.tgz     docroot inteiro, sem excludes (storage/, .env, .htaccess*, demo.apk...)
#   crontab.txt, home-php.tgz, home-htaccess/, manifest.txt
#   SHA256SUMS
# Depois copia a pasta para ~/Backups/universal-adesivos/ na máquina local e
# confere os checksums.
#
#   scripts/prod-backup.sh               # backup do projeto + banco
#   scripts/prod-backup.sh --cpanel      # idem + dispara o backup completo da conta cPanel
set -euo pipefail

HOST="${PROD_HOST:-universaladesivos.com.br}"
DOCROOT="${PROD_DOCROOT:-public_html}"
STAMP="$(date +%Y%m%d-%H%M)"
NAME="prod-$STAMP"
LOCAL_DIR="${LOCAL_BACKUP_DIR:-$HOME/Backups/universal-adesivos}"
CPANEL=0
[ "${1:-}" = "--cpanel" ] && CPANEL=1

echo "==> Backup remoto em ~/backups/$NAME"
ssh -o BatchMode=yes "$HOST" "DOCROOT='$DOCROOT' NAME='$NAME' CPANEL='$CPANEL' bash -s" <<'REMOTE'
set -euo pipefail
DEST=~/backups/"$NAME"
mkdir -p "$DEST"
chmod 700 ~/backups "$DEST"
cd ~/"$DOCROOT"

envval() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB="$(envval DB_DATABASE)"
CNF="$(mktemp)"
chmod 600 "$CNF"
trap 'rm -f "$CNF"' EXIT
printf '[client]\nuser=%s\npassword="%s"\nhost=%s\n' \
  "$(envval DB_USERNAME)" "$(envval DB_PASSWORD)" "$(envval DB_HOST)" > "$CNF"

echo "--> banco $DB"
mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers \
  --events --hex-blob --no-tablespaces "$DB" | gzip -9 > "$DEST/db-$DB.sql.gz"
gzip -t "$DEST/db-$DB.sql.gz"
zcat "$DEST/db-$DB.sql.gz" | tail -1 | grep -q 'Dump completed' || { echo "dump incompleto" >&2; exit 1; }

for t in $(mysql --defaults-extra-file="$CNF" -N -e 'SHOW TABLES' "$DB"); do
  printf '%s\t%s\n' "$t" "$(mysql --defaults-extra-file="$CNF" -N -e "SELECT COUNT(*) FROM \`$t\`" "$DB")"
done > "$DEST/db-rowcounts.txt"

echo "--> docroot ~/$DOCROOT (completo)"
tar czpf "$DEST/public_html.tgz" -C ~ "$DOCROOT"
tar tzf "$DEST/public_html.tgz" > /dev/null

echo "--> config fora do docroot"
crontab -l > "$DEST/crontab.txt" 2>/dev/null || echo "# crontab vazio" > "$DEST/crontab.txt"
[ -d ~/php ] && tar czpf "$DEST/home-php.tgz" -C ~ php
mkdir -p "$DEST/home-htaccess"
cp -p ~/.htaccess* "$DEST/home-htaccess/" 2>/dev/null || true
ls -la ~/"$DOCROOT" > "$DEST/manifest.txt"

(cd "$DEST" && find . -type f ! -name SHA256SUMS -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS)
du -sh "$DEST"/*

if [ "$CPANEL" = 1 ]; then
  echo "--> backup completo da conta cPanel (assíncrono; o .tar.gz aparece em ~ quando terminar)"
  uapi Backup fullbackup_to_homedir | grep -E 'status|pid|errors' || true
fi
REMOTE

echo "==> Copiando para $LOCAL_DIR/$NAME"
mkdir -p "$LOCAL_DIR"
scp -o BatchMode=yes -rp "$HOST:backups/$NAME" "$LOCAL_DIR/"
(cd "$LOCAL_DIR/$NAME" && shasum -a 256 -c SHA256SUMS)

echo
echo "Backup OK: servidor ~/backups/$NAME | local $LOCAL_DIR/$NAME"
