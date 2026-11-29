#!/usr/bin/env python3
"""Fail closed: inspect generated public frontend files, never actual secrets."""
import pathlib
import re
import sys

root = pathlib.Path(sys.argv[1])
assert root.is_dir() and (root / "index.html").is_file(), "Missing frontend build"
allowed = {".html", ".css", ".js", ".webp", ".jpg", ".jpeg", ".png", ".svg", ".ico", ".woff2", ".txt", ".xml"}
private = {"vendor", "node_modules", "config", "tests", "backups", "backup", "composer.json", "composer.lock", "package.json", "package-lock.json"}
for p in root.rglob("*"):
    rel = p.relative_to(root)
    if p.is_symlink() or any(part.startswith(".") or part.lower() in private or re.search(r"\.(?:bak|old|orig|save|swp|sql|log|ini|pem|key)(?:\.|$)|~$", part, re.I) for part in rel.parts):
        raise SystemExit(f"Forbidden public path: {rel}")
    if p.is_file() and p.suffix.lower() not in allowed:
        raise SystemExit(f"Unapproved public type: {rel}")
print("Public build inventory passed")

