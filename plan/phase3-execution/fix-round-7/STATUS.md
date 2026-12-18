# Phase 3 fix round 7 — STATUS (lean, proven defect only)

Base HEAD `ea0cdd2`, audit round 7 security 9.0/no: Store
API builds no default `catalog_visibility` tax_query, so
`guardStorePriceOracleClauses` meta-only hidden exclusion
left the post-scrub `X-WP-Total` header bit as a binary
price oracle for published hidden products.
No commit/push. `refrence/` untouched.

## Closed

- **Hidden term-based, parent-aware** — shared
  `hiddenTermExclusion()` + `oracleExclusion()` in
  `PriceGuardClassicArchive.php` (fix6 pattern: NOT EXISTS
  over term_relationships/term_taxonomy/terms, BOTH
  `exclude-from-catalog` + `exclude-from-search`,
  `COUNT(DISTINCT slug)=2`, grouped per object);
  `guardStorePriceOracleClauses`
  (`PriceGuardRestDispatch.php`) now appends it with
  `object_id IN (posts.ID, posts.post_parent)`.
  `_visibility` meta kept legacy belt only. Widget SQL
  reuses the same helper (behaviour unchanged). Shared
  helper keeps both seams inside ADR-027 growth cap
  (RestDispatch 303 = +44, ClassicArchive 373 = +50).

## Numbers

- Unit targeted first (red 4/5, then green):
  `Phase3Fix7Test` 5; Fix3–7 **OK 58/233**; PHPUnit full
  **OK 1000/16196**; growth-cap exit 0; architecture clean.
- Live targeted (`live-targeted.txt`): **6/6 PASS** —
  hidden fixture terms-only (`_visibility` meta `''`,
  sale price 876543200): min/max at price±1 present=0,
  `X-WP-Total` constant `0`; 31-step binary search
  seen=0/31, totals always `0`; `orderby=price` ids =
  [normal] total=1; `on_sale` true/false empty total=0;
  exact-range without include: header kept, total=0;
  normal present total=1.
- Live full serial (`live-output.txt`, raw), one complete
  run: **104/104 not-failed, 0 FAIL, 1 SKIP** (multisite
  only). Note: first full attempt was killed by a runtime
  restart mid-probe (no output, fixtures left); preclean
  verified (6 published, no orders) and the rerun above
  is the single completed full probe.
- Restore verified: home=200, published=6, core symlink
  removed, theme symlink back, marker removed.

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter after PHP_INT_MAX;
  removed-item title in cart message; editor exemption
  (revisit with page-cache).
