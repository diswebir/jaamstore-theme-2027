# Phase 2 confirmation audit r17 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after micro-fix r16 A+C+E.
Read: `plan/BUILD-STATE.md` tail (r16 audit avg 9.71, 5 YES /
3 NO, seller NO dates-only; fix r16 A/C done; E live 32/32,
GW19 spent, gate 0.55, load 7.30), `audit-round-16/synthesis.md`,
`audit-round-16/wp-woo.md` (my r16: 9.93, YES),
`fix-round-16/A.md`, `fix-round-16/E-integration.md`.
Method: code review with file:line evidence against pinned
WooCommerce 11.3.2 / WordPress 7.2 in `~/workspace/wordpress-test`
(read-only), own probe against the shipped guard classes with the
r16 test harness stubs (`/tmp/wpwoo-r17-probe.php`), own suite
runs this session: targeted r14+r15+r16 A **OK (15 tests, 669
assertions)**, full PHPUnit **OK (694 tests, 9331 assertions)**,
growth-cap green (PricingHooks +18/50, MetaCapGuard +49/50,
Panel +29/50), portable PHP 8.4.23 — all matching A/E exactly.
Live WP was not run by this auditor; E's live matrix was judged.
No code edited, nothing committed/pushed; this file is the only
output.

## Score and verdict

- **Score: 9.78 / 10** (r16: 9.93; **delta −0.15**). Both r16
  synthesis code items are verified closed (§1) — they were
  security/merchant deductions, not mine, so they return no
  points here. The hunt proved **one new seller defect** (§2):
  a REST routine save of a grouped/variable parent **without a
  `type` key** never queues the validated-row resync, so a
  draft cheap grouped child (or stale variable rows) stands in
  `_price`, REST `price` and lookup min/max with zero audit,
  while the identical save with `type` posted (and every form
  save) resyncs exact. −0.15. Standing residuals −0.07 (§3).
- **Seller money / purchasability safe: YES** — grouped parents
  are never purchasable (pinned `class-wc-product-grouped.php`
  `is_purchasable() === false`, price html from visible children
  only) and variable checkout charges the variation's own price;
  no unjudged purchasable cut was found, and the dates-only
  activation path is closed exact.
- **Commit local incomplete checkpoint: NO** from this seat —
  the score is above 9.5 but a proven fixable seller defect
  remains (§2), and the governing rule is average above 9.5
  **and** no proven defects. G2 red/unsigned, T56, T58, GW11,
  GW8 remain owner items, separate (§4); no push either way.

## 1. r16 synthesis items — verified closed

- **Padded dates-only sale activation (security §3.1, seller
  NO).** `RestDispatchGuard::reviewPostSaveRest()`
  (`RestDispatchGuard.php:638-712`) triggers on a price diff
  **or a sale-date diff** vs the pre-save snapshot and re-judges
  the window with `PricingHooks::saleDateDecision(final
  regular, final sale, snapshot bounds, final bounds, false,
  confirmed)` (`PricingHooks.php:1466-1500`) — final prices, not
  the null type-clear bounds, same bands as the pre-insert
  no-type path (>20% gap reject, 10–20% confirm, shrink/delay
  pass; expansion = earlier/cleared from or later/cleared to).
  Either decision rejecting/confirming reverts exact via
  `revertPriceMeta()` (`:549-601`: regular, sale, both date
  strings verbatim from the r15 exact-meta snapshot, active
  `_price`, lookup) with **one** `rest_post_save` rejection
  carrying both reason sets and old/new bounds. A true
  conversion clears final prices to null, which
  `saleDateDecision` passes; admins never enter the review
  (`recordProductRest`, `PricingHooks.php:2151-2188`); the
  variation REST record path shares it. Own probe P3 confirms
  the decision shapes (50% future→past reject, 15% confirm,
  expired→extend reject, delay allow). E live 1a–1e/2a/2b judged
  valid: padded batch future→past, expired→extend, empty-clear
  and allowed-regular+dates seller exact-revert (hash unchanged,
  lookup onsale 0, one rejection), admin stands audit-only,
  no-type and Asia/Tehran controls 403 pre-insert. Exact
  non-canonical date-string restore lock (QA M7) is in r16 test
  3; A's mutations M1–M4 turn it red. **Closed.**
