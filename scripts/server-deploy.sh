#!/usr/bin/env bash
# Pull-based backend deploy, run manually on the server as user `bana`.
# shortcut: temporary until GitHub Actions + Deployer are set up (needs repo admin), see docs/DEPLOYMENT.md.
#
# Usage:  bana-deploy <staging|production>             deploy latest develop|main
#         bana-deploy <staging|production> --rollback  switch back to the previous release
#
# Layout: /var/www/bana-<env>/api/{releases/<ts>, shared/{.env,storage}, current -> releases/<ts>}
set -euo pipefail

ENV="${1:?usage: bana-deploy <staging|production> [--rollback]}"
case "$ENV" in
  staging)    BRANCH=develop ;;
  production) BRANCH=main ;;
  *) echo "unknown env: $ENV" >&2; exit 1 ;;
esac

REPO_URL="${REPO_URL:-https://github.com/nohaabdulbary-135/bana.git}"
CACHE="${CACHE:-$HOME/repo.git}"
BASE="${BASE:-/var/www/bana-$ENV/api}"
KEEP="${KEEP:-5}"
PHP="${PHP:-php8.3}"
COMPOSER="${COMPOSER:-$HOME/bin/composer}"

exec 9>"/tmp/bana-deploy-$ENV.lock"
flock -n 9 || { echo "another $ENV deploy is running" >&2; exit 1; }

cd "$BASE"
mkdir -p releases

switch_to() {  # atomic symlink swap, then restart long-running workers
  ln -sfn "$1" current.tmp && mv -Tf current.tmp current
  $PHP current/artisan queue:restart  || echo "warn: queue:restart failed"
  $PHP current/artisan reverb:restart 2>/dev/null || true
}

if [ "${2:-}" = "--rollback" ]; then
  cur=$(basename "$(readlink current)")
  prev=$(ls -1 releases | sort | awk -v c="$cur" '$0 == c { print p; exit } { p = $0 }')
  [ -n "$prev" ] || { echo "no release before $cur" >&2; exit 1; }
  switch_to "releases/$prev"
  echo "rolled back $ENV: $cur -> $prev (database migrations are NOT reverted)"
  exit 0
fi

# 1. fetch
if [ -d "$CACHE" ]; then
  git -C "$CACHE" fetch -q --prune origin '+refs/heads/*:refs/heads/*'
else
  git clone -q --mirror "$REPO_URL" "$CACHE"
fi
SHA=$(git -C "$CACHE" rev-parse "refs/heads/$BRANCH")
git -C "$CACHE" cat-file -e "$SHA:backend" 2>/dev/null || { echo "no backend/ on $BRANCH yet" >&2; exit 1; }
if [ "$(cat current/REVISION 2>/dev/null)" = "$SHA" ]; then
  echo "$ENV already at ${SHA:0:7}"; exit 0
fi

# 2. build the new release; on any failure remove it, `current` stays untouched
REL="releases/$(date +%Y%m%d%H%M%S)"
trap 'echo "deploy failed, removing $REL" >&2; rm -rf "$BASE/$REL"' ERR
mkdir -p "$REL"
git -C "$CACHE" archive "$SHA" backend | tar -x --strip-components=1 -C "$REL"
echo "$SHA" > "$REL/REVISION"
ln -sfn "$BASE/shared/.env" "$REL/.env"
rm -rf "$REL/storage" && ln -sfn "$BASE/shared/storage" "$REL/storage"

(
  cd "$REL"
  $PHP "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
  $PHP artisan storage:link --force
  $PHP artisan migrate --force
  $PHP artisan optimize
)
trap - ERR

# 3. go live
switch_to "$REL"

# 4. keep the last $KEEP releases
ls -1 releases | sort | head -n -"$KEEP" | while read -r old; do
  [ "releases/$old" != "$(readlink current)" ] && rm -rf "releases/$old"
done

echo "deployed $ENV ${SHA:0:7} -> $REL"
