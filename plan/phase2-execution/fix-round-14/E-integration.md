# Phase 2 micro-fix round 14 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`plan/BUILD-STATE.md` tail, `audit-round-14/{synthesis,security,
wp-woo,seo-perf,pm}.md`, `fix-round-14/{A,C}.md`,
`fix-round-13/E-integration.md` (live protocol).

## 1. A×C seam verify + one live-found seam defect fixed

Code seam exact: `syncedPriceRows()` validated visible/published
children, exact grouped `[min, max]` / variable distinct rows,
stale/duplicate/poison resync-or-purge, chunked prime 250 with
early exits, padded REST type gate `strtolower` only
(`RestDispatchGuard.php`, 807 lines as A landed). C doc mirrors
match the r14 audit facts and GW17 pricing (gate 1.10 / load 7.85
open until this live proof).

**Live-found seam defect (fixed by E, regression locked):**
Woo's save writes `wc_product_meta_lookup` min/max from the
pre-purge rows, and no pinned-Woo listener updates the lookup on
`woocommerce_updated_product_price` — after the guard resynced or
purged the cheap rows, lookup `min_price` stayed at the cheap
100,000 (grouped draft-cheap seller+admin, variable private
seller, poison-only, routine grouped reprice admin), so
price filter/sort still saw the cheap price the rows no longer
carry. The same stale lookup followed the padded deep-cut
backstop revert (lookup 50,000 beside reverted 500,000 meta).
Fix: `RestDispatchGuard::syncLookup()` rewrites lookup
min/max/onsale from the final stored `_price` rows + sale meta
(mirroring Woo `get_data_for_lookup_table`; empty rows clear
min/max; update-only, a missing lookup row is never invented),
called from `applyTypeClear()` on change and from
`PricingHooks::revertPriceMeta()` (same-line call, PricingHooks
growth +49 → **+48**). Regression assertions in
`Phase2FixRound14ATest::testStaleGroupedRoutineSaveResyncs`
(resync lookup 950000/1000000, poison purge lookup null/null;
fake `$wpdb` lookup recorder); mutation (syncLookup call
disabled) red 1 failure, hash-verified restore
(`fd881d68…`) green 5/324. Live re-probe after restart: every
lookup below exact or null, never the cheap row.

## 2. Full suites (final tree, after seam fix)

- PHPUnit full (portable PHP 8.4.23): **OK (684 tests, 8986
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, all exit 0, 1 pre-existing PHPUnit
  deprecation on random. (A baseline 684/8984; E regression
  +2 assertions, no new test.)
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%**, gate green. (Corrected
  in micro-fix r15 C per QA r15 rerun; the 94.09/79.25 first
  written here repeated the r13 figure.) PHP coverage
  CI-only (no xdebug/pcov locally, GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+48**, MetaCapGuard
  **+49** (headroom 1), Panel **+29** (baseline 2252/2967/1790,
  cap +50, no reset); `check:version` 1.0.0+94adc760;
  `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 147 files (90 production + 57 tests/php) clean;
  `node --check`: 23 files (scripts + theme JS) clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 850 lines after the
  E lookup helper (uncapped; GW8 split still due).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none stale),
