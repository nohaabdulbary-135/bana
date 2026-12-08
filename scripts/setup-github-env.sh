#!/usr/bin/env bash
# Creates the GitHub Environments (staging, production) and their deploy secrets.
# See docs/DEPLOYMENT.md §4. Secret values are never printed.
#
# Usage:  scripts/setup-github-env.sh <server-ip> [ssh-private-key-path]
# Needs:  gh logged in with *admin* permission on the repo.
# Exit:   0 = done, 1 = error, 2 = no admin permission yet (nothing changed)
set -euo pipefail

REPO="nohaabdulbary-135/bana"
HOST="${1:?usage: $0 <server-ip> [ssh-private-key-path]}"
KEY="${2:-$HOME/.ssh/bana_deploy}"
SSH_PORT=22
SSH_USER=bana

[ -f "$KEY" ] || { echo "SSH key not found: $KEY" >&2; exit 1; }

admin=$(gh api "repos/$REPO" --jq '.permissions.admin')
if [ "$admin" != "true" ]; then
  echo "$(date '+%H:%M') no admin permission on $REPO yet - nothing changed."
  exit 2
fi

KNOWN=$(ssh-keyscan -p "$SSH_PORT" -t ed25519,rsa,ecdsa "$HOST" 2>/dev/null)
[ -n "$KNOWN" ] || { echo "ssh-keyscan failed for $HOST" >&2; exit 1; }

for env in staging production; do
  case $env in
    staging)    api=bana-api-staging.quansoft.org ;;
    production) api=bana-api.quansoft.org ;;
  esac

  gh api -X PUT "repos/$REPO/environments/$env" > /dev/null
  put() { gh secret set "$1" -R "$REPO" --env "$env" --body "$2"; }

  put SSH_HOST        "$HOST"
  put SSH_PORT        "$SSH_PORT"
  put SSH_USER        "$SSH_USER"
  put SSH_KNOWN_HOSTS "$KNOWN"
  put DEPLOY_PATH     "/var/www/bana-$env/api"
  put WEB_DEPLOY_PATH "/var/www/bana-$env/web"
  put API_URL         "https://$api"
  gh secret set SSH_PRIVATE_KEY -R "$REPO" --env "$env" < "$KEY"
done

for env in staging production; do
  echo "== $env"
  gh secret list -R "$REPO" --env "$env"
done
