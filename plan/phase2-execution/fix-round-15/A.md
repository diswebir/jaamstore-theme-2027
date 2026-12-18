# Phase 2 micro-fix round 15 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read: `plan/BUILD-STATE.md`
tail, `audit-round-15/{synthesis,wp-woo,security,merchant,
architect,qa}.md`, `fix-round-14/{A,E-integration}.md`, pinned
WooCommerce 11.3.2 source in `~/workspace/wordpress-test`
(`is_on_sale`, `handle_updated_props`,
`get_data_for_lookup_table`, `refresh_product_lookup_table`,
`update_lookup_table`). Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report (theme/docs/BUILD-STATE/checker untouched;
C docs in parallel).

## 1. revertPriceMeta sale window (wp-woo §2, seller NO)

The backstop wrote `_price = sale ?? regular` unconditionally:
a padded deep cut against a future/expired scheduled sale
activated that sale purchasable outside its window, lookup
onsale=1, under a rejection audit; `wc_scheduled_sales` would
not repair a future window.

- Snapshot is exact: `WooPriceRepository::priceSnapshot()`
  (new, uncapped file 564 → 599 lines) = `currentRow()` plus
  the exact persisted `_price`, `_sale_price_dates_from`,
  `_sale_price_dates_to` meta strings (null = absent/empty,
  keys always present). Both REST guards
  (`guardProductRest`, `guardVariationRest`) snapshot through
  it, line-neutral in capped PricingHooks.
- Revert moved to `RestDispatchGuard::revertPriceMeta()`
  (PricingHooks private copy deleted; capped file
  2300 → 2272, growth +48 → **+20**): restores regular, sale,
  both sale dates and active `_price` verbatim from the exact
  snapshot (changed dates in the refused request revert too;
  exact string format preserved, e.g. `_price '500000.00'`).
  Snapshots without exact meta (created-product null snapshot)
  fall back to Woo `is_on_sale('edit')` parity — sale active
  only when sale < regular and `from <= now <= to`, else
  regular (pinned `abstract-wc-product.php:1884-1899` +
  data-store `handle_updated_props` writing sale on sale,
  regular otherwise). In-window sale stands active; no-sale
  reverts to regular with sale/dates deleted; zero sale
  in-window reverts `_price '0'`.
- Regressions (`Phase2FixRound15ATest` test 1, seller padded
  deep batch `" variable"` 100000/50000 + changed dates):
  future window, expired window, in-window, no-sale, zero
  sale, exact-format — each exact pre-save regular/sale/
  `_price`/dates, lookup min/max/onsale exact (future/expired/
  no-sale/zero onsale 0, in-window 1), one `rest_post_save`
  rejection; admin padded deep against a future sale stands
  audited clear-only; seller allowed-band padded future-sale
  edit stands with active price = new regular. Test 2 locks
  the no-exact-meta fallback parity matrix incl. from-boundary,
  sale == regular, regular-null.

## 2. All-stale grouped/variable resync (wp-woo §3, security §3.1, merchant §4)

`applySyncedPrice()` dropped the `$hasCurrent` gate:
non-empty validated rows **always** resync exact — routine
save and conversion, stale/duplicate/poison alike (poison is
replaced by the exact validated rows, never stands); purge
only when validated rows are empty. Empty stored rows still
early-exit before any child scan (no invented price for an
unsynced parent; queue gate unchanged, so an already-purged
parent with no retained meta is not healed by a routine save
— unchanged r14 seam, noted for E/audit).

- r14 locks flipped (`Phase2FixRound14ATest`): private/hidden/
  injected-private variable row beside legit visible resyncs
  `['900000']`; grouped middle-only resyncs `[900000,950000]`;
  poison-only beside legit resyncs exact + lookup exact;
  both-children-repriced all-stale resyncs
  `[1000000,1100000]` + lookup exact. r13 lock flipped
  (`Phase2FixRound13ATest` poisoned variable `_price` resyncs
  exact validated rows).
- Regressions (r15 test 3, seller+admin): single-child grouped
  repriced 900000 → 1000000 + routine save resyncs
  `['1000000','1000000']`, lookup exact, zero audit; both
  grouped children repriced; all variations repriced;
  conversion poison grouped + variable resyncs exact;
  empty-validated purge (draft-only grouped, private-only
  variable) with lookup null/null.

## 3. syncLookup zero-sale + update-only (architect)

