#!/usr/bin/env python3
"""Fail closed: inspect generated public frontend files, never actual secrets."""
import hashlib
import pathlib
import re
import sys

root = pathlib.Path(sys.argv[1])
assert root.is_dir() and (root / "index.html").is_file(), "Missing frontend build"
allowed = {".html", ".css", ".js", ".webp", ".jpg", ".jpeg", ".png", ".svg", ".ico", ".woff2", ".txt", ".xml"}
# Only these exact reviewed brand assets are permitted; do not relax other media checks.
brand = {
    "assets/brand/lirocha_logo_loop_transparent.webm": "6254a3c938959a719a90eaefd87a8a93b0f69a6177fa5133f16d43a1e981fd07",
    "assets/brand/lirocha_logo_poster.webp": "b217d889d81c79fe9aebc45c74d4cff08c6f7455ec0add8769bddcc709fb7ab2",
}
for name, expected in brand.items():
    asset = root / name
    assert asset.is_file() and not asset.is_symlink(), f"Missing required reviewed brand asset: {name}"
    assert hashlib.sha256(asset.read_bytes()).hexdigest() == expected, f"Brand asset hash mismatch: {name}"
private = {"vendor", "node_modules", "config", "tests", "backups", "backup", "composer.json", "composer.lock", "package.json", "package-lock.json"}
for p in root.rglob("*"):
    rel = p.relative_to(root)
    if p.is_symlink() or any(part.startswith(".") or part.lower() in private or re.search(r"\.(?:bak|old|orig|save|swp|sql|log|ini|pem|key)(?:\.|$)|~$", part, re.I) for part in rel.parts):
        raise SystemExit(f"Forbidden public path: {rel}")
    if p.is_file() and p.suffix.lower() not in allowed and rel.as_posix() not in brand:
        raise SystemExit(f"Unapproved public type: {rel}")
print("Public build inventory passed")

