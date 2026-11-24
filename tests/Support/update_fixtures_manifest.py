#!/usr/bin/env python3
"""Régénère les SHA-256 de tests/Fixtures/manifest.json (statuts conservés).
Une nouvelle pièce doit recevoir son statut à la main (synthetic | anonymised | unverified)."""
import hashlib, json, sys
from pathlib import Path

root = Path(__file__).resolve().parents[1] / "Fixtures"
path = root / "manifest.json"
data = json.loads(path.read_text())
files = {}
for f in sorted(p for p in root.rglob("*") if p.is_file() and p.name != "manifest.json"):
    rel = f.relative_to(root).as_posix()
    old = data["files"].get(rel, {})
    if "status" not in old:
        print(f"Nouvelle pièce sans statut : {rel} -> 'unverified' (à relire)", file=sys.stderr)
    files[rel] = {**old, "sha256": hashlib.sha256(f.read_bytes()).hexdigest(), "status": old.get("status", "unverified")}
data["files"] = files
path.write_text(json.dumps(data, indent=2, ensure_ascii=False) + "\n")
