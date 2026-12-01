#!/usr/bin/env python3
"""Build private, road-only z14 PNG tiles from the official 2026 TIGER/Line ROADS.
Stdlib only. No addresses, customer GPS, routing or internet at runtime."""
import hashlib
import io
import json
import math
import pathlib
import struct
import sys
import tempfile
import urllib.request
import zipfile
import zlib

BASE = "https://www2.census.gov/geo/tiger/TIGER2026/ROADS/"
COUNTIES = [f"{state}{n:03d}" for state, end in (("33", 19), ("25", 27))
            for n in range(1, end + 1, 2)]
Z, SIZE, WORLD = 14, 256, 256 * (2 ** 14)
BG, ROAD = 245, 96
MAX_ZIP, MAX_SHP = 40_000_000, 250_000_000
MAX_TILES = 16000

class CensusRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not newurl.startswith(BASE):
            raise ValueError("unexpected download redirect")
        return super().redirect_request(req, fp, code, msg, headers, newurl)

def project(lon, lat):
    if not (math.isfinite(lon) and math.isfinite(lat)
            and -74 <= lon <= -69 and 40.8 <= lat <= 45.6):
        raise ValueError("road coordinate outside NH/MA regional envelope")
    return (round((lon + 180) / 360 * WORLD),
            round((1 - math.asinh(math.tan(math.radians(lat))) / math.pi) / 2 * WORLD))

def read_exact(fp, n):
    b = fp.read(n)
    if len(b) != n:
        raise ValueError("truncated shapefile")
    return b

def polylines(fp, length):
    header = read_exact(fp, 100)
    if (struct.unpack_from(">i", header)[0] != 9994
        or struct.unpack_from(">i", header, 24)[0] * 2 != length
        or struct.unpack_from("<ii", header, 28) != (1000, 3)):
        raise ValueError("expected complete PolyLine shapefile")
    offset = 100
    record = 0
    while offset < length:
        rec, words = struct.unpack(">ii", read_exact(fp, 8))
        size = words * 2
        if rec != record + 1 or size < 4 or size > 10_000_000 or offset + 8 + size > length:
            raise ValueError("invalid shapefile record")
        data = read_exact(fp, size)
        offset += 8 + size
        record = rec
        typ = struct.unpack_from("<i", data)[0]
        if typ == 0 and size == 4:
            continue
        if typ != 3 or size < 44:
            raise ValueError("unexpected road geometry")
        parts, points = struct.unpack_from("<ii", data, 36)
        if not (0 < parts <= points <= 500000) or size != 44 + 4 * parts + 16 * points:
            raise ValueError("malformed polyline")
        starts = list(struct.unpack_from(f"<{parts}i", data, 44)) + [points]
        if starts[0] != 0 or any(b-a < 2 for a,b in zip(starts, starts[1:])):
            raise ValueError("invalid parts")
        xy = [project(*p) for p in struct.iter_unpack("<dd", data[44 + 4*parts:])]
        for a,b in zip(starts, starts[1:]):
            yield xy[a:b]
    if offset != length:
        raise ValueError("shapefile length mismatch")

