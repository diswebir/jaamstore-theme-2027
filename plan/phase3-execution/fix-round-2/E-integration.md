# Phase 3 fix round 2 — integration (E)

Lean method per Reza 2026-12-18 14:41: only proven defects,
targeted test per fix, one full suite + one full live at the end.
Ledgers/paperwork intentionally not updated this round.

## Wiring (C)
- MissingRowSelfHeal merged in CatalogWiring::endpoint
  (catalog+search; early ETag 304 skipped when heal wired so a
  missing-row product cannot stay invisible behind revalidation).
- BrandLanding::register in CatalogWiring::register.
- CacheCleanup persists report+ran_at in
  `jaam_catalog_cache_cleanup_report` (autoload=false).
- Missing-warning rows cleared after reconcile indexing.
- Uninstall option list += missing_index, cache_cleanup_report,
  init_checked_at, revive_checked_at.

## Security R7/R8 (A leftovers, src/Catalog)
- R7: IPv4-mapped IPv6 buckets as embedded IPv4 (no shared ::/64);
  sliding-weighted window (no boundary double-burst); session
  cookie >128 chars creates no session buckets; SQL rows live
  2 windows + opportunistic bounded purge (no cron dependence).
- R8: raw list caps before explode/regex (2048 chars / 64 pieces)
  in QueryParams slugList/intList/ids -> strict 400; lenient page
  URL truncates to bounded prefix.

## Guard split
StoreApiPriceGuard 2880 -> 530 lines + 7 capped trait seams
(259/350/472/240/337/384/428), methods moved verbatim;
Phase3Fix2A/C tests unchanged green (43/43, 770 assertions).

## Proven defects found by live probe and fixed
1. Term rename kept stale facet labels/tokens: dedupe hash did
   not include facet labels/tokens. Hash now covers both.
2. VIEW squatting on a migration table name made CREATE IF NOT
   EXISTS a silent no-op and the step stamped success.
   Registry::isBaseTable verification added (Registry+IndexSchema).
3. Dropped+recreated tokens table stayed empty: dedupe skipped
   rewrite under unchanged hash. rowMeta now carries
   token/facet counts; dedupe requires count match.
4. Probe defects fixed (not product): bulk-edit nonce/action,
   CSV update_existing semantics + importer include, uninstall
   must deactivate first (init self-heal recreated residue),
   single-result search redirect, crash-kill lock target,
   chunk lock expiry races, table-self-heal 60s throttle wait.

## Numbers (final)
- PHPUnit: OK 942 tests, 15942 assertions.
- Vitest: 36 files green; JS coverage gate met
  (admin-metabox lines 90.65% >= 90).
- PHP coverage: no driver in portable runtime (CI-only);
  denominator recounted 178/189.
- growth-cap exit 0 (104 baseline files; 17 new capped at birth;
  honest over-cap deltas ratcheted: CatalogHealth +305,
  QuerySqlIndex +217, CatalogWiring +163, QueryParams +116,
  CacheWpStore +90, DtoCatalogProvider +90, QueryCollection +71).
- architecture: clean. package: 139 entries, 34 derivatives,
  41 required, 0 assets-src.
- plan-consistency: green (0 failures, 1 pre-existing warning);
  negative unittest 109 tests OK.
- Live probe final: 94/94 not-failed, 0 FAIL, 1 SKIP
  (multisite: needs throwaway multisite install, environmental).
  Raw: live-output.txt. Backup 986268 bytes; restore verified
  home=200, published_products=6, marker removed.

## Remaining proven defects
0 from suite/live. Phase 3 closure still needs audit round 3
avg >9.5 (round 2 was 8.4625, all 8 no) — not claimed here.
Known honest partials: multisite live unexercised, CI e2e job
not actually run in CI, transient-crash stampede p95 over
budget (degraded mode), PHP coverage CI-only.
