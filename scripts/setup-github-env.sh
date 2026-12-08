#!/usr/bin/env bash
# Sets the repository secrets used by deploy workflows (docs/DEPLOYMENT.md §4).
# Both environments live on the same server, so the SSH secrets are shared;
# per-environment paths/URLs are not secrets and live in the deploy files.
# Secret values are never printed.
#
# Usage:  scripts/setup-github-env.sh <server-ip> [ssh-private-key-path]
# Needs:  gh logged in as a collaborator allowed to manage Actions secrets.
# Exit:   0 = done, 1 = error, 2 = no permission (nothing changed)
set -euo pipefail

REPO="nohaabdulbary-135/bana"
HOST="${1:?usage: $0 <server-ip> [ssh-private-key-path]}"
KEY="${2:-$HOME/.ssh/bana_deploy}"
SSH_PORT=22

[ -f "$KEY" ] || { echo "SSH key not found: $KEY" >&2; exit 1; }

if ! gh secret list -R "$REPO" > /dev/null 2>&1; then
  echo "no permission to manage secrets on $REPO - nothing changed."
  exit 2
fi

KNOWN=$(ssh-keyscan -p "$SSH_PORT" -t ed25519,rsa,ecdsa "$HOST" 2>/dev/null)
[ -n "$KNOWN" ] || { echo "ssh-keyscan failed for $HOST" >&2; exit 1; }

gh secret set SSH_HOST        -R "$REPO" --body "$HOST"
gh secret set SSH_PORT        -R "$REPO" --body "$SSH_PORT"
gh secret set SSH_USER        -R "$REPO" --body "bana"
gh secret set SSH_KNOWN_HOSTS -R "$REPO" --body "$KNOWN"
gh secret set SSH_PRIVATE_KEY -R "$REPO" < "$KEY"

gh secret list -R "$REPO"
