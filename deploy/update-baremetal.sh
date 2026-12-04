#!/usr/bin/env bash
set -euo pipefail

# ──────────────────────────────────────────────────────────
# Buggie — Update an install that runs without Docker
# (PHP-FPM behind nginx/Caddy/Apache, queue worker under supervisor or systemd,
#  scheduler from cron). Run as root from the repository root:
#
#     bash deploy/update-baremetal.sh            # update to the latest main
#     bash deploy/update-baremetal.sh --force    # rebuild even if already up to date
#
# Everything that touches the checkout runs as the user who owns it, so nothing ends
# up owned by root. Docker installs use deploy/deploy.sh instead.
#
# Settings, all optional — the defaults are worked out from the server:
#   BUGGIE_REMOTE        git remote to update from         (origin)
#   BUGGIE_BRANCH        branch to update to               (main)
#   BUGGIE_USER          user that owns the checkout       (owner of artisan)
#   BUGGIE_PHP           PHP binary                        (php)
#   BUGGIE_FPM_SERVICE   systemd unit to reload            (the running php*-fpm)
#   BUGGIE_WORKERS       supervisor programs to restart    (programs named *buggie*)
#   BUGGIE_BACKUP_DIR    where database dumps go           (/root/backups)
#   BUGGIE_SKIP_BACKUP   set to 1 to skip the dump — only if you have one already
# ──────────────────────────────────────────────────────────

REMOTE="${BUGGIE_REMOTE:-origin}"
BRANCH="${BUGGIE_BRANCH:-main}"
FORCE=0
for arg in "$@"; do
    [[ "$arg" == "--force" ]] && FORCE=1
done

APP_DIR="${BUGGIE_APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"

# ── 0. Run from a copy ──
# The update rewrites this very file. Bash reads a script as it goes, so replacing it
# mid-run resumes at a byte offset in the middle of some other command. Same trick as
# deploy.sh: copy ourselves to /tmp and re-exec.
if [[ "${BUGGIE_UPDATE_REEXEC:-}" != "1" ]]; then
    RUNNER="$(mktemp /tmp/buggie-update.XXXXXX.sh)"
    cp "${BASH_SOURCE[0]}" "$RUNNER"
    export BUGGIE_UPDATE_REEXEC=1 BUGGIE_APP_DIR="$APP_DIR"
    exec bash "$RUNNER" "$@"
fi

cd "$APP_DIR"

APP_USER="${BUGGIE_USER:-$(stat -c '%U' artisan)}"
PHP="${BUGGIE_PHP:-php}"
BACKUP_DIR="${BUGGIE_BACKUP_DIR:-/root/backups}"

die() { echo "✋ $*" >&2; exit 1; }
step() { echo ""; echo "── $* ──"; }

# Run as the owner of the checkout. -H so composer and npm use that user's home for
# their caches, not root's.
as_app() { sudo -u "$APP_USER" -H "$@"; }
artisan() { as_app "$PHP" artisan "$@"; }

# ── 1. Preflight ──
[[ $EUID -eq 0 ]] || die "Run as root: it restarts the worker and reloads PHP-FPM."
[[ -f .env ]] || die "No .env in $APP_DIR."
grep -q '^APP_KEY=base64:' .env || die "APP_KEY is not set in .env."
for cmd in git composer npm sudo "$PHP"; do
    command -v "$cmd" >/dev/null || die "'$cmd' not found. Set BUGGIE_PHP if PHP has a versioned name (php8.4)."
done
id "$APP_USER" >/dev/null 2>&1 || die "User '$APP_USER' does not exist. Set BUGGIE_USER."

# Anything in the checkout not owned by its user — usually from one `npm run build` or
# `composer install` run as root — makes the build fail halfway, after maintenance
# mode is on. Found here instead, before anything has changed.
NOT_OWNED="$(find . -path ./node_modules -prune -o -path ./vendor -prune -o ! -user "$APP_USER" -print | head -5)"
if [[ -n "$NOT_OWNED" ]]; then
    echo "$NOT_OWNED"
    die "Files above (and maybe more) are not owned by $APP_USER, so the build cannot replace them. Fix with:  chown -R $APP_USER: $APP_DIR"
fi

# A local edit to a tracked file would be thrown away by the reset below. That is
# right for a server — it is a deployment, not somewhere to work — but say so first.
if [[ -n "$(as_app git status --porcelain --untracked-files=no)" ]]; then
    as_app git status --short --untracked-files=no
    die "Files above are changed on this server and the update would discard them. Commit them somewhere or 'git checkout -- .', then re-run."
fi

as_app git fetch --quiet "$REMOTE" "$BRANCH"
OLD="$(as_app git rev-parse --short HEAD)"
NEW="$(as_app git rev-parse --short "$REMOTE/$BRANCH")"

if [[ "$OLD" == "$NEW" && "$FORCE" == "0" ]]; then
    echo "Already on $NEW ($REMOTE/$BRANCH). Nothing to do; --force rebuilds anyway."
    exit 0
