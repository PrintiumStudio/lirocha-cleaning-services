#!/usr/bin/env bash
# Runner-only pilot. Never use the application checkout as the worktree test repository.
set -euo pipefail
umask 077
[[ "${GITHUB_ACTIONS:-}" == true && "${RUNNER_ENVIRONMENT:-}" == github-hosted && "${GITHUB_REPOSITORY:-}" == PrintiumStudio/lirocha-cleaning-services && "${GITHUB_REF:-}" == refs/heads/feature/saas-10k-worktrunk-lab ]]
[[ "${RUNNER_OS:-}" == Linux && "$(uname -m)" == x86_64 ]]
root=$(mktemp -d "$RUNNER_TEMP/worktrunk-lab.XXXXXXXX")
trap 'rm -rf -- "$root"' EXIT
version=0.83.0
asset=worktrunk-x86_64-unknown-linux-musl.tar.xz
archive_sha=e0dd5e5eb365890ddc7b255183c227e441fbb7da04cab5b72e54fa80fd21818b
sidecar_sha=4710e81da3b513fd55721e23d21170032479703a5f3f8620eb9483223ceadbd2
url="https://github.com/max-sixty/worktrunk/releases/download/v$version/$asset"
# Official published SHA256 values pinned from release API. No installer script.
curl --proto '=https' --proto-redir '=https' --tlsv1.2 --fail --silent --show-error --location --max-redirs 5 --connect-timeout 15 --max-time 120 --retry 2 --max-filesize 8459472 "$url" -o "$root/$asset"
curl --proto '=https' --proto-redir '=https' --tlsv1.2 --fail --silent --show-error --location --max-redirs 5 --connect-timeout 15 --max-time 60 --retry 2 --max-filesize 110 "$url.sha256" -o "$root/$asset.sha256"
[[ "$(stat -c %s "$root/$asset")" == 8459472 && "$(stat -c %s "$root/$asset.sha256")" == 110 ]]
printf '%s  %s\n' "$archive_sha" "$root/$asset" "$sidecar_sha" "$root/$asset.sha256" | sha256sum --check --strict
python3 - "$root/$asset.sha256" "$archive_sha" "$asset" <<'PY'
import pathlib,sys
fields=pathlib.Path(sys.argv[1]).read_text(encoding='ascii').split()
assert fields == [sys.argv[2],sys.argv[3]] or fields == [sys.argv[2],'*'+sys.argv[3]], 'publisher sidecar mismatch'
PY
# Extract only the expected regular executable, never other archive members.
mkdir "$root/bin" "$root/home" "$root/config" "$root/cache" "$root/state" "$root/data" "$root/tmp"
python3 - "$root/$asset" "$root/bin/wt" <<'PY'
import pathlib,tarfile,sys,shutil
with tarfile.open(sys.argv[1],'r:xz') as tar:
    matches=[]
    for item in tar:
        path=pathlib.PurePosixPath(item.name)
        assert not path.is_absolute() and '..' not in path.parts
        if path.name == 'wt':
            assert item.isfile() and 0 < item.size <= 100_000_000
            matches.append(item)
    assert len(matches)==1, 'expected exactly one wt executable'
    with tar.extractfile(matches[0]) as src,open(sys.argv[2],'xb') as dst:
        shutil.copyfileobj(src,dst)
pathlib.Path(sys.argv[2]).chmod(0o700)
PY
echo 'PASS: pinned release archive and checksum verified, only wt extracted'
# Run with a minimal environment; no repository token, inherited Git config or hooks.
env -i PATH="$root/bin:/usr/bin:/bin" HOME="$root/home" XDG_CONFIG_HOME="$root/config" XDG_CACHE_HOME="$root/cache" XDG_STATE_HOME="$root/state" XDG_DATA_HOME="$root/data" TMPDIR="$root/tmp" GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL=/dev/null GIT_TERMINAL_PROMPT=0 GIT_ALLOW_PROTOCOL='' GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=core.hooksPath GIT_CONFIG_VALUE_0=/dev/null CI=true TERM=dumb LC_ALL=C.UTF-8 LAB_ROOT="$root" EXPECTED_WT_VERSION="$version" bash <<'LAB'
set -euo pipefail
umask 077
wt --version | tee "$LAB_ROOT/version.txt"
[[ "$(cat "$LAB_ROOT/version.txt")" == "wt v$EXPECTED_WT_VERSION" ]]
echo "PASS: exact pinned Worktrunk version $EXPECTED_WT_VERSION"
mkdir "$LAB_ROOT/repo"
cd "$LAB_ROOT/repo"
git init --initial-branch=main
git config user.name 'Synthetic Worktree Test'
git config user.email 'worktree@example.invalid'
git config commit.gpgsign false
printf 'synthetic baseline\n' > baseline.txt
git add baseline.txt
git commit -m 'Synthetic baseline'
base=$(git rev-parse HEAD)
original=$(sha256sum baseline.txt | cut -d' ' -f1)
[[ -z "$(git remote)" ]]
check_base() {
  [[ "$(git rev-parse HEAD)" == "$base" && "$(git branch --show-current)" == main && -z "$(git status --porcelain)" ]]
  [[ "$(sha256sum baseline.txt | cut -d' ' -f1)" == "$original" && -z "$(git remote)" ]]
}
# Native worktree baseline first, without changing main.
git worktree add -b native-control "$LAB_ROOT/native" main
[[ "$(git -C "$LAB_ROOT/native" rev-parse HEAD)" == "$base" ]]
git worktree remove "$LAB_ROOT/native"
check_base
echo 'PASS: native Git control'
# Worktrunk creates two local branches/worktrees from exactly the same base.
wt switch --create lab-security --base main --path "$LAB_ROOT/security" --no-cd --no-hooks
wt switch --create lab-testing --base main --path "$LAB_ROOT/testing" --no-cd --no-hooks
for name in security testing; do
  [[ "$(git -C "$LAB_ROOT/$name" branch --show-current)" == "lab-$name" ]]
  [[ "$(git -C "$LAB_ROOT/$name" rev-parse HEAD)" == "$base" ]]
  [[ "$(sha256sum "$LAB_ROOT/$name/baseline.txt" | cut -d' ' -f1)" == "$original" ]]
