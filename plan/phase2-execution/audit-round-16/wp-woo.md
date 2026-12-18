# Phase 2 confirmation audit r16 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after fix-round-15 A+C+E.
Read: `plan/BUILD-STATE.md` tail, `audit-round-15/synthesis.md`,
`audit-round-15/wp-woo.md` (my r15: 9.83, NO, future-sale revert
+ all-stale purge), `fix-round-15/A.md`,
`fix-round-15/E-integration.md`.
Method: code review with file:line evidence against WooCommerce
11.3.2 / WordPress 7.2 source in `~/workspace/wordpress-test`
(read-only), own probe against the shipped guard class with
WP-faithful meta stubs (`/tmp/wpwoo-r16-probe.php`), own suite
runs this session: targeted `Phase2FixRound14ATest` +
`Phase2FixRound15ATest` **OK (9 tests, 505 assertions)**, full
PHPUnit **OK (688 tests, 9167 assertions)**, growth-cap green
(PricingHooks +20/50, MetaCapGuard +49/50, Panel +29/50),
portable PHP 8.4.23 — all matching A/E exactly. Live WP was not
run by this auditor; E's live matrix was judged. No code edited,
nothing committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.93 / 10** (r15: 9.83; **delta +0.10**). Both r15
  proven defects are verified closed (+0.08 sale-window revert,
  +0.03 all-stale resync, §1), the architect syncLookup
  zero-sale/update-only items and the QA revert-lookup unit lock
  are verified closed (§1). The hunt found **no new proven
  seller defect** (§2); one latent class-level imperfection
  (multi-row `_price` revert collapse, §2) is not reachable in
  a legitimate Woo state and is priced as a residual −0.005.
  Standing residuals −0.065 stand (§3).
- **Seller money / purchasability safe: YES** — the future/
  expired scheduled-sale activation path is closed exact, and
  no other unjudged purchasable-cut surface was found.
- **Commit local incomplete checkpoint: YES** from this seat —
  average contribution above 9.5 and no proven fixable defect
  remains in WP/Woo scope, conditional on the other seven seats
  and synthesis reaching the same zero-proven-defect state. G2
  red/unsigned, T56, T58, GW11, GW8 remain owner items, separate
  (§4); no push either way.

## 1. r15 synthesis items — verified closed

- **Sale-window revert (my r15 §2, seller NO).**
  `WooPriceRepository::priceSnapshot()` (`WooPriceRepository.php:315-338`)
  adds the exact persisted `_price`, `_sale_price_dates_from`,
  `_sale_price_dates_to` meta strings (null = absent/empty, keys
  always present) to `currentRow()`; both REST guards snapshot
  through it (`PricingHooks.php:1977` product, `:2091`
  variation). `RestDispatchGuard::revertPriceMeta()`
  (`RestDispatchGuard.php:441-493`) restores regular, sale, both
  dates and the active `_price` verbatim from that snapshot —
  changed dates in the refused request revert too, exact string
  format preserved. Snapshots without exact meta (created-product
  null snapshot, `PricingHooks.php:2182`) fall back to Woo
  `is_on_sale('edit')` parity: sale active only when
  sale < regular and `from <= now <= to`, matching pinned
  `abstract-wc-product.php:1884-1899` boundary semantics exactly
  (from > now or to < now disables; equality stays on sale).
  Own probe P2: future-window deep meta reverts to exact
  regular/sale/`_price`/dates, sale not activated. P3: zero-sale
  fallback reverts `_price '0'` in-window. E live 1a–1d judged
  valid: future + expired padded deep seller cuts exact-revert
  with hash unchanged, lookup onsale 0, one rejection; in-window
  sale stands onsale 1; admin future/expired stands audited
  clear-only with active price = new regular, onsale 0.
  **Closed.**
