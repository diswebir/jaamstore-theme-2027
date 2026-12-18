#!/usr/bin/env python3
"""Regenerate the reference-752 fixture from the read-only reference data.

Source (read-only, never written): refrence/src/data/source-products.json
(exactly 752 products). Output: products.json + fixture-manifest.json next to
this script. Deterministic: same source bytes -> same output bytes
(sorted keys, stable product order = source order, no timestamps in
products.json; manifest carries hashes, not wall-clock).

Only catalog-relevant scalar fields are copied. Images (binary/URLs),
warranty text and other long attribute prose are NOT copied. Fields the
source does not carry (sku, dates, sales, rating) are NOT invented
here; the PHP loader derives them deterministically and labels them
synthetic (see README.md).
"""
import hashlib
import html
import json
import re
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
SOURCE = ROOT / "refrence" / "src" / "data" / "source-products.json"

# Attribute names kept (short, catalog-relevant); everything else dropped.
KEEP_ATTRS = {"شرکت سازنده", "حافظه داخلی", "RAM", "رنگ بندی"}


def clean(text):
    return re.sub(r"\s+", " ", html.unescape(str(text or ""))).strip()


def main():
    raw = SOURCE.read_bytes()
    source = json.loads(raw)
    assert isinstance(source, list), "source must be a list"
    products = []
    for p in source:
        attrs = {}
        for a in p.get("attributes", []):
            name = clean(a.get("name"))
            if name in KEEP_ATTRS:
                terms = [clean(t.get("name")) for t in a.get("terms", [])]
                terms = [t for t in terms if t]
                if terms:
                    attrs[name] = terms
        price = str((p.get("prices") or {}).get("price") or "").strip()
        products.append({
            "id": int(p["id"]),
            "title": clean(p.get("name")),
            "slug": clean(p.get("slug")),
            "price": int(price) if price.isdigit() else None,
            "in_stock": bool(p.get("is_in_stock")),
            "has_image": bool(p.get("images")),
            "categories": [
                {"id": int(c["id"]), "slug": clean(c.get("slug")),
                 "name": clean(c.get("name"))}
                for c in p.get("categories", [])
            ],
            "attributes": attrs,
        })
    ids = [p["id"] for p in products]
    assert len(products) == 752, f"expected 752 products, got {len(products)}"
    assert len(set(ids)) == 752, "duplicate product ids in source"
    payload = json.dumps(products, ensure_ascii=False, sort_keys=True,
                         separators=(",", ":")) + "\n"
    (HERE / "products.json").write_text(payload, encoding="utf-8")
    manifest = {
        "fixture": "reference-752",
        "source": "refrence/src/data/source-products.json (read-only)",
        "source_sha256": hashlib.sha256(raw).hexdigest(),
        "products_sha256": hashlib.sha256(payload.encode()).hexdigest(),
        "count": len(products),
        "fields_copied": ["id", "title", "slug", "price", "in_stock",
                          "has_image (bool only, no URL)", "categories",
                          "attributes[شرکت سازنده|حافظه داخلی|RAM|رنگ بندی]"],
        "fields_not_in_source": ["sku", "date_created_gmt", "total_sales",
                                 "average_rating", "visibility",
                                 "price_mode/inquiry"],
        "synthetic_derivation": (
            "PHP loader (tests/php/Phase3FixETest.php + "
            "tests/tools/phase3-perf-harness.php) derives sku/date/sales "
            "deterministically from id and labels them synthetic; "
            "visibility=visible for all 752 (source has no visibility)."
        ),
        "regenerate": "python3 tests/fixtures/reference-752/generate.py",
    }
    (HERE / "fixture-manifest.json").write_text(
        json.dumps(manifest, ensure_ascii=False, indent=2, sort_keys=True) + "\n",
        encoding="utf-8")
    print(f"wrote {len(products)} products, "
          f"products_sha256={manifest['products_sha256'][:16]}…")
    return 0


if __name__ == "__main__":
    sys.exit(main())
