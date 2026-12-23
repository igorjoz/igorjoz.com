#!/usr/bin/env bash
set -euo pipefail
cd /opt/igorjoz
[[ -s history ]]
docker image ls --format '{{.Tag}}' igorjoz-release | while read -r tag; do
    [[ $tag =~ ^[0-9a-f]{64}$ || $tag == bootstrap ]] || continue
    if ! grep -Fxq "$tag" history; then
        docker image rm "igorjoz-release:$tag"
    fi
done
