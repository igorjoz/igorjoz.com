#!/usr/bin/env bash
set -eu
case "$SSH_ORIGINAL_COMMAND" in
    rollback) exec sudo -n /opt/igorjoz/deploy-vps.sh rollback ;;
    deploy\ sha256:*)
        digest=${SSH_ORIGINAL_COMMAND#deploy }
        [[ $digest =~ ^sha256:[0-9a-f]{64}$ ]] || exit 2
        { printf "%s\n" "$digest"; cat; } | sudo -n /opt/igorjoz/receive-vps.sh ;;
    *) exit 2 ;;
esac