- **Empty-row grouped/variable heal (merchant §4).**
  `emptyRowSyncNeeded()` (`RestDispatchGuard.php:373-390`:
  posted type normalizes to grouped/variable **or** persisted
  type already is one, and stored `_price` rows empty) binds a
  heal queue separate from the type-clear purge queue, with the
  same stale rule, in both guards including the routine
  early-return paths (`PricingHooks.php:1590-1656` form,
  `:1972-2070` REST). `applySyncHeal()` (`:430-445`) consumes
  the entry on every attempt, re-proves the final type (a padded
  spelling Woo fell back from drops), and
  `applySyncedPrice()` (`:847-873`) no longer early-exits on
  empty stored rows: non-empty validated rows write exact,
  empty validated rows purge stored rows and leave empty rows
  empty (no invented price, no lookup write); rows Woo wrote
  during the same save are re-proved (children-change draft row
  purged). Lookup/transients follow via `afterPriceRowsChanged`.
  Woo parity checked against pinned sources: grouped sync only
  on children-prop change (grouped data store `:50-54`),
  `update_prices_from_children` writes [min,max] with
  `array_filter` dropping `""`/`"0"` (`:72-101`) — validated
  grouped rows mirror that; variable `sync_price` writes
  DISTINCT visible-child `_price` sorted numeric, `""` skipped,
  `"0"` kept (variable data store `:933-963`) — validated
  variable rows mirror that, re-validating each child as a
  published variation of this parent. E live 3a–3c/4/5a/5b/6
  judged valid: draft-only purge → publish → routine form and
  REST title-only heal exact rows/lookup zero audit seller+admin,
  variable empty heal, empty-validated stays empty, conversion
  poison resync unchanged. **Closed** — for the empty-row shape.
  The non-empty-row REST shape is §2.

## 2. New proven seller defect — REST no-type parent resync bypass

The validated-row resync is queued only by (a) the type-clear
queue, which needs a posted type normalizing to
variable/grouped (`typeClears`, `RestDispatchGuard.php:246-277`),
or (b) the r16 heal queue, which needs **empty** pre-save rows
(`emptyRowSyncNeeded`, `:373-390`). A routine REST save of an
already-grouped/variable parent that omits `type` queues
neither when rows are non-empty: `guardProductRest` routine
path (`PricingHooks.php:2011-2023`) binds only the empty-row
heal, and the priced path binds heal on the same empty-row
condition (`:2054-2056`). Form saves always post `product-type`,
so they always queue the type-clear resync for a priced parent;
REST sellers simply omit the key.

Own probe (shipped classes, r16 harness, seller caps):

- **P1 grouped draft child.** Parent grouped, published children
  900,000/950,000, rows `["900000","950000"]`. Seller REST
  `PUT /wc/v3/products/{id}` with only
  `grouped_products=[pub900, pub950, draft50k]` — pinned Woo
  sets children when grouped (`class-wc-rest-products-
  controller.php:1143-1145`) and its raw grouped sync
  (children prop changed) writes min/max over **all** `_children`
  ids with no status check (grouped data store `:72-101`), i.e.
  rows `["50000","950000"]` + lookup min 50000. Guard queued
  heal `[]`, type-clear `[]`; after `recordProductRest` the
  final `_price` is still `["50000","950000"]`, audit `[]`,
  no lookup correction. The parent sorts/filters and reports
  REST `price` as 50,000 while its only viewable/buyable
  children are 900,000+ — exactly the r14 security §3.1
  validated-rows violation, reached here without any conversion
  or clear audit to hide behind.
- **P2 control.** Identical request plus `type=grouped`:
  type-clear queued, final rows resync exact
  `["900000","950000"]`, lookup 900000/950000 onsale 0. The
  policy exists; omitting `type` bypasses it.
- **P4 variable stale rows.** Variable parent rows
  `["50000","950000"]` beside published variations
  900,000/950,000; seller REST title-only update, no `type`:
  heal `[]`, type-clear `[]`, final rows unchanged stale,
  audit `[]`. The r15 all-stale resync and r16 heal both miss
  this shape on REST (form routine save resyncs).

Impact is bounded and stated plainly: no purchasable price
moves (grouped parent unpurchasable, display html visible-only;
variable checkout uses the variation price), so seller money
stays safe — but price-filter/sort, REST `price` and lookup
min/max carry a seller-planted draft/stale price indefinitely,
with no audit, on the primary REST surface. That is the same
filter/REST-price integrity class as the r16 merchant heal
blocker, in the opposite direction, and it is one ordinary
seller request. **Proven, fixable, blocking.**

