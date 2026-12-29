#!/usr/bin/env bash
#
# Update a server that is already set up: pulls the latest code, installs
# PHP packages, migrates the database and puts in the frontend GitHub
# built (no Node.js needed on the server). It does not touch nginx,
# HTTPS, the database user or .env.
#
#   bash scripts/deploy.sh
#
# (For the first install use scripts/server-setup.sh instead.)

set -euo pipefail

# Read the whole script before running it: `git pull` below may change
# this file while it runs.
{

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR"

say() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mStopped: %s\033[0m\n' "$*" >&2; exit 1; }

# Run as the normal user so new files keep the right owner.
if [[ $EUID -eq 0 ]]; then
    [[ -n "${SUDO_USER:-}" && "$SUDO_USER" != "root" ]] || fail "run it as your normal user: bash scripts/deploy.sh"
    exec sudo -u "$SUDO_USER" -H bash "$0" "$@"
fi

[[ -f .env ]] || fail "no .env here; run scripts/server-setup.sh first"

say "Getting the latest code"
git pull --ff-only
COMMIT="$(git rev-parse HEAD)"

# GitHub builds the frontend for every push (.github/workflows/build.yml)
# and keeps it on the `build` branch. Wait for the build of this commit,
# before taking the site down.
say "Frontend from GitHub"
for attempt in $(seq 1 40); do
    git fetch -q origin build 2>/dev/null || true
    BUILT="$(git show FETCH_HEAD:BUILT_FROM 2>/dev/null || true)"
    [[ "$BUILT" == "$COMMIT" ]] && break
    [[ $attempt == 40 ]] && fail "GitHub hasn't built ${COMMIT:0:7} yet (it has ${BUILT:0:7}). Check the 'build' action on GitHub, then run this again."
    echo "Waiting for GitHub to build ${COMMIT:0:7}... ($attempt/40)"
    sleep 15
done
rm -rf public/build.new
mkdir -p public/build.new
git archive FETCH_HEAD | tar -x -C public/build.new

say "Maintenance mode on"
php artisan down --retry=15 || true
# Whatever happens below, bring the site back up.
trap 'php artisan up >/dev/null 2>&1 || true' EXIT

say "PHP packages"
composer install --no-dev --optimize-autoloader --no-interaction

say "Database"
# The build reads the routes, so clear the cached ones first.
php artisan config:clear
php artisan route:clear
php artisan migrate --force

# Laravel's scheduler (daily clean-ups), once a minute, added only once.
CRON_LINE="* * * * * cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1"
if ! crontab -l 2>/dev/null | grep -qF "artisan schedule:run"; then
    say "Turning on the scheduler"
    (crontab -l 2>/dev/null; echo "$CRON_LINE") | crontab -
fi

say "Frontend"
rm -rf public/build.old
[[ -d public/build ]] && mv public/build public/build.old
mv public/build.new public/build
rm -rf public/build.old

say "Caches"
php artisan optimize

php artisan up
trap - EXIT

say "Done. $(grep -E '^APP_URL=' .env | cut -d= -f2-) is up to date."
exit
}
