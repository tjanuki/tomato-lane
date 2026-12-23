#!/usr/bin/env bash
#
# Deploy the pushed main branch to production. See "Production" in README.md
# for the first-time setup.
#
# The assets are built here: the server is small and has no Node.

set -euo pipefail
cd "$(dirname "$0")/.."

HOST="${DEPLOY_HOST:-caws}"
DIR="${DEPLOY_DIR:-/var/www/tomato-lane}"

if [[ "$(git branch --show-current)" != main || -n "$(git status --porcelain)" ]]; then
    echo "Deploy from a clean main branch." >&2
    exit 1
fi

git fetch --quiet origin main
COMMIT="$(git rev-parse HEAD)"

if [[ "$COMMIT" != "$(git rev-parse origin/main)" ]]; then
    echo "main is not the same as origin/main. Pull or push first." >&2
    exit 1
fi

echo "Building ${COMMIT:0:7}..."
npm ci --silent
# The register page needs its routes to build, also where registration is closed.
REGISTRATION_ENABLED=true npm run build

echo "Uploading the assets..."
rsync --archive --compress --delete public/build/ "$HOST:$DIR/public/build-next/"

echo "Updating the server..."
# If a step fails the site stays in maintenance mode, so that new code never
# runs on an old database. Fix the cause and deploy again.
ssh "$HOST" bash -s -- "$DIR" "$COMMIT" <<'REMOTE'
set -euo pipefail
cd "$1"

git fetch --quiet origin main
[ -f vendor/autoload.php ] && php artisan down --retry=10
git merge --quiet --ff-only "$2"
composer install --no-dev --optimize-autoloader --no-interaction --quiet

rm -rf public/build-old
[ -d public/build ] && mv public/build public/build-old
mv public/build-next public/build
rm -rf public/build-old

php artisan migrate --force
php artisan optimize

# Reload, not restart: the other sites on this server share PHP-FPM.
sudo systemctl reload php8.5-fpm
php artisan up
REMOTE

echo "Deployed ${COMMIT:0:7}."
