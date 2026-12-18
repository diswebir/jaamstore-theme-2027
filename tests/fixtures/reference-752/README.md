# reference-752 fixture (JS-P3-T22 / T30)

752 real products derived from the read-only reference data
`refrence/src/data/source-products.json` (exactly 752 rows). No binary
or image URLs are copied; only catalog scalars (id, title, slug,
price, stock, has-image bool, categories, manufacturer/storage/RAM/
color attributes).

- Regenerate: `python3 tests/fixtures/reference-752/generate.py`
  (deterministic: same source bytes -> same output; verified by
  running twice, identical `products_sha256` in `fixture-manifest.json`).
- `fixture-manifest.json` locks source + fixture SHA-256 and the count.
  `Phase3FixETest::testFixtureIntegrityAndManifest` fails on drift.
- Fields the source does not carry (sku, dates, sales, rating,
  visibility, inquiry) are NOT invented in `products.json`. The PHP
  loader (`loader.php`) derives sku/date/sales deterministically from
  the product id and labels them SYNTHETIC in code; visibility is
  `visible` for all 752. Titles/prices/brands/categories are real.
- Consumers: `tests/php/Phase3FixETest.php` (locked oracle probes +
  SQL/in-memory equivalence) and `tests/tools/phase3-perf-harness.php`
  (T30 query-count / p95 / EXPLAIN on SQLite — see its header for the
  honest limits; MySQL/live numbers remain integrator work).
- `refrence/` is read-only: the generator only reads it.
