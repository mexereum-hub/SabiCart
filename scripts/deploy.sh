#!/usr/bin/env bash
#
# SabiCart auto-deploy: pull the latest code from GitHub and update the server.
#
# Safe by design:
#   * only fast-forwards (never merges, rebases or hard-resets the working tree)
#   * refuses to deploy if tracked files have local edits (hotfixes are protected)
#   * ignores untracked runtime files (uploads, storage/framework/installed, logs)
#   * runs one deploy at a time (lock file) so overlapping cron runs cannot collide
#   * only installs Composer deps when composer.lock changed, and only if Composer exists
#
# The server checkout MUST be a git clone of https://github.com/mexereum-hub/SabiCart.git
# on branch master. See PRODUCTION.md ("M. Automatic deploy from GitHub") for setup.
#
# Usage (cron, every 5 minutes):
#   */5 * * * * APP_DIR=/home/USER/saas-php BRANCH=master \
#       bash /home/USER/saas-php/scripts/deploy.sh >> /home/USER/saas-php/storage/logs/deploy.log 2>&1
#
# Environment overrides:
#   APP_DIR       Path to the Laravel app root            (default: parent of this script)
#   BRANCH        Git branch to deploy                    (default: master)
#   REMOTE        Git remote name                         (default: origin)
#   PHP_BIN       PHP CLI binary used for artisan         (default: php)
#   COMPOSER_BIN  Composer binary                         (default: composer)
#   FORCE=1       Deploy even if tracked files are dirty  (default: refuse)

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${APP_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"
BRANCH="${BRANCH:-master}"
REMOTE="${REMOTE:-origin}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
FORCE="${FORCE:-0}"

log()  { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
die()  { log "ERROR: $*"; exit 1; }

cd "$APP_DIR" || die "cannot cd to APP_DIR=$APP_DIR"
[ -d .git ] || die "$APP_DIR is not a git repository (the server must be a git clone)"
command -v git >/dev/null 2>&1 || die "git binary not found"
if ! command -v "$PHP_BIN" >/dev/null 2>&1 && [ ! -x "$PHP_BIN" ]; then
  die "PHP CLI not found: $PHP_BIN (set PHP_BIN to your 8.4+ binary)"
fi

# git on shared hosting can trip over 'dubious ownership' when cron runs as another
# user than the file owner; scope the safe.directory exception to this repo only.
git_() { git -c safe.directory="$APP_DIR" "$@"; }

# --- One deploy at a time -----------------------------------------------------
LOCK_DIR="$APP_DIR/storage/logs"
mkdir -p "$LOCK_DIR" 2>/dev/null || true
LOCK_FILE="$LOCK_DIR/deploy.lock"
if command -v flock >/dev/null 2>&1; then
  exec 9>"$LOCK_FILE"
  if ! flock -n 9; then log "another deploy is already running; exiting"; exit 0; fi
else
  if ! mkdir "$LOCK_FILE.d" 2>/dev/null; then
    log "another deploy is already running; exiting"; exit 0
  fi
  trap 'rmdir "$LOCK_FILE.d" 2>/dev/null || true' EXIT
fi

# --- Fetch and compare --------------------------------------------------------
log "fetching $REMOTE/$BRANCH"
git_ fetch --quiet --prune "$REMOTE" "$BRANCH" \
  || die "git fetch failed (check the deploy key / access token and network)"

LOCAL="$(git_ rev-parse HEAD)"
TARGET="$(git_ rev-parse "$REMOTE/$BRANCH")"

if [ "$LOCAL" = "$TARGET" ]; then
  log "already up to date ($LOCAL)"
  exit 0
fi

# Runtime-managed .gitignore files under storage/ and bootstrap/cache get dirty
# on shared hosting (chmod -R below flips modes, hosts normalize line endings).
# They are never real hotfixes — restore them and ignore file-mode noise so they
# cannot block deploys.
git_ config core.fileMode false 2>/dev/null || true
git_ checkout -- \
  bootstrap/cache/.gitignore \
  storage/app/.gitignore \
  storage/app/private/.gitignore \
  storage/app/public/.gitignore \
  storage/framework/.gitignore \
  storage/framework/cache/.gitignore \
  storage/framework/cache/data/.gitignore \
  storage/framework/sessions/.gitignore \
  storage/framework/views/.gitignore \
  storage/logs/.gitignore 2>/dev/null || true

# Protect local hotfixes: only tracked modifications block a deploy. Untracked
# runtime files (storage/framework/installed, logs, uploads, vendor) are ignored.
if [ "$FORCE" != "1" ]; then
  DIRTY="$(git_ status --porcelain --untracked-files=no)"
  if [ -n "$DIRTY" ]; then
    log "refusing to deploy because these tracked files have local changes:"
    while IFS= read -r line; do [ -n "$line" ] && log "    $line"; done <<< "$DIRTY"
    log "handle each file, then let the next run continue:"
    log "  keep a hotfix   -> git commit -am 'server hotfix' && git push   (or: git stash)"
    log "  discard change  -> git checkout -- <file>"
    log "  runtime marker  -> git checkout -- storage/framework/installed   (safe, it is only a timestamp)"
    log "  overwrite now   -> re-run with FORCE=1"
    die "deploy aborted to protect local edits"
  fi
fi

log "deploying $LOCAL -> $TARGET"
if ! MERGE_OUT="$(git_ merge --ff-only "$TARGET" 2>&1)"; then
  log "$MERGE_OUT"
  if printf '%s' "$MERGE_OUT" | grep -qiE 'local changes|would be overwritten'; then
    die "merge blocked: the files above have local edits that this deploy would overwrite. Run 'git checkout -- <file>' to discard each one (or 'git stash' to keep it), then re-run. FORCE=1 does not override this."
  fi
  die "fast-forward merge failed; resolve manually on the server ('git status', then 'git log --oneline HEAD..$REMOTE/$BRANCH')"
fi

# Warn when the environment contract changed, since .env is not tracked.
if ! git_ diff --quiet "$LOCAL" "$TARGET" -- .env.example; then
  log "WARNING: .env.example changed; review it and update .env if new keys were added"
fi

# --- Composer dependencies ----------------------------------------------------
if [ -f vendor/autoload.php ]; then
  if ! git_ diff --quiet "$LOCAL" "$TARGET" -- composer.lock; then
    if command -v "$COMPOSER_BIN" >/dev/null 2>&1; then
      log "composer.lock changed; running composer install"
      "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction \
        || die "composer install failed"
    else
      log "WARNING: composer.lock changed but Composer is unavailable; upload vendor/ manually"
    fi
  fi
elif command -v "$COMPOSER_BIN" >/dev/null 2>&1; then
  log "vendor/ missing; running composer install"
  "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction \
    || die "composer install failed"
else
  log "WARNING: vendor/autoload.php is missing and Composer is unavailable; upload vendor/ manually"
fi

# --- Storage directories and permissions -------------------------------------
# Missing storage/framework subdirectories or wrong permissions cause 500s on
# session write, view compile, and cache operations. Create them explicitly.
log "ensuring storage directories exist"
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/framework/testing storage/logs bootstrap/cache
chmod -R 755 storage bootstrap/cache 2>/dev/null \
  || log "WARNING: could not set storage permissions — fix manually (chmod 755 storage bootstrap/cache)"

# --- Migrations, caches and storage link -------------------------------------
if [ -f vendor/autoload.php ]; then
  log "running database migrations"
  "$PHP_BIN" artisan migrate --force \
    || die "migrations failed; fix the database, then re-run this script"

  # Stale compiled views/routes/config after a deploy are a common cause of
  # 500 errors. Clear them explicitly and treat failure as actionable.
  log "clearing compiled caches"
  if ! "$PHP_BIN" artisan optimize:clear >/dev/null 2>&1; then
    log "WARNING: optimize:clear failed — stale caches may cause 500 errors; run 'php artisan optimize:clear' manually"
  fi

  if [ ! -e public/storage ]; then
    log "creating public storage link"
    "$PHP_BIN" artisan storage:link >/dev/null 2>&1 \
      || log "WARNING: storage:link failed (non-fatal)"
  fi
else
  log "WARNING: skipping artisan (vendor/autoload.php missing)"
fi

log "deployed $TARGET successfully"
