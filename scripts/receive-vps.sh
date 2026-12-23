#!/usr/bin/env bash
set -eu
IFS= read -r -t 10 -n 72 digest
[[ $digest =~ ^sha256:[0-9a-f]{64}$ ]] || exit 2
exec /opt/igorjoz/deploy-vps.sh deploy "$digest"
