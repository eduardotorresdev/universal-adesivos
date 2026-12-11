#!/usr/bin/env bash
# Stop and remove the Docker stack and this workspace's database volume.
set -euo pipefail

cd "$(dirname "$0")/.."

# The api/ stack is the single Compose project for this worktree (ua-<hash>). Tear it
# down by the same project name setup.sh persisted in .env, or it leaks containers/ports
# across sessions (the stale-stack trap). -v drops the DB volume; --rmi local also removes
# the image this worktree built (api/docker/apache), so teardown doesn't pile up images.
PROJECT="$(grep -E '^COMPOSE_PROJECT_NAME=' .env 2>/dev/null | tail -1 | cut -d= -f2)"
if [ -n "$PROJECT" ]; then
  docker compose -p "$PROJECT" --project-directory api -f api/docker-compose.yml \
    down -v --rmi local --remove-orphans || true
else
  echo "COMPOSE_PROJECT_NAME ausente em .env — nada a derrubar (rode setup.sh primeiro?)." >&2
fi