- **All-stale resync (my r15 §3).** `applySyncedPrice()`
  (`RestDispatchGuard.php:623-651`) dropped the has-current
  gate: non-empty validated rows always resync exact (stale,
  duplicated, poison alike — poison is replaced by the exact
  validated rows, never stands); purge only when validated rows
  are empty. r14/r13 locks flipped accordingly. E live 2a/2b/5
  judged valid: single-child grouped reprice and all-children
  reprice + routine form save resync exact rows + lookup, zero
  audit, seller+admin; poison rows beside legit children resync
  exact. **Closed.** The A/E residual — a parent already purged
  to empty `_price` rows is not healed by a routine save
  (empty-row early exit, `:636-638`; `typeClears` queue gate
  requires retained price meta, `:253-279`) — is judged
  **non-blocking Woo parity**, not a defect: pinned Woo itself
  re-syncs grouped prices only when the children prop changes
  (grouped data store `handle_updated_props`, `:47-53`) and
  variable prices only on `sync_price`, so a routine save
  healing an unsynced parent is behaviour Woo does not have;
  inventing rows there would diverge from Woo and defeat the
  r14 early-exit. The purged state was only ever produced by
  the uncommitted r14 tree, never a deployed store, and a
  children-list change or resync save heals it.
- **syncLookup delegate / zero-sale / missing row (architect).**
  `syncLookup()` (`:528-589`) deletes the `lookup_table` cache
  first, then delegates non-empty rows to Woo's own
  `refresh_product_lookup_table()` via `WC_Data_Store::load('product')`
  + `has_callable` guard (`:596-615`) — exact pinned semantics
  (data store `:1009-1011`, `get_data_for_lookup_table`
  `:2605-2645`: min = first row, max = last, onsale =
  `wc_format_decimal(sale)` truthy and equal to formatted first
  price, so zero sale `'0'` is falsy ⇒ onsale 0; `$wpdb->replace`
  creates a missing row; cache-delete defeats Woo's
  cache-equality skip in `update_lookup_table`). Empty rows and
  no-callable/throwing store hand-write with the same parity
  onsale and update-or-insert (missing row created, null/null
  for empty — the r14 live-proved filter/sort shape, where Woo's
  own writer would store `false`). Delegate failure falls back,
  never leaves the lookup stale. E live 3/4 judged valid:
  zero-sale lookup 0/0 onsale 0, missing lookup row recreated
  500000/500000 onsale 1. **Closed.**
- **QA revert-lookup unit lock.** r15 test 1 asserts the lookup
  write after every revert case; A's mutation M1 (disabling
  `syncLookup` in `revertPriceMeta`) turns targeted r14+r15 red.
  Own targeted run 9/505 green. **Closed.**

## 2. Hunt for new proven seller defects — none proven

Re-enumerated from the WP/Woo seat, with emphasis on the r15
delta seams; no new seller money/purchasability defect proven:

- **Multi-row `_price` revert collapse (latent, residual
  −0.005, not proven seller-reachable).** `priceSnapshot` carries
  only the first `_price` row (`get_post_meta(..., true)`) and
  `revertPriceMeta` writes it with `update_post_meta`, which in
  pinned WP updates **all** rows to that value
  (`wp-includes/meta.php:265-276`). Own probe P1 (WP-faithful
  stubs): rows `['100000','50000']` + snapshot `_price_meta
  '900000'` revert to `['900000','900000']`. But no legitimate
  Woo state reaches it with harm: a synced variable/grouped
  parent carries no regular/sale meta (pinned `sync_price`
  deletes both), and the one seller chain that forces a revert
  on such a parent — padded type + deep prices on a grouped
  parent, final regular/sale rejected as a deep new sale —
  is healed in the same request, because `recordProductRest`'s
  revert is followed by `recordSinglePrice` →
  `applyTypeClear` (`PricingHooks.php:1649-1651`), which
  resyncs the exact validated child rows over the collapsed
  pair. A simple product's duplicate `_price` rows are kept
  identical by every Woo save (same update-all semantics), so
  collapse to the first row is a no-op there; differing rows on
  a simple product require direct DB/importer corruption
  outside any seller surface. Priced as a latent residual; a
  future hardening could snapshot all rows, but it blocks
  nothing.
