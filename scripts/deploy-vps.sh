#!/usr/bin/env bash
# Installed by an administrator. Never run scripts from the pulled image on the host.
set -Eeuo pipefail
umask 077
cd /opt/igorjoz
exec 9>deploy.lock
flock -w 120 9
config=/etc/caddy/igorjoz.caddy
registry=ghcr.io/igorjoz/igorjoz.com
compose=(docker compose -f compose.prod.yaml)
if grep -q 'reverse_proxy 192\.168\.48\.2:80$' "$config"; then
    old=blue next=green ip=192.168.48.3
elif grep -q 'reverse_proxy 192\.168\.48\.3:80$' "$config"; then
    old=green next=blue ip=192.168.48.2
else
    echo 'Unexpected Caddy upstream' >&2
    exit 1
fi
read -r current < history
case "${1:-}" in
    deploy)
        [[ ${2:-} =~ ^sha256:[0-9a-f]{64}$ ]]
        version=${2#sha256:}
        ;;
    rollback)
        version=$(sed -n '2p' history)
        [[ -n $version ]] || { echo 'No previous release'; exit 1; }
        ;;
    *) exit 2 ;;
esac
[[ $version == bootstrap || $version =~ ^[0-9a-f]{64}$ ]]
image=igorjoz-release:$version
tmp=$(mktemp -d)
changed=false
started=false
reload() {
    caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile &&
        systemctl reload caddy
}
finish() {
    rc=$?
    trap - EXIT
    set +e
    if $changed; then
        echo "Restoring $old" >&2
        if ! (cp -p "$tmp/previous" "$config" && reload && ./healthcheck.sh proxy); then
            echo 'Manual recovery required. Both slots left running.' >&2
            started=false
        fi
    fi
    if $started; then "${compose[@]}" stop "$next"; fi
    rm -rf -- "$tmp"
    exit "$rc"
}
trap finish EXIT
trap 'exit 1' INT TERM HUP
if [[ $1 == deploy ]]; then
    [[ $(df -Pm /var/lib/docker | awk 'END {print $4}') -ge 3072 ]] || { echo 'Less than 3 GiB free'; exit 1; }
    docker --config "$tmp" login ghcr.io -u igorjoz --password-stdin
    docker --config "$tmp" pull "$registry@$2"
    docker tag "$registry@$2" "$image"
    # Retain only the project-local tag for cleanup after the rollback window.
    docker image rm "$registry@$2" >/dev/null || echo "Digest still referenced" >&2
    rm -f "$tmp/config.json"
    if [[ $version == "$current" ]]; then ./healthcheck.sh proxy; exit; fi
fi
docker image inspect "$image" >/dev/null
if [[ $next == blue ]]; then export BLUE_IMAGE=$image; else export GREEN_IMAGE=$image; fi
started=true
"${compose[@]}" up -d --no-deps --pull never --force-recreate "$next"
for i in {1..15}; do
    if ./healthcheck.sh "$next"; then break; fi
    if (( i == 15 )); then exit 1; fi
    sleep 2
done
cp -p "$config" "$tmp/previous"
sed -E "s/reverse_proxy 192\.168\.48\.[23]:80/reverse_proxy $ip:80/" "$config" > "$tmp/new"
changed=true
install -m 644 "$tmp/new" "$config"
reload
./healthcheck.sh proxy
sleep 3
./healthcheck.sh proxy
{ echo "$version"; cat history; } | awk '!seen[$0]++ && ++n<=3' > history.new
mv history.new history
changed=false
started=false
echo "Active slot: $next ($version)"
sleep 10
"${compose[@]}" stop "$old" || echo 'Old slot still running' >&2
./cleanup-releases.sh || echo 'Check release retention' >&2
