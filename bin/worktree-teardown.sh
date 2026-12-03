#!/usr/bin/env bash
# Stop and remove the Docker test stack of this worktree.
# Called by bin/worktree-done.sh before the worktree is removed; exits non-zero
# when Compose cannot stop the stack, so the worktree is kept.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

# Compose reads only the files listed in COMPOSE_ENV_FILES: the committed .env
# (container ports) first, then .env.worktree (host ports, project name).
env_files=()
for f in .env .env.worktree; do
  if [[ -f "$f" ]]; then
    set -a
    # shellcheck disable=SC1090
    . "./$f"
    set +a
    env_files+=("$PWD/$f")
  fi
done
if [[ ${#env_files[@]} -gt 0 ]]; then
  COMPOSE_ENV_FILES="$(IFS=,; echo "${env_files[*]}")"
  export COMPOSE_ENV_FILES
else
  unset COMPOSE_ENV_FILES
fi

if [[ -z "${COMPOSE_PROJECT_NAME:-}" ]]; then
  echo "COMPOSE_PROJECT_NAME is empty (no .env.worktree); refusing to stop the stacks of another checkout." >&2
  exit 1
fi

echo "docker compose down: ."
if ! docker compose down -v --remove-orphans; then
  echo "docker compose down failed for project $COMPOSE_PROJECT_NAME; the stack may still be running." >&2
  exit 1
fi
