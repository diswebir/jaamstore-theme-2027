# Phase 3 fix round 10 — STATUS (lean, proven defect only)

Base HEAD `f0bc061` (audit10 docs over `c25f03d`), audit
round 10 security 8.5/no: core `rest_filter_response_fields`
(`rest_post_dispatch` priority 10) stripped `id` under
`_fields=prices` before the guard's PHP_INT_MAX pass, so an
id-less price node leaked the inquiry/grouped price on
every Store surface (and catalog DTO shape in unit terms).
No commit/push. `refrence/` untouched.
(`plan/WATCHDOG-LOG.md` was already modified before this
round; not touched here.)

## Closed

- `StoreApiPriceGuard::hookManifest()`: second
  `rest_post_dispatch` row for `guardRestPostDispatch` at
  priority **9** (before core fields filter), PHP_INT_MAX
  pass unchanged. Pre-pass scrubs the full id-bearing node;
  `_fields` only removes keys, so the subset stays safe;
  scrub idempotent (unit-asserted); final pass still
  catches anything a later filter re-adds. No scrub-logic
  change.

## Numbers

- Unit targeted first: `Phase3Fix10Test` red 4/5 (manifest
  + list/single/`prices.price`/`price_html`/cart/catalog
  six leak shapes via manifest-driven pipeline with core
  fields simulation at 10), then green; Fix8+9+10
  **OK 15/57**; PHPUnit full **OK 1015/16254**.
- Live targeted serial, marker (`live-targeted.txt`):
  **7/7 PASS** — `_fields=prices` single inquiry + single
  grouped + list (id-less, price/range null, zero marker
  variants), `_fields=prices.price,price_html` null/empty,
  catalog `_fields` 400 unknown-param (handler rejects it,
  zero marker) + plain search `price_toman` null for
  inquiry/grouped with normal 12345000 standing, cart
  inquiry/grouped add rejected (400/400),
  `_fields=items.prices,items.totals,totals` items empty
  totals `0`, normal `_fields=prices` price stands.
- Live full serial (`live-output.txt`), one complete run:
  **104/104 not-failed, 0 FAIL, 1 SKIP** (multisite only).
- Restore verified: home=200, published=6, marker removed.
- Note: VM restarted twice mid-probe (harness killed,
  backfill fixtures polluted DB to 461); fixtures cleaned
  back to 6, harness preclean now also deletes
  `JAAMPROBE752-*`/`jaamprobe752-*` leftovers and DB backup
  lives in this folder during the run (deleted on restore).
  The 104/104 above is the clean rerun.

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter after PHP_INT_MAX;
  removed-item title in cart message; editor exemption
  (revisit with page-cache).
