#!/usr/bin/env bash
set -euo pipefail
set +x
[[ "${GITHUB_ACTIONS:-}" == true && "${SYNMERON_ADMIN_MOBILE_CI:-}" == 1 ]]
: "${LR_OWNER_PW:?}" "${LR_TENANT_B_PW:?}" "${LR_VIEWER_PW:?}"
root="$(cd "$(dirname "$0")/../.." && pwd)"
work="$(mktemp -d)"
emulator_pid= gateway_pid=
cleanup(){
  if [[ -n "$emulator_pid" ]]; then adb reverse --remove tcp:18443 || true; adb reverse --remove tcp:18444 || true; kill "$emulator_pid" 2>/dev/null || true; fi
  if [[ -n "$gateway_pid" ]]; then kill "$gateway_pid" 2>/dev/null || true; fi
  rm -rf "$work"
}
trap cleanup EXIT
umask 077
for p in "$LR_OWNER_PW" "$LR_TENANT_B_PW" "$LR_VIEWER_PW"; do printf '::add-mask::%s\n' "$p"; done
export ADMIN_MOBILE_CERT="$work/server.pem" ADMIN_MOBILE_KEY="$work/server.key"
openssl req -x509 -newkey rsa:2048 -sha256 -nodes -days 1 -subj '/CN=SYNMERON Admin disposable lab' \
  -addext 'subjectAltName=IP:127.0.0.1' -addext 'basicConstraints=critical,CA:TRUE' \
  -keyout "$ADMIN_MOBILE_KEY" -out "$ADMIN_MOBILE_CERT" 2>"$work/openssl.log"
extraArgs=()
tests=com.synmeron.admin.ConnectedAdminTest
if [[ "${SYNMERON_ADMIN_WRITE_LAB:-0}" == 1 ]]; then
  seeded="$(node "$root/admin-app/lab/seed-operations.mjs")"
  read -r estimate loss property crew <<< "$seeded"
  for id in "$estimate" "$loss" "$property" "$crew"; do [[ "$id" =~ ^[1-9][0-9]{0,15}$ ]]; done
  export ADMIN_MOBILE_DROP_ESTIMATE="$loss"
  tests+=,com.synmeron.admin.AdminOperationsFlowTest
  extraArgs+=("-Pandroid.testInstrumentationRunnerArguments.ops=1"
    "-Pandroid.testInstrumentationRunnerArguments.estimate=$estimate"
    "-Pandroid.testInstrumentationRunnerArguments.loss=$loss"
    "-Pandroid.testInstrumentationRunnerArguments.property=$property"
    "-Pandroid.testInstrumentationRunnerArguments.crew=$crew")
fi
node "$root/admin-app/lab/mobile-gateway.mjs" &
gateway_pid=$!
for port in 18443 18444; do
  for i in {1..20}; do
    if curl -fsS --cacert "$ADMIN_MOBILE_CERT" "https://127.0.0.1:$port/api/v1/tenant/context" >/dev/null 2>&1; then break; fi
    sleep 1
  done
  kill -0 "$gateway_pid"
  curl -fsS --cacert "$ADMIN_MOBILE_CERT" "https://127.0.0.1:$port/api/v1/tenant/context" >/dev/null
done
test -e /dev/kvm
sudo chmod a+rw /dev/kvm
export ANDROID_USER_HOME="$work/android"
export ANDROID_AVD_HOME="$ANDROID_USER_HOME/avd"
mkdir -p "$ANDROID_AVD_HOME"
echo no | avdmanager create avd --force --name synmeron-connected --path "$ANDROID_AVD_HOME/synmeron-connected.avd" --package 'system-images;android-35;google_apis;x86_64'
sed -i '/^disk.dataPartition.size=/d' "$ANDROID_AVD_HOME/synmeron-connected.avd/config.ini"
printf '%s\n' 'disk.dataPartition.size=2147483648' >> "$ANDROID_AVD_HOME/synmeron-connected.avd/config.ini"
emulator -avd synmeron-connected -no-window -no-audio -no-boot-anim -no-snapshot -partition-size 2048 -gpu swiftshader_indirect >"$work/emulator.log" 2>&1 &
emulator_pid=$!
deadline=$((SECONDS + 480))
until [[ "$(adb shell getprop sys.boot_completed 2>/dev/null | tr -d '\r' || true)" == 1 ]]; do
  kill -0 "$emulator_pid"
  (( SECONDS < deadline )) || { echo 'Android emulator boot timed out'; exit 124; }
  sleep 4
done
adb shell input keyevent 82
adb reverse tcp:18443 tcp:18443
adb reverse tcp:18444 tcp:18444
cd "$root/admin-app"
ca="$(openssl x509 -in "$ADMIN_MOBILE_CERT" -outform der | base64 -w0)"
gradle --no-daemon --stacktrace :app:connectedDebugAndroidTest \
  -PlabCertificate="$ca" -PlabTenantA="$LR_TENANT_A_ID" -PlabTenantB="$LR_TENANT_B_ID" \
  -Pandroid.testInstrumentationRunnerArguments.class="$tests" \
  -Pandroid.testInstrumentationRunnerArguments.pwA="$LR_OWNER_PW" \
  -Pandroid.testInstrumentationRunnerArguments.pwB="$LR_TENANT_B_PW" \
  -Pandroid.testInstrumentationRunnerArguments.pwViewer="$LR_VIEWER_PW" "${extraArgs[@]}"
echo 'Admin 1B connected Android verification PASS'