def paint(tiles, a, b):
    x,y = a
    ex,ey = b
    dx,dy = abs(ex-x), -abs(ey-y)
    sx,sy = (1 if x<ex else -1), (1 if y<ey else -1)
    error = dx+dy
    if max(dx, -dy) > 100000:
        raise ValueError("implausible segment")
    old = None
    tile = None
    while True:
        key = (x//SIZE, y//SIZE)
        if key != old:
            tile = tiles.get(key)
            if tile is None:
                if len(tiles) >= MAX_TILES:
                    raise ValueError("tile limit")
                tile = tiles[key] = bytearray([BG]) * (SIZE*SIZE)
            old = key
        tile[(y%SIZE)*SIZE + x%SIZE] = ROAD
        if (x,y) == (ex,ey):
            break
        e2 = 2*error
        if e2 >= dy:
            error += dy
            x += sx
        if e2 <= dx:
            error += dx
            y += sy

def chunk(kind, data):
    return (struct.pack(">I", len(data)) + kind + data +
            struct.pack(">I", zlib.crc32(kind+data) & 0xffffffff))

def png(tile):
    raw = b"".join(b"\0"+tile[i:i+SIZE] for i in range(0,len(tile),SIZE))
    return (b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR",struct.pack(">IIBBBBB",SIZE,SIZE,8,0,0,0,0))
            + chunk(b"IDAT", zlib.compress(raw, 6)) + chunk(b"IEND",b""))

def self_test():
    tiles = {}
    paint(tiles,(255,255),(257,257))
    assert set(tiles) == {(0,0),(1,1)}
    assert tiles[(0,0)][-1] == ROAD and tiles[(1,1)][257] == ROAD
    assert tiles[(1,1)][2] == BG
    image = png(tiles[(1,1)])
    assert image[:8] == b"\x89PNG\r\n\x1a\n"
    assert struct.unpack_from(">II",image,16) == (256,256)
    off = 8
    raw = b""
    while off < len(image):
        n = struct.unpack_from(">I",image,off)[0]
        kind = image[off+4:off+8]
        body = image[off+8:off+8+n]
        assert struct.unpack_from(">I",image,off+8+n)[0] == zlib.crc32(kind+body)&0xffffffff
        if kind == b"IDAT":
            raw += body
        off += n+12
    pixels = zlib.decompress(raw)
    assert pixels[1] == ROAD and pixels[3] == BG
    print("Road tile renderer self-test PASS",flush=True)

def build(root):
    self_test()
    if not root.is_dir() or any(root.iterdir()):
        raise ValueError("output must be an empty temporary directory")
    tiles = {}
    manifest = []
    opener = urllib.request.build_opener(CensusRedirect())
    for code in COUNTIES:
        name = f"tl_2026_{code}_roads"
        url = BASE + name + ".zip"
        with tempfile.TemporaryFile() as tmp:
            digest = hashlib.sha256()
            total = 0
            with opener.open(urllib.request.Request(url,headers={"User-Agent":"LiRocha-SaaS-CI/1.0"}),timeout=90) as resp:
                if resp.geturl() != url or resp.status != 200:
                    raise ValueError("unexpected official archive response")
                while block := resp.read(262144):
                    total += len(block)
                    if total > MAX_ZIP:
                        raise ValueError("archive too large")
                    digest.update(block)
                    tmp.write(block)
            tmp.seek(0)
            with zipfile.ZipFile(tmp) as z:
                shp = z.getinfo(name+".shp")
                prj = z.getinfo(name+".prj")
                if not (100 < shp.file_size <= MAX_SHP and prj.file_size < 16384):
                    raise ValueError("invalid archive member size")
                projection = z.read(prj).decode("ascii").lower()
                if ("geogcs" not in projection or "north_american_1983" not in projection
                    or "projcs" in projection):
                    raise ValueError("expected geographic NAD83")
                count = segments = 0
                with z.open(shp) as fp:
                    for line in polylines(fp,shp.file_size):
                        count += 1
                        for a,b in zip(line,line[1:]):
                            paint(tiles,a,b)
                            segments += 1
                if count < 100 or segments < count:
                    raise ValueError("county geometry incomplete")
            item = {"county":code,"url":url,"sha256":digest.hexdigest(),
                    "bytes":total,"parts":count,"segments":segments}
            manifest.append(item)
            print(json.dumps(item,sort_keys=True),flush=True)
    if len(manifest)!=24 or len(tiles)<1000:
        raise ValueError("regional coverage incomplete")
    # Independently named public city centers, never customer coordinates.
    for name,lon,lat in (("Manchester",-71.4548,42.9956),("Boston",-71.0589,42.3601)):
        x,y=project(lon,lat)
        tile=tiles.get((x//SIZE,y//SIZE))
        if tile is None or ROAD not in tile or BG not in tile:
            raise ValueError("missing nonblank city sample: "+name)
        print(f"Road sample {name}: {Z}/{x//SIZE}/{y//SIZE}",flush=True)
    for (x,y), tile in sorted(tiles.items()):
        path=root/"tiles"/str(Z)/str(x)/f"{y}.png"
        path.parent.mkdir(parents=True,exist_ok=True)
        path.write_bytes(png(tile))
    (root/"manifest.json").write_text(json.dumps(
        {"source":"US Census Bureau TIGER/Line 2026 All Roads",
         "projection":"NAD83 geographic approximated to Web Mercator",
         "zoom":Z,"tile_count":len(tiles),"archives":manifest},indent=2)+"\n")
    print(f"Smart Maps official counties: {len(manifest)}/24; nonblank road tiles: {len(tiles)}",flush=True)

if __name__ == "__main__":
    if len(sys.argv)!=2:
        raise SystemExit("Usage: build-road-tiles.py EMPTY_TEMP_DIRECTORY")
    build(pathlib.Path(sys.argv[1]))