Fix direction (for the fix round, not done here): queue the
validated resync on routine REST saves of a persisted
grouped/variable parent regardless of posted `type` — at
minimum when `grouped_products` is present (children change,
the P1 shape), and for the P4 shape whenever the persisted
type is grouped/variable, reusing the heal queue/`applySyncHeal`
semantics (exact validated rows + lookup, zero audit, final
type re-proved, stale rule preserved). Price the child-scan
cost on every such routine save (chunk-primed 250, as A noted
for the empty-row heal) or bound it to children-key/price-key
saves with the P4 stale shape explicitly decided. Locks:
seller+admin P1/P4 shapes, type-posted control unchanged,
empty-validated stays empty, conversion poison unchanged;
E live: REST grouped_products draft-child add and variable
stale title-only, seller+admin, exact rows/lookup, zero audit.

Other hunt results — no further proven seller defect:

- **Multi-row `_price` revert collapse** (my r16 §2 latent,
  −0.005 in residuals): reachability unchanged by r16 — the
  only seller chain forcing a revert on a multi-row parent
  still resyncs exact validated rows in the same request via
  the type-clear queue; dates-only on a retained-meta-free
  parent passes `saleDateDecision` on null final prices and
  never reverts. Still not reachable in a legitimate Woo state
  with harm.
- **Heal surfaces**: quick/bulk edit and child-publish do not
  queue the heal (parent form/REST routine save does). Woo
  itself never heals on those surfaces either; judged residual
  parity, not a second defect — but if the §2 fix widens the
  queue, binding quick/bulk shutdown `recordSinglePrice` paths
  is the same one-line seam.
- **Dates-only variants**: sale-only (regular null) expansion
  passes `saleDateDecision`, but pinned `is_on_sale('edit')`
  requires regular > sale (`abstract-wc-product.php:1884-1899`)
  and Woo writes `_price` = regular, so nothing becomes
  purchasable; nested `variations[]` in product REST is IDs
  only in v3; meta_data date keys are sensitive-refused for
  sellers; batch items re-snapshot per item; confirm-band
  padded activation stands only with second confirm + reason
  and is audited under the type-clear pair. No bypass found.
- **Write-surface enumeration unchanged**: wc/v1 fail-closed,
  wc/v2+v3+analytics `_object` judging, wc/v4 behind its flag,
  wc-admin, wc/store/v1 cart/checkout coupon guard,
  wp/v2/product, wp-abilities/v1 fail-closed for non-admin
  writes, XML-RPC off; classic form, quick/bulk edit, variation
  bulk/quick judged, order/refund guards, coupon cap guard,
  CSV importer cap-blocked for sellers, duplicate baseline
  seeded, held/queue actor-bound.

## 3. Residuals (−0.07 standing, −0.15 new defect)

Abilities guard fail-closes only the `woocommerce/*` prefix
−0.01; REST identity fee/shipping/tax not judged −0.01;
ledger/G2 33 partial, actuals unrecorded, G2 red unsigned
−0.02; held queue 500 dedupe cap −0.01; large classes at frozen
baselines (MetaCapGuard +49/50 headroom 1, PricingHooks +18/50,
RestDispatchGuard now 1222 lines uncapped after r16
displacement, GW8 split debt) −0.01; slug without shortcode
check, owner-accepted −0.005; multi-row revert collapse latent
−0.005. Deduction table: residuals −0.07, §2 defect −0.15 →
**9.78/10** (r16 9.93, delta −0.15; r16 fixes were other
seats' deductions).

## 4. Owner items (separate, not code defects)

G2 red and unsigned (session/signatures), T56 coupon-cap
source, T58 operator/real data, GW11 lazy tab-5 limitation,
GW8 split before phase-3 code (incl. RestDispatchGuard
1222-line split/cap), merchant/seller data, push/CI, PHP
coverage measurement. None blocks or unblocks the checkpoint
from this seat; §2 does.

## Result

Both r16 synthesis code items are verified closed against
pinned Woo semantics (padded dates-only activation re-judged
on the post-save date diff with exact revert incl. verbatim
date strings, one rejection, admin stands, controls refused
pre-insert; empty-row grouped/variable heal on routine form
and REST saves with exact validated rows/lookup, zero audit,
empty-validated stays empty), suites are green on own runs
(694/9331, targeted 15/669, growth-cap green), and E's live
matrix is judged valid. The hunt proved one new seller defect:
a REST routine save of a grouped/variable parent without a
`type` key queues no validated resync when rows are non-empty,
so a draft cheap grouped child added via `grouped_products`
(or stale variable rows) stands in `_price`, REST `price` and
lookup min/max with zero audit, while the type-posted control
resyncs exact (own probe P1/P4 vs P2). **Score 9.78/10 (delta
−0.15 vs r16). Seller money safe: YES. Commit local incomplete
checkpoint: NO** from the WP/Woo seat until the REST no-type
parent resync is queued and locked. No push; G2 stays red and
unsigned.
