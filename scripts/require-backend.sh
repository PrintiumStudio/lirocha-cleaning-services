#!/usr/bin/env bash
set -euo pipefail
missing=0
for f in backend/public/send-quote.php backend/config/smtp.test.php backend/tests/EmailBeforeMailerTest.php backend/composer.lock; do
  if [[ ! -s "$f" ]]; then echo "::error file=$f::Required reviewed backend input missing: $f"; missing=1; fi
done
if (( missing )); then
  echo 'BLOCKED: no actual backend verification. Do not use a substitute or merge.'
  exit 1
fi
