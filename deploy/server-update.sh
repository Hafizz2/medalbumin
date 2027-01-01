#!/usr/bin/env bash
# Runs ON the cPanel server. Brings https://medalbumin.com up to the latest pushed code.
#
#   bash ~/app/deploy/server-update.sh            normal update
#   bash ~/app/deploy/server-update.sh --no-pull  use the code already on disk (no git pull)
#   bash ~/app/deploy/server-update.sh --seed     also re-run the reference/category seeders (safe to repeat)
#
# Steps: back up the database → maintenance mode → git pull → composer → migrate → seeders →
# exam imports → app text → web root → caches → back online → health check.
# If any step fails the site comes back online and the backup path is printed.
#
# Paths can be changed with environment variables:
#   APP_DIR (default ~/app)   WEB_DIR (default ~/public_html)   BRANCH (default main)   PHP_BIN   COMPOSER_BIN
set -euo pipefail

# git pull may rewrite this very file while bash is still reading it, so run from a private copy.
if [[ -z "${MA_DEPLOY_COPY:-}" ]]; then
  copy="$(mktemp)"
  cp "${BASH_SOURCE[0]}" "$copy"
  MA_DEPLOY_COPY=1 exec bash "$copy" "$@"
fi

APP_DIR="${APP_DIR:-$HOME/app}"
WEB_DIR="${WEB_DIR:-$HOME/public_html}"
BRANCH="${BRANCH:-main}"
BACKEND="$APP_DIR/backend"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
SITE_URL="${SITE_URL:-https://medalbumin.com}"

PULL=1
SEED=0
for arg in "$@"; do
  case "$arg" in
    --no-pull) PULL=0 ;;
    --seed) SEED=1 ;;
    *) echo "Unknown option: $arg" >&2; exit 2 ;;
  esac
done

step() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!! %s\033[0m\n' "$*"; }

# ---- PHP 8.2+ (cPanel's default "php" can be older than the site's PHP) --------------------
# Prefers PHP 8.4 → 8.3 → 8.2: every locked package supports those (openspout, used by the admin
# Excel import, does not allow 8.5 yet). PHP_BIN always wins. A newer PHP is the last resort.
pick_php() {
  local p
  if [[ -n "${PHP_BIN:-}" ]]; then
    command -v "$PHP_BIN" >/dev/null 2>&1 && { echo "$PHP_BIN"; return 0; }
    echo "PHP_BIN=$PHP_BIN not found." >&2; return 1
  fi
  local candidates=(/opt/cpanel/ea-php84/root/usr/bin/php /usr/local/bin/ea-php84 ea-php84
                    /opt/cpanel/ea-php83/root/usr/bin/php /usr/local/bin/ea-php83 ea-php83
                    /opt/cpanel/ea-php82/root/usr/bin/php /usr/local/bin/ea-php82 ea-php82 php)
  for p in "${candidates[@]}"; do
    if command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID >= 80200 && PHP_VERSION_ID < 80500 ? 0 : 1);' 2>/dev/null; then
      echo "$p"; return 0
    fi
  done
  for p in php /opt/cpanel/ea-php85/root/usr/bin/php ea-php85; do
    if command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' 2>/dev/null; then
      echo "!! Only PHP $("$p" -r 'echo PHP_VERSION;') found; some packages may refuse it. Set PHP_BIN to PHP 8.4." >&2
      echo "$p"; return 0
    fi
  done
  return 1
}
PHP="$(pick_php)" || { echo "No PHP 8.2+ found. Set PHP_BIN=/path/to/php8.2 and rerun." >&2; exit 1; }

# cPanel's PHP often has allow_url_fopen off, which Composer needs to download packages.
COMPOSER_PHP=("$PHP" -d allow_url_fopen=On -d memory_limit=-1)
if [[ -n "${COMPOSER_BIN:-}" ]]; then
  COMPOSER=("${COMPOSER_PHP[@]}" "$COMPOSER_BIN")
