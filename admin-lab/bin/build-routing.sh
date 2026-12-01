#!/usr/bin/env bash
set -euo pipefail
[[ "$#" = 1 && -d "$1" && -z "$(ls -A "$1")" ]]
[[ "${GITHUB_ACTIONS:-}" = true && "${RUNNER_ENVIRONMENT:-}" = github-hosted ]] || { echo 'Disposable GitHub-hosted CI required'; exit 1; }
dir="$(realpath "$1")"
image='ghcr.io/project-osrm/osrm-backend@sha256:5116c66d814485be70bc7b239be890e4d36f62b1025a2f1c8139c20fa2697309'
docker pull "$image"
# Only on the disposable runner; no production install.
sudo apt-get update -qq
sudo apt-get install -y --no-install-recommends osmium-tool
osmium --version
base='https://download.geofabrik.de/north-america/us'
download_state(){
  local state="$1" url expected

  url="$base/$state-latest.osm.pbf"
  curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' --connect-timeout 30 --max-time 780 --retry 1 --retry-max-time 780 --max-filesize 600000000 "$url" -o "$dir/$state.osm.pbf"
  curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' --max-time 30 "$url.md5" -o "$dir/$state.md5"
  expected="$(awk 'NR==1{print $1}' "$dir/$state.md5")"
  [[ "$expected" =~ ^[a-fA-F0-9]{32}$ ]]
  [[ "$(md5sum "$dir/$state.osm.pbf" | cut -d' ' -f1)" = "$expected" ]]
  printf 'OSM source %s sha256 ' "$url"
  sha256sum "$dir/$state.osm.pbf" | cut -d' ' -f1
  osmium fileinfo "$dir/$state.osm.pbf"
}
# Parallel independent downloads avoid serial transfer time; both must pass checksums.
download_state new-hampshire & nh=$!
download_state massachusetts & ma=$!
status=0
wait "$nh" || status=1
wait "$ma" || status=1
[[ "$status" = 0 ]]
osmium merge "$dir/new-hampshire.osm.pbf" "$dir/massachusetts.osm.pbf" -o "$dir/region.osm.pbf"
sha256sum "$dir/region.osm.pbf"
# The actual regional graph, not a mocked service.
run(){ docker run --rm --network none --cap-drop ALL --security-opt no-new-privileges --user "$(id -u):$(id -g)" -v "$dir:/data" "$image" "$@"; }
run osrm-extract -t 2 -p /opt/car.lua /data/region.osm.pbf
run osrm-partition -t 2 /data/region.osrm
run osrm-customize -t 2 /data/region.osrm
# Deterministic directional test graph, processed by the same engine/profile.
cat > "$dir/fixture.osm" <<'OSM'
<osm version="0.6" generator="LiRochaSyntheticTest">
 <node id="1" lat="43.0000" lon="-71.0000" version="1"/>
 <node id="2" lat="43.0000" lon="-70.9900" version="1"/>
 <node id="3" lat="43.0100" lon="-70.9900" version="1"/>
 <node id="4" lat="43.0100" lon="-71.0000" version="1"/>
 <way id="10" version="1"><nd ref="1"/><nd ref="2"/><nd ref="3"/><nd ref="4"/><nd ref="1"/><tag k="highway" v="residential"/><tag k="oneway" v="yes"/><tag k="name" v="Synthetic loop"/></way>
</osm>
OSM
run osrm-extract -t 2 -p /opt/car.lua /data/fixture.osm
run osrm-partition -t 2 /data/fixture.osrm
run osrm-customize -t 2 /data/fixture.osrm
rm -f "$dir/"*.pbf "$dir/"*.md5 "$dir/fixture.osm"
chmod -R a+rX "$dir"
chmod a+rx "$dir"
echo 'OSRM regional and directional fixture graphs built'