done
[[ "$(git -C "$LAB_ROOT/security" rev-parse --absolute-git-dir)" != "$(git -C "$LAB_ROOT/testing" rev-parse --absolute-git-dir)" ]]
check_base
wt list --format json > "$LAB_ROOT/list.json"
python3 - "$LAB_ROOT/list.json" "$LAB_ROOT" "$base" <<'PY'
import json,pathlib,sys
data=json.load(open(sys.argv[1],encoding='utf-8'))
assert isinstance(data,dict) and data.get('schema')==2, 'expected pinned Worktrunk schema 2'
assert data.get('repo',{}).get('default_branch')=='main'
rows=data.get('items')
assert isinstance(rows,list) and len(rows)==3
root=pathlib.Path(sys.argv[2])
expected={'main':root/'repo','lab-security':root/'security','lab-testing':root/'testing'}
assert {r.get('branch') for r in rows}==set(expected)
for row in rows:
    assert pathlib.Path(row['worktree']['path']).resolve()==expected[row['branch']].resolve()
    assert row['head']['sha']==sys.argv[3]
PY
echo 'PASS: two independent worktrees and JSON inventory'
# Overlapping read-only simulated tasks, explicit rendezvous; no autonomous agents.
python3 - "$LAB_ROOT" <<'PY'
import concurrent.futures,hashlib,pathlib,subprocess,sys,threading
root=pathlib.Path(sys.argv[1]); barrier=threading.Barrier(2,timeout=10)
def run(name):
    path=root/name
    barrier.wait()
    b=(path/'baseline.txt').read_bytes()
    branch=subprocess.check_output(['git','-C',str(path),'branch','--show-current'],text=True).strip()
    return branch,hashlib.sha256(b).hexdigest()
with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
    a,b=list(pool.map(run,['security','testing']))
assert a[0]=='lab-security' and b[0]=='lab-testing' and a[1]==b[1]
print('PASS: overlapping read-only simulated tasks')
PY
# Different local uncommitted contents do not propagate to other worktrees.
printf 'security synthetic change\n' > "$LAB_ROOT/security/baseline.txt"
printf 'testing synthetic change\n' > "$LAB_ROOT/testing/baseline.txt"
[[ "$(cat "$LAB_ROOT/security/baseline.txt")" == 'security synthetic change' ]]
[[ "$(cat "$LAB_ROOT/testing/baseline.txt")" == 'testing synthetic change' ]]
check_base
# Removal of a dirty worktree must fail without a force flag.
if wt remove lab-security --foreground --no-delete-branch --no-hooks; then
  echo 'FAIL: dirty worktree was removed' >&2; exit 1
fi
[[ -f "$LAB_ROOT/security/baseline.txt" && "$(cat "$LAB_ROOT/security/baseline.txt")" == 'security synthetic change' ]]
echo 'PASS: dirty worktree protected'
# Commit each synthetic change separately; never merge.
for name in security testing; do
  git -C "$LAB_ROOT/$name" add baseline.txt
  git -C "$LAB_ROOT/$name" commit -m "Synthetic $name change"
  [[ "$(git -C "$LAB_ROOT/$name" rev-parse HEAD^)" == "$base" ]]
done
[[ "$(git rev-parse lab-security)" != "$(git rev-parse lab-testing)" ]]
check_base
wt switch lab-security --no-cd --no-hooks
check_base
echo 'PASS: independent commits and switch preserve base'
for name in security testing; do
  wt remove "lab-$name" --foreground --no-delete-branch --no-hooks
  [[ ! -e "$LAB_ROOT/$name" ]]
  git show-ref --verify --quiet "refs/heads/lab-$name"
done
[[ "$(git worktree list --porcelain | grep -c '^worktree ')" == 1 ]]
check_base
echo 'PASS: clean removal, retained branches, no merge, no remote'
echo 'WORKTRUNK_PILOT_PASS'
LAB
