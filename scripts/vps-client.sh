#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
umask 077
printf '%s\n' "$VPS_SSH_KEY" > "$tmp/key"
printf '%s\n' "$VPS_KNOWN_HOSTS" > "$tmp/hosts"
unset VPS_SSH_KEY
ssh -T -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes \
    -o UserKnownHostsFile="$tmp/hosts" -o ConnectTimeout=15 -i "$tmp/key" \
    -p "$VPS_PORT" "$VPS_USER@$VPS_HOST" "$1"
