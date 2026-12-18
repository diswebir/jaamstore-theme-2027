# Phase 2 confirmation audit r15 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after fix-round-14 A+C+E.
Read: `plan/BUILD-STATE.md` tail, `audit-round-14/synthesis.md`,
`audit-round-14/wp-woo.md` (my r14: 9.92, NO, padded REST trim),
`fix-round-14/A.md`, `fix-round-14/E-integration.md`.
Method: code review with file:line evidence against WooCommerce
11.3.2 / WordPress 7.2 source in `~/workspace/wordpress-test`
(read-only), own probe against the shipped guard classes
(`/tmp/wpwoo-r15-probe.php`), own suite runs this session:
targeted `Phase2FixRound14ATest` **OK (5 tests, 324 assertions)**
and full PHPUnit **OK (684 tests, 8986 assertions)**, portable
PHP 8.4.23 — matching E exactly. Live WP was not run by this
auditor; E's live matrix was judged. No code edited, nothing
committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.83 / 10** (r14: 9.92; **delta −0.09**). The r14
  padded-trim defect is verified closed (+0.02 returned, §1),
  and the synthesis child-set / stale-resync / lookup / large-N
  items are verified closed as far as they were specified (§1).
  But the hunt found **two new proven defects**: (§2, −0.08,
  seller money) the deep-cut backstop revert writes the sale
  price as the active `_price` regardless of the sale window,
  so a seller padded-type deep cut against a product with a
  **future or expired** scheduled sale activates that sale
  price immediately, purchasable, under a rejection audit; and
  (§3, −0.03, display/filter integrity) the stale-row resync
  still purges **all** `_price` rows when no stored row is
  current — the single-child grouped reprice (and both-extremes
  reprice) plus routine parent save deletes the display price
  and nulls the lookup instead of resyncing to the exact
  validated rows. r13/r14 residuals −0.065 stand (§4).
- **Seller money / purchasability safe: NO** — §2 is a seller
  path to an unjudged purchasable cut (bounded by an approved
  scheduled sale price, but activated outside its window).
- **Commit local incomplete checkpoint: NO** — standing rule is
  average > 9.5 **and** no proven defects; §2 and §3 are both
  proven and fixable. G2 red/unsigned, T56, T58, GW11 remain
  owner items, separate (§5); no push either way.

## 1. r14 synthesis items — verified closed

- **Padded REST type trim (my r14 §2).** `clearTypeClearProps`
  now gates on `strtolower((string) $postedType)` only
  (`RestDispatchGuard.php:565-569`), exactly Woo's factory
  classname converting set. Own probe P3 against the shipped
  class: `" variable"`, `"variable\t"`, `"variable."` leave
  regular/sale/price/date props standing; `"VARIABLE"` clears.
  E live 3a (allowed-band props + dates stand exact, audit-only
  `rest_type_clear` + `_dates`, lookup 475000) and 3b (deep
  padded seller cut reverted by the backstop, lookup reverted
  with it) judged valid. **Closed** — for an in-window sale;
  the out-of-window revert is §2.
- **Child-set validation / visible+published semantics.**
  `syncedPriceRows` (`RestDispatchGuard.php:640-732`) mirrors
  the pinned stores: variable = DISTINCT `_price` values of
  `get_visible_children()` (published variations, minus
  out-of-stock when hide-OOS is on — `read_children`,
  variable data store `:178-238`), sorted numeric, empty
  skipped, `"0"` kept (variable `sync_price` `:933-978`), each
  visible id re-validated as a published `product_variation`
  of this parent, so filter-injected private/fake/wrong-parent
  ids cannot legitimise a row; grouped = exact `[min, max]`
  (single priced child twice, `""`/`"0"` filtered — grouped
  `update_prices_from_children` `:72-110`) over published,
  parentless `product` children only. The draft/private
  grouped exclusion is correct against the storefront:
  grouped display iterates `get_primed_visible_children()`
  filtered by `is_viewable()` (published, or edit-cap holder;
  grouped class `:94-129`, abstract `:1811-1817`), so a
  draft/private/trash/pending/future child is not viewable or
  buyable publicly and its cheap row must not stand; a
  published catalog-hidden child **is** viewable in grouped
  display and is correctly included. Grouped child price =
  first `_price` row matches Woo's `get_price('edit')` prop
  read (first meta row, data store `:453-506`) for
  simple/variable/grouped/external children alike. E live
  1a–1f (draft-cheap grouped resync/purge, private variation
  resync/purge, legit rows stand, seller+admin) judged valid.
  **Closed.**
- **Stale grouped resync (partial).** `applySyncedPrice`
  (`:464-505`): exact rows stand; rows containing at least one
  current synced value resync to the exact current rows with
  `woocommerce_updated_product_price` + transient clear;
  regular/sale/dates keep the per-key snapshot purge. E live 2
  (child 900k→1,000k + routine parent form save → rows/display/
  lookup 950000/1000000, zero audit, seller+admin) and 5
  (poison purge, duplicate+poison resync) judged valid.
  **Closed as specified** — the no-current-value remainder is
  §3.
