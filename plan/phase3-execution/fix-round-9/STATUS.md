# Phase 3 fix round 9 — STATUS (lean, proven defect only)

Base HEAD `bd76b41` (audit9 docs over `6531893`), audit
round 9 security 8.8/no: `_fields=id,prices` grouped node
(no `type`/`grouped_products`) reached the guard and
`groupedChildIds()` never saw the inquiry child — the
`_children` meta fallback was gated on `type=grouped`
(`PriceGuardStoreTransform.php:58`).
No commit/push. `refrence/` untouched.
(`plan/WATCHDOG-LOG.md` was already modified before this
round; not touched here.)

## Closed

- `groupedChildIds()` (`PriceGuardStoreTransform`): type
  gate and `$metaFallback` param removed — `_children`
  meta fallback now runs for every id-bearing node with an
  empty child list (product/cart_item in `collectIds`/
  `transform`/`transformCart`, plus prepare/catalog DTO/
  on-sale callers, updated to the new signature). Simple/
  variable nodes have no `_children`, so no behaviour
  change there (control-tested).

## Numbers

- Unit targeted first: `Phase3Fix9Test` red 3/4
  (`_fields` list/single/cart leak), then green;
  Fix8+9 **OK 10/39**; PHPUnit full **OK 1010/16235**.
- Live targeted serial, marker (`live-targeted.txt`):
  **4/4 PASS** — grouped parent, single inquiry child
  (sale 765432100): `_fields=id,prices` list + single
  price/range null, zero price variants; cart grouped
  add rejected (400), `_fields` cart empty, totals `0`,
  zero price; normal `_fields` price stands.
  (First targeted attempt 3/4: harness assertion missed
  the `_links` key on single — prices were null, no leak;
  assertion fixed, rerun 4/4. OUTDIR initially pointed at
  fix-round-8; its files restored from git, outputs moved
  here.)
- Live full serial (`live-output.txt`), one complete run:
  **104/104 not-failed, 0 FAIL, 1 SKIP** (multisite only).
- Restore verified: home=200, published=6, marker removed
  (both runs).

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter after PHP_INT_MAX;
  removed-item title in cart message; editor exemption
  (revisit with page-cache).
