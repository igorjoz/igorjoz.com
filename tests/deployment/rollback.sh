#!/usr/bin/env bash
# Exercise the real control flow without Docker, systemd or writes to /etc.
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
# shellcheck disable=SC2016
sed -e 's|^cd /opt/igorjoz|cd "$TEST_ROOT"|' -e 's|^config=.*|config="$PWD/site"|' scripts/deploy-vps.sh > "$tmp/deploy"
cd "$tmp"
export TEST_ROOT=$tmp PATH="$tmp:$PATH"
cat > docker <<'MOCK'
#!/bin/bash
echo "$*" >> calls
MOCK
cat > healthcheck.sh <<'MOCK'
#!/bin/bash
if [[ $1 == proxy && -e fail ]] && grep -q '48.3:80' site; then exit 1; fi
MOCK
for name in caddy systemctl sleep cleanup-releases.sh; do ln -s /bin/true "$name"; done
chmod +x docker healthcheck.sh
echo 'reverse_proxy 192.168.48.2:80' > site
printf '%064d\nbootstrap\n' 1 > history
cp history original
touch fail
if bash deploy rollback; then exit 1; fi
cmp original history
grep -q '48.2:80' site
grep -q 'stop green' calls
! grep -q 'stop blue' calls || exit 1
rm fail
bash deploy rollback
grep -q '48.3:80' site
grep -q 'stop blue' calls
[[ $(head -1 history) == bootstrap ]]
bash deploy rollback
cmp original history
grep -q '48.2:80' site