- **Delegate refreshes every lookup column** (sku, stock,
  rating, tax…) from meta after a guard write. Judged correct:
  Woo's own save updates the same row when those props change,
  and the delegate only runs after the guard changed price
  meta post-save; it cannot resurrect an unjudged price because
  it recomputes from the final stored meta the guard just
  proved. Empty-first-row `_price` (`['', '900000']`) would make
  Woo's `reset()` min `''`, but that state is likewise only
  reachable by corruption — Woo sync deletes then re-adds
  non-empty rows, and `applySyncedPrice` resyncs any
  non-exact stored set beside validated children.
- **Snapshot lifetime.** Product guard snapshots before every
  refusal path and overwrites per save attempt; variation guard
  snapshots only when price/date keys are posted
  (`PricingHooks.php:2085-2092`), which is exactly when a
  post-save revert can trigger; batch items re-snapshot per
  item. No stale-snapshot revert found.
- **Write-surface enumeration unchanged:** wc/v1 fail-closed,
  wc/v2+v3+analytics `_object` judging, wc/v4 behind its flag,
  wc-admin, wc/store/v1 cart/checkout coupon guard,
  wp/v2/product (price meta not REST-registered, product_type
  taxonomy not REST-exposed), wp-abilities/v1 fail-closed for
  non-admin writes, XML-RPC off; classic form, quick/bulk edit
  (no type surface), variation bulk/quick judged, order/refund
  guards, coupon cap guard, CSV importer cap-blocked for
  sellers, duplicate baseline seeded, held/queue actor-bound.
  Admin-only note unchanged: REST `meta_data` price keys beside
  a true type-clear can retain a changed key under the clear
  audit for admins (sellers refused sensitive keys);
  integrity-only, counted in residuals.

## 3. Residuals (unchanged −0.065, plus −0.005 latent)

Abilities guard fail-closes only the `woocommerce/*` prefix
−0.01; REST identity fee/shipping/tax not judged −0.01;
ledger/G2 33 partial, actuals unrecorded, G2 red unsigned
−0.02; held queue 500 dedupe cap −0.01; large classes at frozen
baselines (MetaCapGuard +49/50 headroom 1, PricingHooks now
+20/50 after r15, RestDispatchGuard 1001 lines uncapped, GW8
split debt) −0.01; slug without shortcode check, owner-accepted
−0.005; multi-row revert collapse latent −0.005 (§2).
Deduction table: residuals −0.07 → **9.93/10** (r15 9.83,
delta +0.10: sale-window revert +0.08 and all-stale resync
+0.03 returned, latent collapse −0.005 new, syncLookup/QA
items were architect/QA deductions, not mine).

## 4. Owner items (separate, not code defects)

G2 red and unsigned (session/signatures), T56 coupon-cap
source, T58 operator/real data, GW11 lazy tab-5 limitation,
GW8 split before phase-3 code (incl. RestDispatchGuard
1001-line split/cap), merchant/seller data, push/CI, PHP
coverage measurement. None blocks the checkpoint from this
seat.

## Result

Every r15 synthesis item is verified closed against pinned
Woo semantics (exact `_price`+dates snapshot revert — future
and expired scheduled sales never activate early, in-window
sale stands, zero sale exact; all-stale grouped/variable rows
always resync to the exact validated rows; lookup delegated
to Woo's own refresh with cache-delete, zero-sale onsale
parity and missing-row recreation; revert-path lookup unit
lock mutation-red), suites are green on own runs (688/9167,
targeted 9/505, growth-cap green), and the hunt proved no new
seller defect — the one latent multi-row collapse is
unreachable in a legitimate Woo state and self-heals on the
only seller chain that approaches it. **Score 9.93/10 (delta
+0.10 vs r15). Seller money safe: YES. Commit local incomplete
checkpoint: YES** from the WP/Woo seat, conditional on the
other seats/synthesis confirming zero proven defects overall.
No push; G2 stays red and unsigned.
