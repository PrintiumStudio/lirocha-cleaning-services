#!/usr/bin/env bash
set -euo pipefail
archive=three-runtime/out/lirocha-three-r187.zip
sha=$(sha256sum "$archive" | cut -d' ' -f1)
tmp=$(mktemp -d /tmp/lirocha-three-test.XXXXXX)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/site/assets"
printf 'existing homepage' > "$tmp/site/index.html"
installer=three-runtime/install-release.py
python3 "$installer" verify "$archive" "$sha"
python3 "$installer" install "$archive" "$sha" --sandbox-root "$tmp/site"
test -s "$tmp/site/assets/three/r187/runtime.js"
if python3 "$installer" install "$archive" "$sha" --sandbox-root "$tmp/site"; then
  echo 'Unexpected replacement';exit 1
fi
if python3 "$installer" rollback "$archive" "$(printf '%064d' 0)" --sandbox-root "$tmp/site"; then
  echo 'Unexpected hash acceptance';exit 1
fi
test -s "$tmp/site/assets/three/r187/runtime.js"
python3 "$installer" rollback "$archive" "$sha" --sandbox-root "$tmp/site"
test ! -e "$tmp/site/assets/three/r187"
test "$(cat "$tmp/site/index.html")" = 'existing homepage'
echo 'INSTALL/ROLLBACK SANDBOX PASS'