- **Lookup min/max (E live-found seam).** `syncLookup`
  (`:432-462`) rewrites `wc_product_meta_lookup`
  min = first row, max = last row, onsale = sale equals first
  row, empty rows → null/null, update-only, cache deleted —
  parity with Woo `get_data_for_lookup_table` (data store
  `:2605-2645`: `reset`/`end` of the `_price` rows, onsale on
  formatted sale == formatted first price; the guard's raw
  string compare matches because `wc_format_decimal` without
  `$dp` does not trim trailing zeros). Rows reaching it are
  exact-sorted (variable numeric sort, grouped `[min, max]`)
  or a single reverted row, so first/last is min/max. Called
  from `applyTypeClear` on change (`:408`) and from
  `revertPriceMeta` (`PricingHooks.php:2217`). E live re-probe:
  every lookup exact or null, never the cheap row. **Closed**
  as a lookup writer — what `revertPriceMeta` feeds it in §2
  is the defect, not the lookup write.
- **Large-N.** Child ids deduped, self/≤0 dropped, post + meta
  caches primed in chunks of 250, `array_flip` membership,
  early exits on empty REST price prop and empty stored rows,
  child set never sliced (`:677-694`, `:474-476`, `:575-585`).
  Unit counter locks (grouped 1001 max-last, variable 601,
  duplicate ids prime once, early exits prime zero) and E live
  4 (601 children, cold apply 46 queries total, exact rows +
  lookup) judged valid. **Closed.**

## 2. NEW proven seller defect: backstop revert activates an out-of-window sale price (−0.08, money)

`PricingHooks::revertPriceMeta` (`PricingHooks.php:2193-2218`)
restores regular/sale meta from the snapshot and then writes
the **active** `_price` as `$snapshot['sale_price'] ??
$snapshot['regular_price']` (`:2208-2215`) — unconditionally,
with no sale-window check. Woo's own save computes the active
price through `is_on_sale('edit')` (abstract `:1884-1899`:
sale < regular **and** `date_on_sale_from <= now <=
date_on_sale_to`), writing `_price = regular` outside the
window (data store `handle_updated_props` `:909-937`). The
snapshot (`WooPriceRepository::currentRow`) carries no
`_price` and no dates, so the revert cannot reproduce the
pre-save active price for a scheduled sale.

Seller chain, all steps already audited individually: product
regular 1,000,000, sale 500,000, sale window **next month**
(admin-scheduled or seller-confirmed), active `_price`
1,000,000, not on sale. Seller REST batch
`{id, type:" variable", regular_price:100000, sale_price:50000}`:
judged/audited as a type-clear to null (normalizeType parity),
props stand (padded spelling, §1), Woo falls back to simple
and writes the deep prices with `_price = 100000` (future
window ⇒ not on sale), then `recordProductRest`
(`PricingHooks.php:2132-2169`) re-judges final vs snapshot,
rejects, and reverts — writing `_price = 500000` and, via the
r14 E `syncLookup`, lookup min/max 500000, onsale 1. The
product is now purchasable at 500,000 a month early, under a
`price_single_rejected` / `rest_post_save` audit that claims
the cut was refused. `wc_scheduled_sales` does not repair it:
starting-sales requires `date_from < now` (data store
`:1480-1508`), so the early price stands until the window
opens. The expired-window variant (sale ended, `_price` back
to regular) reactivates the sale price the same way, bounded
only by the next ending-sales cron run (`:1527-1545`).

Own probe P2 (shipped `PricingHooks::revertPriceMeta` via
reflection, future dates in meta, deep-cut meta in place):

```
P2 revert future-sale: meta = {"_regular_price":"1000000",
"_sale_price":"500000","_price":"500000",
"_sale_price_dates_from":"<now+30d>","_sale_price_dates_to":"<now+31d>"}
lookup = {"min_price":"500000","max_price":"500000","onsale":1,...}
```

E live 3b probed the padded deep revert only with an
in-window dated product, where sale-as-active is correct; no
future/expired case exists in the r14 test matrix. Harm is
bounded by the approved sale price (the seller cannot invent
the 500,000), but activating it outside its window is an
unjudged purchasable cut of exactly the kind the backstop
exists to prevent. Deduction −0.08.

Fix direction (not applied here): revert must restore the
pre-save active price — snapshot `_price` (and sale dates)
in `guardProductRest`, or compute effective price with
`is_on_sale` parity from persisted dates + snapshot
regular/sale (sale only when sale < regular and
from ≤ now ≤ to). Regressions: padded deep seller batch
against future-window and expired-window products → `_price`
and lookup back to regular, onsale 0, one rejection row;
in-window case unchanged (E live 3b shape); E live re-probe
both windows.

## 3. NEW proven defect: all-stale rows purge instead of resync (−0.03, integrity)