Delegates to Woo's own seam when sound: product data store
`refresh_product_lookup_table()` via
`\WC_Data_Store::load('product')` + `has_callable` guard (the
guard Woo itself uses), for non-empty `_price` rows. That
gives exact Woo parity incl. zero sale (`wc_format_decimal('0')
=== '0'` falsy ⇒ onsale 0, was 1 in the hand copy),
decimal-format compare, `$wpdb->replace` creating a missing
lookup row, and every lookup column refreshed. The
`lookup_table`/`object_{id}` cache is deleted **before**
delegating: Woo's `update_lookup_table` skips the replace
when cached data equals recomputed data, which would leave a
missing/divergent DB row unrepaired behind a truthful cache.

Hand-write remains for two shapes, with Woo-parity onsale
(`wc_format_decimal` compare, falsy sale) and
update-or-insert (missing row created, existence-checked):
empty `_price` rows — Woo's `get_data_for_lookup_table`
yields min/max = `false` (reset/end of no rows) instead of
the null/null r14 live proved correct for filter/sort — and
no callable/throwing Woo data store (unit/no-Woo fallback).

Regressions (r15 test 4, fake Woo store modelling pinned
get-data + cache-skip replace semantics): zero-sale delegate
onsale 0; missing row + truthful preseeded cache still
replaces (cache-delete lock); fallback zero-sale onsale 0 +
missing row inserted; empty rows do not delegate, null/null
update + missing row inserted null; delegate throws →
parity hand-write lands exact.

## 4. QA unit lock: revert-path lookup (qa §4, mutation M7)

r15 test 1 asserts the lookup write after every revert case
(min/max/onsale/product_id + delegate call). Mutation
disabling `syncLookup` in `revertPriceMeta` now fails
(§5 M1) — previously green on the whole 684-test suite.

## 5. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (3 existing files, **no new production file**):
`Pricing/RestDispatchGuard.php` 850 → 1001 lines (uncapped;
revert + lookup delegation landed here, PricingHooks split
seam — architect split/cap debt now past 1000, GW8/phase-3
pricing must cover it), `Pricing/PricingHooks.php`
2300 → 2272, `Pricing/WooPriceRepository.php` 564 → 599.

Tests: new `tests/php/Phase2FixRound15ATest.php`
(4 tests, 180 assertions); r14 flips (+1 assertion net),
r13 flip (assertion-neutral).

- Targeted r14+r15 A: **OK (9 tests, 505 assertions)**.
- Full PHPUnit: **OK (688 tests, 9167 assertions)** default
  and `--order-by=reverse`; random seeds 42/2024/555/99/
  2025/31337 same counts (1 pre-existing PHPUnit
  deprecation). Delta vs r14 E baseline 684/8986 is
  +4 tests / +181 assertions.
- Growth checker green: PricingHooks **+20/50** (2272),
  MetaCapGuard **+49/50** (3016, untouched), Panel **+29/50**
  (1819, untouched). No reset, no exemption.
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells; no new
  production file). `tests/php` 57 → 58 files.
- `php -l`: **148 files** (90 production + 58 tests/php) clean.
- Mutations (backup/restore, hash-verified identical
  `b03ede35…`, targeted r14+r15): M1 revert `syncLookup`
  disabled → red (2 failures, QA lock); M2 has-current gate
  restored → red (4); M3 blind sale `_price` → red (2);
  M4 zero-sale onsale fallback → red (1); M5 delegate
  disabled → red (2). Restored green 9/505.

## 6. Residual risks / for E live

- E live must probe, seller+admin: padded deep cut against
  future-window and expired-window scheduled sales (active
  `_price` + dates + lookup back to regular, onsale 0, one
  rejection row), in-window deep revert unchanged (r14 3b
  shape), single-child grouped reprice + routine parent save
  (rows/lookup resynced exact, zero audit), both-children
  repriced, zero-sale product lookup onsale 0, missing lookup
  row recreated by the delegate, poison-only beside legit
  children resync (not purge).
- Delegate path is unit-proved against a fake modelling
  pinned Woo semantics; live Woo `refresh_product_lookup_table`
  behaviour (incl. empty-row hybrid staying null/null, and
  lookup columns beyond min/max/onsale) is E's live proof.
- RestDispatchGuard at 1001 lines uncapped (architect debt
  deepened by displacement from capped PricingHooks, whose
  headroom is now 30); split/cap pricing before phase 3
  stands. MetaCapGuard headroom 1 unchanged.
- Empty stored `_price` rows still early-exit and the
  type-clear queue gate still requires retained meta, so a
  parent already purged by the r14 all-stale bug is not
  healed by a routine save alone (children-list change or
  resync save needed) — deliberate no-invented-price seam,
  flagged for audit r16 judgement.