fi

echo "Updating $OLD → $NEW from $REMOTE/$BRANCH:"
as_app git log --oneline --no-decorate "$OLD..$NEW" | head -30

# ── 2. Backup ──
# Before anything changes, so a migration that goes wrong has something to go back to.
if [[ "${BUGGIE_SKIP_BACKUP:-0}" != "1" ]]; then
    step "Database backup"
    env_value() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'"'"'(.*)'"'"'$/\1/'; }
    [[ "$(env_value DB_CONNECTION)" == "pgsql" ]] || die "DB_CONNECTION is not pgsql; take your own backup and re-run with BUGGIE_SKIP_BACKUP=1."
    command -v pg_dump >/dev/null || die "pg_dump not found (apt install postgresql-client)."

    mkdir -p "$BACKUP_DIR"
    chmod 700 "$BACKUP_DIR"
    DUMP="$BACKUP_DIR/buggie-$(date +%F-%H%M)-$OLD.sql.gz"
    PGPASSWORD="$(env_value DB_PASSWORD)" pg_dump \
        -h "$(env_value DB_HOST)" -p "$(env_value DB_PORT)" \
        -U "$(env_value DB_USERNAME)" "$(env_value DB_DATABASE)" | gzip > "$DUMP"
    # pipefail catches pg_dump failing outright; this catches it writing nothing.
    [[ "$(stat -c %s "$DUMP")" -gt 1024 ]] || die "Backup $DUMP is suspiciously small. Not continuing."
    echo "Saved $DUMP ($(du -h "$DUMP" | cut -f1))"
    find "$BACKUP_DIR" -name 'buggie-*.sql.gz' -mtime +14 -delete
fi

# ── Failure handling ──
# Maintenance mode is lifted only on success: a half-built app (assets wiped by a
# failed build, vendor out of step with the code) serves 500s on every page, and the
# maintenance page is always the better failure.
UPDATE_OK=0
finish() {
    if [[ "$UPDATE_OK" == "1" ]]; then
        artisan up || true
        echo ""
        echo "✅ Updated $OLD → $NEW."
    else
        echo ""
        echo "❌ Update FAILED — left in maintenance mode on purpose."
        echo "   Fix the error above and re-run, or go back to $OLD:"
        echo "     sudo -u $APP_USER -H git reset --hard $OLD"
        echo "     then re-run with --force (and restore ${DUMP:-the backup} if migrations ran)."
        echo "   To lift maintenance by hand:  sudo -u $APP_USER $PHP artisan up"
    fi
    rm -f /tmp/buggie-update.*.sh
}
trap finish EXIT

step "Maintenance mode"
artisan down --retry=60

# ── 3. Code ──
step "Code"
# Reset rather than pull: no merge prompts, no conflicts mid-update.
as_app git reset --hard "$REMOTE/$BRANCH"

# ── 4. Dependencies and assets ──
step "Composer"
as_app "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction

step "Assets"
as_app npm ci --no-audit --no-fund
as_app npm run build

# ── 5. Database ──
step "Migrations"
artisan migrate --force

# ── 6. Caches ──
step "Caches"
artisan optimize:clear
artisan optimize
artisan storage:link >/dev/null 2>&1 || true

# ── 7. Processes ──
# Workers hold the old code in memory until they restart. The scheduler needs nothing:
# cron starts a fresh PHP every minute.
step "Processes"
WORKERS="${BUGGIE_WORKERS:-}"
if [[ -z "$WORKERS" ]] && command -v supervisorctl >/dev/null; then
    WORKERS="$(supervisorctl status 2>/dev/null | awk '{print $1}' | grep -i buggie | tr '\n' ' ' || true)"
fi
if [[ -n "$WORKERS" ]]; then
    # shellcheck disable=SC2086 # one word per program
    supervisorctl restart $WORKERS
else
    # No supervisor programs found: ask whatever is running to restart itself. Both
    # are safe when nothing is listening.
    echo "No supervisor programs named *buggie* — signalling workers instead."
    artisan queue:restart
    artisan horizon:terminate || true
fi

FPM="${BUGGIE_FPM_SERVICE:-$(systemctl list-units --type=service --state=running --no-legend 'php*-fpm.service' 2>/dev/null | awk '{print $1}' | head -1)}"
if [[ -n "$FPM" ]]; then
    # Reload, not restart: in-flight requests finish, and OPcache drops the old code.
    systemctl reload "$FPM"
    echo "Reloaded $FPM"
else
    echo "⚠️  No running php*-fpm service found. Reload PHP yourself so OPcache picks up the new code."
fi

# ── 8. Checks ──
[[ -f public/build/manifest.json ]] || die "public/build/manifest.json is missing after the build."
[[ -f public/widget/buggie.js ]] || die "public/widget/buggie.js is missing after the build."

UPDATE_OK=1