home **200** preflight; DB backup `jaam-fix14-e-backup.sql`
**532,750 bytes, 65 CREATE TABLE** verified before mutation;
theme + core symlinks switched to the clone; restart; home 200.
Inherited `_jaam_*` postmeta/usermeta 0/0, transients cleaned,
13 inherited `wp_jaam_*` tables dropped, core re-activated clean
(7 tables). Fixture: seller `r14e_seller` (`jaam_shop_manager`,
`edit_products` + `edit_shop_orders` + `jaam_edit_prices`,
`manage_options` false), admin, priced+dated products
1,000,000/500,000 per probe. REST auth cookie + `rest-nonce`
(admin-ajax GET); form saves via product edit post. Audit rows,
`_price` rows, display HTML and `wc_product_meta_lookup`
min/max checked per probe; rate-limit transients cleared before
refusals. First full pass 23/28 with the lookup defect above
(plus two harness shapes: REST nonce POST, large-N form without
`grouped_products[]` clearing children — both corrected, not
code defects); focused re-probe after the fix 19/20 with the
one failure the `_children` harness format, then the corrected
large-N in-process probe exact (below).

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1a | Grouped conversion, draft cheap child (100k) + real 900/950k, REST batch seller+admin | resync exact | rows 900000/950000, display 900–950k, lookup 900000/950000 (pre-fix lookup min 100000), regular/sale/dates purged, clear audit +2 |
| 1b | Grouped conversion, draft cheap child only, seller+admin | purge | rows empty, not purchasable, lookup null/null (pre-fix 100000/100000) |
| 1c | Grouped legit children only, seller+admin | stand | rows + lookup 900000/950000 |
| 1d | Variable private variation 100k + published 900k, retained rows [100000,900000], REST batch seller+admin | resync legit only | rows [900000], lookup 900000/900000, purchasable, regular/sale/dates purged |
| 1e | Variable private variation only, rows [100000], seller+admin | purge | rows empty, not purchasable, lookup null/null |
| 1f | Variable legit variations 900/950k, seller+admin | stand | rows + lookup 900000/950000 |
| 2 | Grouped child reprice 900k→1,000,000 + routine parent form save, seller+admin | stale resync exact, zero audit | rows 950000/1000000, display 950k–1,000,000, lookup 950000/1000000, audit rows 0 both actors |
| 3a | Padded REST batch `" variable"` allowed-band 950000/475000 + changed dates, seller+admin | props stand, audit-only | type stays simple, regular/sale/`_price`/dates stand exact, lookup 475000/475000, audit only `rest_type_clear` + `_dates` |
| 3b | Padded deep seller 100000/50000; admin same | backstop / admin audited | seller reverted 1,000,000/500,000/500,000, lookup 500000/500000 (pre-fix 50000), one `rest_post_save` rejection; admin stands 100000/50000 audited clear-only |
| 4 | Large-N grouped, 601 priced children (900000–900600), poison remainder row | bounded + exact | cold in-process apply **46 queries** total for 601 children (chunked prime, no per-child query), rows resynced 900000/900600, lookup exact; routine form save with all 601 children posted same exact rows + lookup |
| 5 | Poison-only rows [100000,100000] and duplicate+poison [900000,900000,100000,950000], grouped seller+admin | purge / resync | poison rows empty + lookup null/null; duplicate resynced exact 900000/950000 + lookup exact |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 13 inherited tables back,
marker removed — all verified.

## 4. Docs sync

- **GW17 0.55 spent/closed** — live (1–5) proves validated
  child-set purge/resync seller+admin (draft grouped child,
  private variation, legit rows standing), stale grouped
  routine-save resync with exact display + lookup and zero
  audit, padded REST allowed props standing audit-only with the
  deep seller backstop reverting meta + lookup, large-N bounded
  query count with exact rows, and poison/duplicate purge/resync
  — including the E lookup seam fix. Ledger GW17 row remaining
  0; gate base 1.10 → **0.55** (GW2–GW5 0.45 + GW11 0.10), total
  load 7.85 → **7.30** (7.55 with conditional GW6 reserve),
  G2S−2 bucket 5.60 → 5.05, owners core 1.00 → 0.50, delivery
  1.20 → 1.15. Synced in ledger, G2 and BUILD-STATE (main
  paragraph + heartbeat + session rows); package bytes 1244605,
  session 26545, graph 16623, apply 1498 in current mirrors.
- **GW11 0.10 stays open**: no fix in r14, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–14. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r15; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW17 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), docs/allowlist/tree hash as reported in the
stored output, stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8 split, merchant data, push/CI,
PHP coverage measurement, Playwright execution, actuals.
No gate pass claimed.
