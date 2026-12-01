#!/usr/bin/env bash
set -euo pipefail
# The fixed local disposable CI stack only; never production SMTP or real recipients.
[[ "$GITHUB_ACTIONS" = true && "$RUNNER_ENVIRONMENT" = github-hosted ]]
tmp=$(mktemp -d)
cleanup(){ docker compose start mailpit >/dev/null 2>&1 || true; rm -rf "$tmp"; }
trap cleanup EXIT
mailbox(){ curl -fsS --max-time 5 http://127.0.0.1:8025/api/v1/messages; }
submit(){
  curl -ksS --max-time 35 -o "$1" -w '%{http_code}' \
    --data-urlencode 'name=QA Test' --data-urlencode 'phone=6035550100' \
    --data-urlencode 'email=customer@example.invalid' --data-urlencode 'city=Manchester' \
    --data-urlencode 'service=Deep Cleaning' --data-urlencode 'message=Isolated H1 failure and recovery test' \
    https://127.0.0.1:8443/send-quote.php
}
mailbox > "$tmp/before.json"
# Keep the existing rate-limit policy intact across successive test requests.
sleep 13
docker compose stop mailpit
code=$(submit "$tmp/failure.json")
[[ "$code" = 500 ]]
python3 - "$tmp/failure.json" <<'PY'
import json,sys
assert json.load(open(sys.argv[1])) == {
    "success": False,
    "message": "Unable to send your request. Please call us."
}
PY
echo 'SMTP failure handled without false success or internal error disclosure'
docker compose start mailpit
for i in {1..30}; do
    if mailbox > "$tmp/recovered.json"; then break; fi
    sleep 1
done
mailbox > "$tmp/recovered.json"
python3 - "$tmp/before.json" "$tmp/recovered.json" <<'PY'
import json,sys
# Mailpit container persists its mailbox on stop/start in this lab.
# Verify no delivery when SMTP was stopped if mailbox data persists.
before,after=(json.load(open(p)) for p in sys.argv[1:])
assert after["total"] in (0,before["total"]), "Unexpected mail during outage"
PY
sleep 13
code=$(submit "$tmp/success.json")
[[ "$code" = 200 ]]
mailbox > "$tmp/after.json"
python3 - "$tmp/recovered.json" "$tmp/after.json" "$tmp/success.json" <<'PY'
import json,sys
before,after,response=(json.load(open(p)) for p in sys.argv[1:])
assert response == {"success": True, "message": "Your quote request was sent successfully!"}
assert after["total"] == before["total"]+1
assert after["messages"][0]["To"][0]["Address"] == "quotes@example.invalid"
PY
echo 'SMTP restored: subsequent quote delivered exactly once to synthetic mailbox'
