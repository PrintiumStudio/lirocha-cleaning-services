#!/usr/bin/env bash
set -euo pipefail
base='https://127.0.0.1:8443'
docker compose exec -T nginx nginx -t
# Deliberate harmless canaries are created only in the disposable Docker container.
docker compose exec -T nginx sh -s <<'SH'
set -eu
cd /var/www/lirocha
mkdir -p .git assets/.hidden vendor config
for p in .git/config .env .env.production .htaccess index.html.bak index.html.bak.1 send-quote.php.bak smtp.php composer.json composer.lock vendor/test.txt config/test.txt assets/.hidden/probe.txt index.html~ test.php; do
  test ! -e "$p"
  printf 'QA_PRIVATE_CANARY_ONLY\n' > "$p"
done
SH
cleanup() {
 docker compose exec -T nginx sh -c 'cd /var/www/lirocha && rm -f .git/config .env .env.production .htaccess index.html.bak index.html.bak.1 send-quote.php.bak smtp.php composer.json composer.lock vendor/test.txt config/test.txt assets/.hidden/probe.txt index.html~ test.php && rmdir .git vendor config assets/.hidden' || true
}
trap cleanup EXIT
tmp=$(mktemp)
trap 'rm -f "$tmp"; cleanup' EXIT
for path in /.git/config /%2egit/config /.env /.env.production /.htaccess /index.html.bak /index.html.bak.1 /send-quote.php.bak /smtp.php /composer.json /composer.lock /vendor/test.txt /config/test.txt /assets/.hidden/probe.txt /index.html~ /test.php /test.php/path; do
  code=$(curl --silent --show-error --insecure --max-time 10 --path-as-is -o "$tmp" -w '%{http_code}' "$base$path")
  [[ "$code" == 403 || "$code" == 404 ]] || { echo "Accessible private path: $path ($code)"; exit 1; }
  ! grep -q 'QA_PRIVATE_CANARY_ONLY' "$tmp" || exit 1
  echo "Blocked $path ($code)"
done
curl --fail --silent --show-error --insecure "$base/" -o "$tmp"
grep -q 'Li Rocha Cleaning Services' "$tmp"
echo 'TLS and private path checks passed (local certificate only)'

