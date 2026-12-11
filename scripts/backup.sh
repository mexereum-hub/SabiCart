#!/usr/bin/env bash
#
# SabiCart backup: database dump + uploaded files + .env, timestamped and rotated.
#
# What is captured:
#   * MySQL dump of the whole database (orders, customers, digital entitlements)
#   * storage/app — private digital products, order-proof photos, public product images
#   * .env — required to decrypt stored secrets; store it encrypted or offline
#
# Database credentials are read from the app's .env (DB_HOST/PORT/DATABASE/USERNAME/PASSWORD).
#
# Usage (cron, nightly):
#   30 3 * * * APP_DIR=/home/USER/saas-php bash /home/USER/saas-php/scripts/backup.sh \
#       >> /home/USER/saas-php/storage/logs/backup.log 2>&1
#
# Environment overrides:
#   APP_DIR               Laravel app root                 (default: parent of this script)
#   BACKUP_DIR            Where backups are written         (default: ~/sabicart-backups)
#   KEEP_DAYS             Rotate backups older than N days  (default: 14)
#   BACKUP_GPG_RECIPIENT  If set, each artifact is GPG-encrypted to this key
#                         (strongly recommended — .env and customer data are inside)
#   MYSQLDUMP_BIN         mysqldump binary                 (default: mysqldump)

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${APP_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/sabicart-backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"
STAMP="$(date +%Y%m%d-%H%M%S)"
WORK="$BACKUP_DIR/$STAMP"

log() { echo "[$(date '+%F %T')] $*"; }

# Read a KEY=value from .env without sourcing it (values may contain spaces/symbols).
env_val() { grep -E "^$1=" "$APP_DIR/.env" 2>/dev/null | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }

command -v "$MYSQLDUMP_BIN" >/dev/null || { log "ERROR: $MYSQLDUMP_BIN not found"; exit 1; }
command -v tar >/dev/null || { log "ERROR: tar not found"; exit 1; }

DB_HOST="$(env_val DB_HOST)"; DB_PORT="$(env_val DB_PORT)"; DB_NAME="$(env_val DB_DATABASE)"
DB_USER="$(env_val DB_USERNAME)"; DB_PASS="$(env_val DB_PASSWORD)"
[ -n "$DB_NAME" ] || { log "ERROR: DB_DATABASE missing from $APP_DIR/.env"; exit 1; }

mkdir -p "$WORK"
log "Backup starting -> $WORK"

# --- 1. Database dump (consistent InnoDB snapshot, no table locks) ---
DUMP_ARGS=(--single-transaction --quick --default-character-set=utf8mb4)
[ -n "$DB_HOST" ] && DUMP_ARGS+=(-h "$DB_HOST")
[ -n "$DB_PORT" ] && DUMP_ARGS+=(-P "$DB_PORT")
[ -n "$DB_USER" ] && DUMP_ARGS+=(-u "$DB_USER")
if [ -n "$DB_PASS" ]; then DUMP_ARGS+=(-p"$DB_PASS"); fi
"$MYSQLDUMP_BIN" "${DUMP_ARGS[@]}" "$DB_NAME" | gzip > "$WORK/db.sql.gz"
[ -s "$WORK/db.sql.gz" ] || { log "ERROR: database dump is empty"; rm -rf "$WORK"; exit 1; }
log "Database dumped ($(du -h "$WORK/db.sql.gz" | cut -f1))."

# --- 2. Uploaded files (digital products, proofs, product images) ---
if [ -d "$APP_DIR/storage/app" ]; then
  tar -czf "$WORK/files.tar.gz" -C "$APP_DIR/storage/app" .
  log "Files archived ($(du -h "$WORK/files.tar.gz" | cut -f1))."
else
  log "WARN: $APP_DIR/storage/app missing — files backup skipped."
fi

# --- 3. .env + manifest ---
cp "$APP_DIR/.env" "$WORK/env.backup" 2>/dev/null || log "WARN: .env not copied."
{
  echo "SabiCart backup $STAMP"
  echo "app_dir=$APP_DIR"
  echo "git=$(git -C "$APP_DIR" rev-parse --short HEAD 2>/dev/null || echo unknown)"
  echo "db=$DB_NAME host=${DB_HOST:-localhost}"
  echo "created=$(date -Is)"
} > "$WORK/MANIFEST.txt"

# --- 4. Optional encryption ---
if [ -n "${BACKUP_GPG_RECIPIENT:-}" ]; then
  for f in "$WORK"/*; do
    gpg --batch --yes --trust-model always -r "$BACKUP_GPG_RECIPIENT" -o "$f.gpg" -e "$f" && rm -f "$f"
  done
  log "Artifacts encrypted to $BACKUP_GPG_RECIPIENT."
fi

# --- 5. Rotate ---
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} + 2>/dev/null || true

log "Backup complete: $(ls "$WORK" | tr '\n' ' ')"
