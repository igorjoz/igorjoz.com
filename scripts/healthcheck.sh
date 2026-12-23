#!/usr/bin/env bash
set -euo pipefail
case "${1:-}" in
    blue|green)
        ip=192.168.48.2
        if [[ $1 == green ]]; then ip=192.168.48.3; fi
        base=http://igorjoz.com
        opts=(--resolve "igorjoz.com:80:$ip" -H 'X-Forwarded-Proto: https') ;;
    proxy)
        base=https://igorjoz.com
        opts=(--connect-to igorjoz.com:443:127.0.0.1:443)
        if grep -q ':18443' /etc/caddy/igorjoz.caddy; then
            opts=(--connect-to igorjoz.com:443:127.0.0.1:18443
                  --cacert /var/lib/caddy/.local/share/caddy/pki/authorities/local/root.crt)
        fi ;;
    ci) base=http://localhost:8080; opts=() ;;
    *) exit 2 ;;
esac
out=$(mktemp)
trap 'rm -f "$out"' EXIT
request() {
    curl -sS --max-time 8 --noproxy '*' "${opts[@]}" -o "$out" -w '%{http_code} %{redirect_url}' "$base$1"
}
[[ $(request /) == "301 $base/pl" ]]
for path in /sitemap.xml /en /pl; do
    [[ $(request "$path") == "200 " && -s $out ]]
    if [[ $path == /sitemap.xml ]]; then grep -q '<urlset' "$out"; else grep -q '<html' "$out"; fi
done
assets=$(grep -oE '/build/assets/[a-zA-Z0-9._-]+\.(css|js)"' "$out" | tr -d '"' | sort -u)
grep -q '\.css$' <<<"$assets"
grep -q '\.js$' <<<"$assets"
while read -r asset; do
    [[ $(request "$asset") == "200 " && -s $out ]]
done <<<"$assets"
echo "Healthcheck OK ($1)"
