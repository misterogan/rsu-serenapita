#!/usr/bin/env bash
# Auto-deploy RSU Serenapita (dijalankan cron tiap 2 menit).
# Seluruh logika ada di main() dan dipanggil di baris terakhir, agar bash
# mem-parse seluruh file sebelum jalan: aman saat script ini ikut ter-update oleh git pull.
set -euo pipefail

main() {
  export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:${PATH:-}"

  local APP_DIR="${APP_DIR:-/home/rs-serenapita/rsu-serenapita}"
  local BRANCH="main"
  local LOG_FILE="${HOME}/deploy.log"
  local BACKUP_DIR="${HOME}/backups"
  local LOCK_FILE="/tmp/rsu-serenapita-deploy.lock"
  local LOG_MAX_BYTES=$((5 * 1024 * 1024))

  # Satu instance saja.
  exec 9>"$LOCK_FILE"
  flock -n 9 || exit 0

  cd "$APP_DIR"

  log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*" >>"$LOG_FILE"; }
  # Jalankan satu langkah: log nama step + hasil; output perintah hanya dicatat bila gagal.
  step() {
    local name="$1"; shift
    local out rc=0
    out="$("$@" 2>&1)" || rc=$?
    if (( rc == 0 )); then
      log "  OK   $name"
    else
      log "  FAIL $name (exit $rc)"
      printf '%s\n' "$out" | tail -n 30 | sed 's/^/      /' >>"$LOG_FILE"
    fi
    return $rc
  }
  env_get() { grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | sed -e 's/^["'\'']//' -e 's/["'\'']$//'; }

  # Potong log bila > 5MB (simpan 2000 baris terakhir).
  if [[ -f "$LOG_FILE" ]] && (( $(stat -c %s "$LOG_FILE") > LOG_MAX_BYTES )); then
    tail -n 2000 "$LOG_FILE" >"$LOG_FILE.tmp" && mv "$LOG_FILE.tmp" "$LOG_FILE"
  fi

  git fetch --quiet origin "$BRANCH"
  local OLD NEW
  OLD="$(git rev-parse HEAD)"
  NEW="$(git rev-parse "origin/$BRANCH")"
  [[ "$OLD" == "$NEW" ]] && exit 0

  if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    log "ABORT: working tree dirty, deploy ${OLD:0:7}→${NEW:0:7} dibatalkan"
    exit 1
  fi

  log "DEPLOY START ${OLD:0:7}→${NEW:0:7}"

  local NEW_MIGRATIONS
  NEW_MIGRATIONS="$(git diff --name-only --diff-filter=A "$OLD" "$NEW" -- database/migrations || true)"

  if ! step "git pull" git pull --quiet --ff-only origin "$BRANCH"; then
    log "DEPLOY FAILED ${NEW:0:7}: git pull --ff-only gagal"
    exit 1
  fi

  # Backup DB bila ada migration baru.
  if [[ -n "$NEW_MIGRATIONS" ]]; then
    mkdir -p "$BACKUP_DIR"
    local DB_NAME DB_USER DB_PASS DUMP
    DB_NAME="$(env_get DB_DATABASE)"
    DB_USER="$(env_get DB_USERNAME)"
    DB_PASS="$(env_get DB_PASSWORD)"
    DUMP="$BACKUP_DIR/db-$(date '+%Y%m%d-%H%M%S').sql.gz"
    log "Migration baru terdeteksi, backup DB → $DUMP"
    if ! docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
        mysqldump -u"$DB_USER" --single-transaction --quick --no-tablespaces --routines "$DB_NAME" \
        | gzip >"$DUMP"; then
      rm -f "$DUMP"
      log "DEPLOY FAILED ${NEW:0:7}: backup DB gagal, migrate tidak dijalankan"
      exit 1
    fi
    ls -1t "$BACKUP_DIR"/db-*.sql.gz 2>/dev/null | tail -n +8 | xargs -r rm -f
  fi

  fail() { log "DEPLOY FAILED ${NEW:0:7}: $1"; exit 1; }
  step "docker compose build" docker compose build --progress=quiet || fail "build"
  step "docker compose up -d" docker compose up -d --remove-orphans || fail "up"
  local ART
  for ART in "migrate --force" optimize:clear config:cache route:cache view:cache; do
    # shellcheck disable=SC2086
    step "artisan $ART" docker compose exec -T app php artisan $ART || fail "artisan $ART"
  done

  # Health check nginx lokal.
  local PORT CODE i
  PORT="$(env_get APP_PORT || true)"; PORT="${PORT:-8300}"
  for i in 1 2 3 4 5; do
    CODE="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1:${PORT}/" || true)"
    if [[ "$CODE" == "200" ]]; then
      log "DEPLOY OK ${OLD:0:7}→${NEW:0:7} (health 200)"
      exit 0
    fi
    sleep 5
  done

  log "DEPLOY FAILED ${NEW:0:7} (health check HTTP ${CODE:-000})"
  exit 1
}

main "$@"
