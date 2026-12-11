#!/usr/bin/env bash
# Regera database/seed/baseline.sql: schema atual (migrate do zero) + dados 100% fictícios
# (php artisan seed:ficticio). Rode com o stack da worktree de pé (setup.sh/run.sh).
# Rode de novo sempre que uma migration mudar o schema, e commite o baseline.
set -euo pipefail
cd "$(dirname "$0")/.."

PROJECT="$(grep '^COMPOSE_PROJECT_NAME=' .env | cut -d= -f2)"
dc() { docker compose -p "$PROJECT" --project-directory api -f api/docker-compose.yml "$@"; }
SCRATCH=ua_seed_gen

dc exec -T db mysql -uroot -pmysql -e "DROP DATABASE IF EXISTS $SCRATCH; CREATE DATABASE $SCRATCH CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
trap 'dc exec -T db mysql -uroot -pmysql -e "DROP DATABASE IF EXISTS $SCRATCH"' EXIT
art() { dc exec -T -e DB_DATABASE=$SCRATCH -e DB_USERNAME=root -e DB_PASSWORD=mysql app php artisan "$@"; }

art migrate --force
art seed:ficticio
dc exec -T db mysqldump -uroot -pmysql --no-tablespaces --complete-insert --skip-extended-insert $SCRATCH > database/seed/baseline.sql
echo "OK: database/seed/baseline.sql ($(wc -c < database/seed/baseline.sql) bytes)"
