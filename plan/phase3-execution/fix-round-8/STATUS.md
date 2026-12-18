# Phase 3 fix round 8 — STATUS (lean, proven defect only)

Base HEAD `148ac52` (audit8 docs over `a71a935`), audit
round 8 security 8.7/no: public grouped parent aggregates
an inquiry child's exact price into Store
`prices`/`price_range`; `collectIds` never collected
grouped children; same root in wc/v3 prepare, catalog and
the armed price oracle (parent lookup min/max).
No commit/push. `refrence/` untouched.
(`plan/WATCHDOG-LOG.md` was already modified before this
round; not touched here.)

## Closed

- **Shared grouped-child state** (`PriceGuardStoreTransform`):
  `groupedChildIds()` collects `grouped_items` +
  `grouped_products` (real Store list key, live-verified)
  with `_children` meta fallback for grouped/DTO nodes;
  `groupedChildState()` mirrors `classicBadProduct`
  (any inquiry/non-public child taints parent, missing
  state fails closed). `collectIds` now collects children;
  Store product node with bad child is
  `neutraliseProduct`-ed, cart item dropped with totals.
- **prepare** (`guardWcPrepare`): grouped_products +
  object `get_children()`; inquiry child scrubs for every
  role, non-public child for non-editors; child price
  values join the text-strip set.
- **catalog**: DTO egress (`scrubCatalogData`) neutralises
  a price DTO whose grouped child is bad; source
  (`IndexWooSource::isInquiry`) marks the grouped parent
  inquiry in the index row (no `price_min/max` oracle);
  child product/meta/status/term changes re-index grouped
  parents (`IndexHooks` + `groupedParentIds`, serialized
  `_children` LIKE match).
- **Armed oracle** (`groupedBadChildExclusion`, joined on
  serialized `_children` with exact `i:<id>;` / `:"<id>";`
  tokens): pre-query exclusion in `oracleExclusion`
  (Store/classic armed) and price-filter widget SQL;
  bad child = inquiry meta, `_visibility` hidden, hidden
  term-based (both slugs), or non-publish. On-sale
  `post__in` lists drop grouped bad-child parents too.

## Numbers

- Unit targeted first (red 5/5, then catalog-source red
  1/6, then green): `Phase3Fix8Test` 6; Fix3–8
  **OK 64/260**; PHPUnit full **OK 1006/16223**;
  growth-cap exit 0 (StoreTransform/ClassicArchive at
  cap +50 exactly, docblocks compressed); architecture
  clean.
- Live targeted serial, marker (`live-targeted.txt`):
  **7/7 PASS** — grouped parent, single inquiry child
  (sale 765432100): Store list + single prices/range
  null, on_sale false, zero price variants; min/max at
  sale±1 present=0, totals `0`; 31-step binary
  seen=0/31, totals always `0`; orderby=price ids=
  [normal] total=1; on_sale true/false empty total=0;
  catalog exact-range: grouped absent, no price_toman
  hit; normal present total=1. (First targeted attempt:
  2 harness assertion bugs — real list key is
  `grouped_products`, catalog filter chip echoes the
  requested range; assertions fixed, rerun 7/7.)
- Live full serial (`live-output.txt`, raw), one complete
  run: **104/104 not-failed, 0 FAIL, 1 SKIP** (multisite
  only).
- Restore verified: home=200, published=6, core symlink
  removed, theme symlink back, marker removed.

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter after PHP_INT_MAX;
  removed-item title in cart message; editor exemption
  (revisit with page-cache).
