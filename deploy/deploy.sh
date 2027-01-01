#!/usr/bin/env bash
# Deploy MedAlbumin to https://medalbumin.com from this computer (Git Bash on Windows works).
#
#   bash deploy/deploy.sh                 checks → push main → update the server
#   bash deploy/deploy.sh --skip-tests    skip the backend test suite
#   bash deploy/deploy.sh --seed          also re-run ReferenceDataSeeder on the server
#   bash deploy/deploy.sh --server-only   don't check or push; just run the server update
#
# What happens:
#   here:   clean working tree on main · backend tests · mobile typecheck · Vite build is committed · git push
#   server: database backup · maintenance mode · git pull · composer · migrate · seeders ·
#           past-exam imports · app text · web root · caches · health check (deploy/server-update.sh)
#
# Needs deploy/deploy.config.sh (copy deploy.config.example.sh). No SSH from here? Run the server half
# yourself in cPanel → Terminal:  bash ~/app/deploy/server-update.sh
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(dirname "$HERE")"
BACKEND="$ROOT/backend"
MOBILE="$ROOT/mobile"

TESTS=1
SERVER_ONLY=0
REMOTE_ARGS=()
for arg in "$@"; do
  case "$arg" in
    --skip-tests) TESTS=0 ;;
    --seed) REMOTE_ARGS+=(--seed) ;;
    --server-only) SERVER_ONLY=1 ;;
    -h|--help) sed -n '2,16p' "$0"; exit 0 ;;
    *) echo "Unknown option: $arg (see --help)" >&2; exit 2 ;;
  esac
done

step() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
fail() { printf '\033[1;31m✗ %s\033[0m\n' "$*" >&2; exit 1; }

CONFIG="$HERE/deploy.config.sh"
[[ -f "$CONFIG" ]] || fail "Missing deploy/deploy.config.sh. Copy deploy.config.example.sh to deploy.config.sh and fill in the SSH details."
# shellcheck source=deploy.config.example.sh
source "$CONFIG"
BRANCH="${BRANCH:-main}"
REMOTE_REPO="${REMOTE_REPO:-app}"
REMOTE_WEB="${REMOTE_WEB:-public_html}"
SSH_OPTS=(-p "${SSH_PORT:-22}" -o StrictHostKeyChecking=accept-new)
[[ -n "${SSH_KEY:-}" ]] && SSH_OPTS+=(-i "$SSH_KEY")
REMOTE="$SSH_USER@$SSH_HOST"

if [[ $SERVER_ONLY -eq 0 ]]; then
  cd "$ROOT"
  step "1/5 Git: on $BRANCH with nothing uncommitted"
  [[ "$(git rev-parse --abbrev-ref HEAD)" == "$BRANCH" ]] || fail "You're on $(git rev-parse --abbrev-ref HEAD). Switch to $BRANCH (or merge into it) first."
  [[ -z "$(git status --porcelain)" ]] || { git status --short | head -20; fail "Uncommitted changes. Commit them first — the server only gets what is pushed."; }

  step "2/5 Vite assets are built and committed"
  (cd "$BACKEND" && npm run build --silent >/dev/null)
  [[ -z "$(git status --porcelain backend/public/build)" ]] || fail "The build changed backend/public/build. Commit the rebuilt assets, then run deploy again."

  if [[ $TESTS -eq 1 ]]; then
    step "3/5 Backend tests"
    (cd "$BACKEND" && php artisan test) || fail "Tests failed. Fix them (or use --skip-tests if you really must)."
    step "    Mobile typecheck"
    (cd "$MOBILE" && npx tsc --noEmit) || fail "TypeScript errors in mobile/."
  else
    step "3/5 Tests skipped (--skip-tests)"
  fi

  step "4/5 Pushing $BRANCH"
  git push origin "$BRANCH"
else
  step "Skipping local checks and push (--server-only)"
fi

step "    Uploading question files"
# Question files are kept out of git (they are paid content). They go to ~/question-files on the
# server, outside the checkout, and server-update.sh copies them in before importing.
EXAMS_DIR="$BACKEND/database/content/exams"
if compgen -G "$EXAMS_DIR/*.docx" >/dev/null || compgen -G "$EXAMS_DIR/*.txt" >/dev/null; then
  tar -C "$EXAMS_DIR" --exclude=exams.json -cf - . | ssh "${SSH_OPTS[@]}" "$REMOTE" "mkdir -p \"\$HOME/question-files\" && tar -C \"\$HOME/question-files\" -xf -" \
    || fail "Could not upload the question files."
else
  echo "    No question files in $EXAMS_DIR; the server keeps the ones it has."
fi

step "5/5 Updating the server ($REMOTE)"
ssh "${SSH_OPTS[@]}" "$REMOTE" \
  "APP_DIR=\"\$HOME/$REMOTE_REPO\" WEB_DIR=\"\$HOME/$REMOTE_WEB\" BRANCH=$BRANCH bash \"\$HOME/$REMOTE_REPO/deploy/server-update.sh\" ${REMOTE_ARGS[*]:-}"
