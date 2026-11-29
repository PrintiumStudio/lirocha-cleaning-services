#!/usr/bin/env bash
set -euo pipefail
docker compose stop mailpit
trap 'docker compose start mailpit' EXIT
tmp=$(mktemp)
trap 'rm -f "$tmp"; docker compose start mailpit' EXIT
code=$(curl -ksS --max-time 35 -o "$tmp" -w '%{http_code}' --data-urlencode 'name=QA Test' --data-urlencode 'phone=6035550100' --data-urlencode 'email=customer@example.invalid' --data-urlencode 'city=Manchester' --data-urlencode 'service=Deep Cleaning' --data-urlencode 'message=Isolated failure test' https://127.0.0.1:8443/send-quote.php)
[[ "$code" =~ ^5[0-9][0-9]$ ]]
python3 -c 'import json,sys; assert json.load(open(sys.argv[1]))["success"] is False' "$tmp"
echo 'SMTP failure handled without false success'