elif command -v composer >/dev/null 2>&1; then
  COMPOSER=("${COMPOSER_PHP[@]}" "$(command -v composer)")
elif [[ -f "$HOME/composer.phar" ]]; then
  COMPOSER=("${COMPOSER_PHP[@]}" "$HOME/composer.phar")
elif [[ -f "$APP_DIR/composer.phar" ]]; then
  COMPOSER=("${COMPOSER_PHP[@]}" "$APP_DIR/composer.phar")
else
  echo "Composer not found. Install it once:" >&2
  echo "  cd ~ && curl -sS https://getcomposer.org/installer -o composer-setup.php && $PHP -d allow_url_fopen=On composer-setup.php && rm composer-setup.php" >&2
  exit 1
fi
artisan() { (cd "$BACKEND" && "$PHP" artisan "$@"); }

[[ -d "$APP_DIR/.git" ]] || { echo "No git checkout at $APP_DIR. See 'First deploy' in deploy/DEPLOY.md." >&2; exit 1; }
[[ -f "$BACKEND/.env" ]] || { echo "No $BACKEND/.env yet. See 'First deploy' in deploy/DEPLOY.md." >&2; exit 1; }
echo "PHP: $("$PHP" -r 'echo PHP_VERSION;') ($PHP)"

# ---- 1. Database backup -------------------------------------------------------------------
step "1/10 Backing up the database"
env_value() { { grep -E "^$1=" "$BACKEND/.env" || true; } | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
BACKUP=""
if command -v mysqldump >/dev/null 2>&1 && [[ "$(env_value DB_CONNECTION)" == "mysql" ]]; then
  BACKUP="$BACKUP_DIR/medalbumin-$(date +%Y%m%d-%H%M%S).sql.gz"
  CNF="$(mktemp)"
  chmod 600 "$CNF"
  printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" "$(h="$(env_value DB_HOST)"; echo "${h:-localhost}")" "$(p="$(env_value DB_PORT)"; echo "${p:-3306}")" > "$CNF"
  if mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --no-tablespaces "$(env_value DB_DATABASE)" | gzip > "$BACKUP"; then
    echo "Saved $BACKUP ($(du -h "$BACKUP" | cut -f1))"
  else
    rm -f "$BACKUP"; BACKUP=""
    warn "Backup failed. Stopping: nothing has been changed."; rm -f "$CNF"; exit 1
  fi
  rm -f "$CNF"
  # Keep the 10 most recent backups.
  ls -1t "$BACKUP_DIR"/medalbumin-*.sql.gz 2>/dev/null | tail -n +11 | xargs -r rm -f
else
  warn "mysqldump not available or DB is not MySQL; skipping the backup."
fi

# ---- 2. Maintenance mode (and always come back online) ------------------------------------
step "2/10 Maintenance mode on"
artisan down --retry=30 --refresh=15 || true
finish() {
  local code=$?
  artisan up >/dev/null 2>&1 || true
  if [[ $code -ne 0 ]]; then
    warn "Deploy FAILED (exit $code). The site is back online on whatever step it reached."
    [[ -n "$BACKUP" ]] && warn "Database backup from before this deploy: $BACKUP"
    warn "To restore it:  gunzip < $BACKUP | mysql -u <user> -p <database>"
  fi
}
trap finish EXIT

# ---- 3. Code -------------------------------------------------------------------------------
if [[ $PULL -eq 1 ]]; then
  step "3/10 Pulling $BRANCH"
  git -C "$APP_DIR" fetch --prune origin
  git -C "$APP_DIR" checkout "$BRANCH"
  git -C "$APP_DIR" merge --ff-only "origin/$BRANCH"
else
  step "3/10 Using the code on disk (--no-pull)"
fi
git -C "$APP_DIR" log -1 --format='Now at %h · %s (%cr)'

# ---- 4. PHP packages -----------------------------------------------------------------------
step "4/10 Composer (production packages)"
(cd "$BACKEND" && "${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress)

# ---- 5. Database ---------------------------------------------------------------------------
step "5/10 Database migrations"
artisan migrate --force

step "6/10 Seeders"
# Categories (resident departments, Grade 9–12 subjects): firstOrCreate, safe on every deploy.
artisan db:seed --class=AudienceSeeder --force
if [[ $SEED -eq 1 ]]; then
  artisan db:seed --class=ReferenceDataSeeder --force
fi

# ---- 6. Content ------------------------------------------------------------------------------
step "7/10 Past exam imports (database/content/exams/exams.json)"
# The files themselves are not in git: deploy.sh uploads them to ~/question-files (or upload that
# folder by hand in cPanel, keeping its departments/ and ngat/ subfolders).
if [[ -d "$HOME/question-files" ]]; then
  cp -R "$HOME/question-files/." "$BACKEND/database/content/exams/"
else
  warn "No ~/question-files folder: only questions already in the bank are available."
fi
# Questions already in the bank are skipped, so only new files add anything.
artisan medalbumin:import-exams || warn "Some exam files did not import; see the messages above."
# Question / note / flashcard library (database/content/library/*.json); only new items are added.
artisan medalbumin:import-content || warn "Some library content did not import; see the messages above."

step "8/10 App interface text (English)"
if [[ -f "$APP_DIR/mobile/src/i18n/en.json" ]]; then
  artisan medalbumin:ui-import en "$APP_DIR/mobile/src/i18n/en.json" --prune
else
  warn "mobile/src/i18n/en.json not in the checkout; skipping."
fi

# ---- 7. Web root -------------------------------------------------------------------------------
step "9/10 Web root ($WEB_DIR)"
mkdir -p "$WEB_DIR"
rm -rf "$WEB_DIR/build"                       # old hashed CSS/JS
# /app is the web app (a Laravel route). A real folder with that name in the web root makes
# LiteSpeed answer 403 instead, so move any such folder aside (kept in the backups folder).
if [[ -d "$WEB_DIR/app" && ! -L "$WEB_DIR/app" ]]; then
  stray="$BACKUP_DIR/public_html-app-$(date +%Y%m%d-%H%M%S)"
  mv "$WEB_DIR/app" "$stray"
  warn "Moved the folder $WEB_DIR/app to $stray (it blocked https://medalbumin.com/app)."
fi
cp -a "$BACKEND/public/." "$WEB_DIR/"
rm -rf "$WEB_DIR/storage"
ln -sfn "$BACKEND/storage/app/public" "$WEB_DIR/storage"
# index.php must load Laravel from the checkout, not from ../
sed -i "s|__DIR__.'/../|'$BACKEND/'.'|g" "$WEB_DIR/index.php"
grep -q "$BACKEND/" "$WEB_DIR/index.php" || { echo "index.php was not rewritten" >&2; exit 1; }

# ---- 8. Caches -------------------------------------------------------------------------------
step "10/10 Caches"
artisan optimize:clear >/dev/null
artisan config:cache
artisan route:cache
artisan view:cache
artisan event:cache
artisan queue:restart >/dev/null 2>&1 || true

artisan up
trap - EXIT

# ---- Health check ------------------------------------------------------------------------------
printf '\n'
check() {
  local path="$1" code
  code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$SITE_URL$path" || echo 000)"
  if [[ "$code" == "200" ]]; then echo "  ok   $code  $path"; else warn "  FAIL $code  $path"; FAILED=1; fi
}
FAILED=0
if command -v curl >/dev/null 2>&1; then
  echo "Health check:"
  for p in /api/v1/config /api/v1/announcements / /privacy /terms /delete-account /app/login; do check "$p"; done
fi
[[ -n "$BACKUP" ]] && echo "Backup from before this deploy: $BACKUP"
if [[ $FAILED -eq 1 ]]; then
  warn "Deployed, but some pages did not answer 200. Check storage/logs/laravel.log."
  exit 1
fi
printf '\n\033[1;32mDeploy finished — %s\033[0m\n' "$SITE_URL"
