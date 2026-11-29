#!/usr/bin/env bash
set -euo pipefail
# Use GET (never sends a quote), local Compose only.
seen=0
for n in 1 2 3 4 5 6; do
  code=$(curl -ksS --max-time 10 -o /dev/null -w '%{http_code}' https://127.0.0.1:8443/send-quote.php)
  if [[ "$code" == 429 ]]; then seen=1; fi
done
[[ "$seen" == 1 ]] || { echo 'Expected at least one HTTP 429'; exit 1; }
echo 'Rate limit returned HTTP 429'

