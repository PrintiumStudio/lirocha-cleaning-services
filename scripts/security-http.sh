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


# Test actual generated static resources and security headers on success/error.
headers=$(mktemp)
trap 'rm -f "$tmp" "$headers"; cleanup' EXIT
check_headers(){
  local route="$1" wanted="$2" code
  code=$(curl -ksS --max-time 10 -D "$headers" -o "$tmp" -w '%{http_code}' "$base$route")
  [[ "$code" == "$wanted" ]] || { echo "Wrong status $route ($code)"; exit 1; }
  python3 - "$headers" <<'PY'
import sys
from collections import defaultdict
h=defaultdict(list)
for line in open(sys.argv[1]):
    if ':' in line:
        k,v=line.split(':',1)
        h[k.lower()].append(v.strip())
expected={
 'x-content-type-options':'nosniff',
 'x-frame-options':'DENY',
 'referrer-policy':'no-referrer',
 'permissions-policy':'camera=(), microphone=(), geolocation=(), payment=()',
 'strict-transport-security':'max-age=31536000',
 'content-security-policy':"default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; media-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'",
}
for key,value in expected.items():
    assert h[key]==[value], (key,h[key])
assert 'set-cookie' not in h, 'Unexpected cookie on public/GET response'
PY
  echo "H3 headers verified $route ($code)"
}
check_headers / 200
check_headers /robots.txt 200
grep -qi '^content-type: text/plain' "$headers"
grep -Fxq 'Sitemap: https://lirochacleaningservices.com/sitemap.xml' "$tmp"
check_headers /sitemap.xml 200
grep -qiE '^content-type: (application|text)/xml' "$headers"
python3 - "$tmp" <<'PY'
import sys,xml.etree.ElementTree as ET
ns='{http://www.sitemaps.org/schemas/sitemap/0.9}'
root=ET.parse(sys.argv[1]).getroot()
assert root.tag==ns+'urlset'
assert [x.tag for x in root]==[ns+'url']
assert [x.text for x in root.findall('.//'+ns+'loc')]==['https://lirochacleaningservices.com/']
PY
check_headers /send-quote.php 405
# Allow the original rate-limit test a replenished token after this GET.
sleep 13
check_headers /.env 404
echo 'H3 static SEO and six security headers PASS on isolated TLS'