`applySyncedPrice` resyncs only when at least one stored row
is a current synced value (`$hasCurrent`,
`RestDispatchGuard.php:486-500`); rows with no current value
purge even when the validated expected rows are non-empty.
A's rationale — all-stale is "indistinguishable from poison"
(`fix-round-14/A.md` §2, locked in
`Phase2FixRound14ATest::testStaleGroupedRoutineSaveResyncs`)
— does not hold: the expected rows are computed from
validated children either way, so resyncing replaces poison
**and** stale rows with the exact truthful rows; the
has-current gate adds no safety, it only chooses deletion
over the exact price. The realistic shapes are not exotic:
a grouped parent with a **single** published child repriced
900,000 → 1,000,000 (judged on the child save; grouped
parents get no reverse sync from a child save in Woo), then
any routine parent form save (product-type always posted,
`_price` non-empty ⇒ type-clear queued) — Woo does not
re-sync (children prop unchanged), the guard purges both
rows, display price vanishes, lookup nulls. Same for two
children both repriced, and for a variable parent whose
variations all repriced since sync. This is the r14 security
§3.2 defect ("stale grouped rows purged on routine save")
surviving in the all-stale shape; E live 2 probed only the
one-of-two-children shape.

Own probe P1/P1b (shipped `RestDispatchGuard`, validated
published children, queued routine save):

```
P1  single-child all-stale grouped: parent _price rows = null
    lookup = {"min_price":null,"max_price":null,"onsale":0,...}
P1b both-children all-stale grouped: parent _price rows = null
    lookup = {"min_price":null,"max_price":null,"onsale":0,...}
```

No money gain (price deleted, children still buyable at
their own prices); it is storefront display/filter integrity
and a silent data loss on a legitimate save. Deduction −0.03.

Fix direction (not applied here): resync whenever expected
rows are non-empty (drop the has-current gate); purge only
when expected is empty. The locked poison-only expectation
changes accordingly: poison rows beside legit children resync
to the exact legit rows (poison still never stands), poison
with no valid children still purges. Regressions:
single-child grouped reprice + routine save, both-children
reprice, all-variations repriced, poison-only with/without
valid children; E live single-child grouped probe.

## 4. Remaining write-surface enumeration + unchanged residuals

Re-enumerated from the WP/Woo seat; no other unguarded seller
write surface found beyond §2: wc/v1 fail-closed, wc/v2+v3+
analytics `_object` judging, wc/v4 behind its flag, wc-admin,
wc/store/v1 cart/checkout coupon guard, wp/v2/product (price
meta not REST-registered, product_type taxonomy not
REST-exposed), wp-abilities/v1 fail-closed for non-admin
writes, XML-RPC off; classic form, quick/bulk edit (no type
surface), variation bulk/quick judged, order/refund guards,
coupon cap guard, CSV importer cap-blocked for sellers,
duplicate baseline seeded, held/queue actor-bound. Admin-only
note unchanged: REST `meta_data` price keys beside a true
type-clear can retain a changed key under the clear audit for
admins (sellers refused sensitive keys); integrity-only,
counted in residuals.

Unchanged r14 residuals (−0.065): abilities guard fail-closes
only the `woocommerce/*` prefix −0.01; REST identity
fee/shipping/tax not judged −0.01; ledger/G2 33 partial,
actuals unrecorded, G2 red unsigned −0.02; held queue 500
dedupe cap −0.01; large classes at frozen baselines
(MetaCapGuard +49/50 headroom 1, PricingHooks +48 after E,
RestDispatchGuard 850 lines uncapped, GW8 split debt) −0.01;
slug without shortcode check, owner-accepted −0.005.

Deduction table: §2 out-of-window sale activation −0.08, §3
all-stale purge −0.03, §4 residuals −0.065 → **9.83/10**
(r14 9.92, delta −0.09: padded trim +0.02 returned, §2 −0.08
and §3 −0.03 new).

## 5. Owner items (separate, not code defects)

G2 red and unsigned (session/signatures), T56 coupon-cap
source, T58 operator/real data, GW11 lazy tab-5 limitation,
GW8 split before phase-3 code, merchant/seller data, push/CI,
PHP coverage measurement. None of these is the blocker;
§2 and §3 are.

## Result

Every r14 synthesis item is verified closed against Woo's
sync semantics (validated visible/published children with
exact variable-distinct / grouped-[min,max] rows, stale
partial resync, lookup min/max/onsale following the final
rows, padded REST spellings standing audit-only with the
deep-cut backstop intact, large-N chunked priming with exact
rows), and suites are green (684/8986 own run). But two new
proven defects block the checkpoint: the backstop revert
activates a future/expired scheduled sale price as the
purchasable `_price` (seller padded deep cut, rejection audit
notwithstanding), and all-stale synced rows still purge
wholesale on a routine save instead of resyncing to the
exact validated rows. **Score 9.83/10 (delta −0.09 vs r14).
Seller money safe: NO. Commit checkpoint: NO** until the
revert restores the true active price and the resync gate
drops, each with regressions + E live re-probe. No push; G2
stays red and unsigned.
