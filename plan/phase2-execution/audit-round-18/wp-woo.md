# Phase 2 confirmation audit r18 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after micro-fix r17 A+C+E.
Read: `audit-round-17/wp-woo.md` (my r17: 9.78, seller YES,
commit NO on P1/P4), `audit-round-17/synthesis.md`,
`fix-round-17/A.md`, `fix-round-17/E-integration.md` (PHPUnit
701/9550, live 41/41). Method: code review with file:line
evidence against pinned WooCommerce 11.3.2 in
`~/workspace/wordpress-test` (read-only), own probe against the
shipped guard classes with the r17 test harness
(`/tmp/wpwoo-r18-probe.php`), own suite runs this session:
targeted r17 A **OK (7 tests, 218 assertions)**, full PHPUnit
**OK (701 tests, 9550 assertions)**, growth-cap green
(PricingHooks +43/50, MetaCapGuard +49/50, Panel +29/50),
portable PHP 8.4.23 — matching A/E exactly. Live WP was not run
by this auditor; E's live matrix was judged. No code edited,
nothing committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.75 / 10** (r17: 9.78; **delta −0.03**). The r17
  synthesis sync item is verified closed on every named update
  surface (§1), returning the −0.15. The hunt proved **two new
  shapes of the same defect class** (§2): a REST **create** of a
  grouped parent never queues the sync (pre-insert id is 0), so
  Woo's raw create sync plants a draft child's price in
  `_price`/lookup/REST `price` seller+admin with zero audit; and
  a variation save under a grouped parent re-poisons exact rows
  at shutdown via Woo's deferred parent sync, which no guard
  re-proves. −0.15. The P1 PUT response body still carrying the
  pre-sync price is judged a proven minor defect, not acceptable
  residual (§3). −0.03. Standing residuals −0.07 (§4).
- **Seller money / purchasability safe: YES** — grouped parents
  are never purchasable (pinned `class-wc-product-grouped.php`
  `is_purchasable() === false`, price html from visible children
  only), variable checkout charges the variation's own price,
  and the orphan variation under a grouped parent (§2) is a new
  seller-priced product, not a cut to an existing purchasable
  price. Filter/sort, REST `price` and lookup integrity: **NO**.
- **Commit local incomplete checkpoint: NO** from this seat —
  score above 9.5 but proven fixable seller defects remain
  (§2, §3), and the governing rule is average above 9.5 **and**
  no proven defects. G2 red/unsigned, T56, T58, GW11, GW8+GW21
  remain owner items, separate (§5); no push either way.

## 1. r17 synthesis sync item — verified closed (update surfaces)

- **Unified queue.** `RestDispatchGuard::syncNeeded(id,
  postedType)` (`RestDispatchGuard.php:384-399`): posted type
  normalizing to grouped/variable, or (missing/empty posted
  type) persisted type grouped/variable — regardless of empty,
  stale or poisoned stored rows. Explicit non-parent posted
  type fast-rejects with no taxonomy read. `applySyncHeal`
  (`:444-459`) consumes the entry on every attempt, re-proves
  the final type, writes exact validated rows + lookup via
  `applySyncedPrice` (`:870-896`), zero audit, empty-validated
  stays empty / purges poison to empty. `applyTypeClear`
  (`:510-548`) consumes the sync entry in the same record
  moment — one child scan, retained-meta purge stays on the
  type-clear queue alone.
- **Every named surface binds it.** Form routine + priced
  branches (`PricingHooks.php:1602`, `:1641`, applied in
  `recordSinglePrice` `:1658-1661` after type-clear); REST
  routine incl. no-type `grouped_products`/title-only (`:2046`)
  and priced-allowed (`:2081`), applied via `recordProductRest`
  → `recordSinglePrice` **after** the post-save review, so a
  review revert's single-row `_price` is re-proved exact by the
  sync in the same request; quick-edit and bulk-edit bind at
  guard entry in every branch (`:1840`, `:1894`) with a shutdown
  record (title/status, non-price, price-refused alike; simple
  products queue/register nothing). Seller+admin parity
  throughout — filter/REST truth is not a price decision.
- **P1/P4 closed.** Own probe batch-item shape and E live 1–3
  judged valid: seller+admin no-type `grouped_products=
  [900k,950k,draft50k]` → rows `["900000","950000"]`, lookup
  900000/950000 onsale 0, zero audit, GET price 900000; variable
  stale title-only no-type → exact; grouped stale title-only →
  exact. Quick/bulk heal/resync (E live 4–8: draft-purge →
  publish → quick title heal, bulk non-price stale, bulk
  variable empty, bulk/quick price-refused heal with refusal as
  the only audit) and child-reprice resync on form/REST/quick/
  bulk seller+admin (E live 9) judged valid; empty-validated
  stays empty on quick/bulk/REST (E live 10); simple routine
  queues nothing (E live 11); padded dates-only / form heal /
  type-clear regressions unchanged (E live 12). **Closed** — for
  saves of a persisted parent. Create is §2.
- **Woo parity.** Grouped validated rows are exactly [min,max]
  of published, parentless `product` children, `""`/`"0"`
  dropped, single child duplicated — mirroring pinned grouped
  `update_prices_from_children` (data store `:72-101`) minus its
  missing status check, which is the whole point. Variable
  validated rows are DISTINCT `_price` of visible children
  sorted numeric, `""` skipped, `"0"` kept — mirroring pinned
  variable `sync_price` (`:933-963`), each visible id
  re-validated as a published variation of this parent. Child
  post caches primed chunked 250, meta only for validated
  children (`RestDispatchGuard.php:1036-1160`).
- **Ordering: RestSaleDates flush vs sync.** Fixed correctly.
  `queueExactRestore` (`RestSaleDates.php:355-386`) captures
  `price=null` for a persisted grouped/variable parent (term
  first, product fallback), so `flushExactRestore` (`:396-435`,
  priority 999 on the save hooks and shutdown) restores sale
  dates exact but never touches the multi-row `_price` the sync
  owns — form sync at record priority 99 then flush 999, quick/
  bulk sync at shutdown 10 then flush shutdown 999, either order
  safe for rows. Woo's deferred parent sync (shutdown 10,
  registered at init) runs before the guard's shutdown sync
  (same priority, later registration), so a quick/bulk save
  re-proves after Woo's raw sync too. E live 7 (quick-refused
  rows/lookup/dates exact) judged valid. **Closed.**

## 2. New proven seller defects — create and variation-deferred shapes

### 2.1 REST create of a grouped parent never queues the sync

`syncNeeded` returns false for `id <= 0`
(`RestDispatchGuard.php:391`), and on REST create the
pre-insert product object has id 0: `guardProductRest`
(`PricingHooks.php:1999-2089`) binds the sync queue against id
0 in both the routine branch (`:2046`) and the priced branch
(`:2081`), queueing nothing. Woo then saves: prepare sets
children when grouped (`class-wc-rest-products-controller.php
:1143-1145`), the grouped data store create force-writes
`_children` and `handle_updated_props` runs the raw
`update_prices_from_children` over all `_children` ids with no
status check (grouped data store `:33-54`, `:72-101`; CPT store
create `:205-260`). `recordProductRest` (`:2176-2214`) knows the
real id and the creating flag but binds no sync before
`recordSinglePrice`, so nothing re-proves the rows.

Own probe (shipped classes, r17 harness): seller **and** admin
`POST /wc/v3/products {type:grouped, status:publish,
grouped_products:[pub900k, pub950k, draft50k]}` → guard allowed,
sync queue `[]`, final rows `["50000","950000"]`, audit `[]`.
The published parent sorts/filters and reports REST `price`
50,000 while its only viewable/buyable children are 900,000+ —
P1 verbatim, reached by creating instead of updating. Batch
create items take the same path per item (pinned
`batch_items` calls `create_item`/`update_item` per item,
`class-wc-rest-controller.php:209-330`), as does wc-analytics,
which re-registers the v3 controllers. A grouped create with
only draft children likewise stands empty-rowed with no heal
queued. Form create is safe (auto-draft id > 0 binds and
records); duplicate is safe on publish (§4) because every
publish surface binds. **Proven, fixable, blocking.**

Fix direction (for the fix round, not done here): in
`recordProductRest`, when creating (or whenever the pre-insert
id was 0) and the final persisted type is grouped/variable,
bind the sync queue for the real id before `recordSinglePrice`
— same validated apply, zero audit, final type re-proved.
Locks: seller+admin REST create grouped with draft child exact
rows/lookup zero audit, batch create item, draft-only create
stays empty, variable create unchanged; E live same shapes.

### 2.2 Variation save under a grouped parent re-poisons at shutdown

Pinned Woo variation prepare sets `parent_id` from the route
with no parent-type check
(`class-wc-rest-product-variations-controller.php:210-220`), so
`POST /wc/v3/products/{grouped_id}/variations` creates a
published variation under a grouped parent. Own probe: seller
create at 50,000 allowed, zero audit, no parent sync queued —
the price itself is a new-product price (substitute guard
judged it), and the variation never enters grouped `_price`
(not in `_children`; validated grouped rows exclude variations),
so no money harm there. The defect is the side effect: every
variation save/delete defers a parent sync
(`abstract-wc-product.php:1719-1726` `maybe_defer_product_sync`
→ shutdown `do_deferred_product_sync`, `class-wc-post-data.php
:43`, `:114-145`), and for a grouped parent that is the raw
`update_prices_from_children` over `_children` including any
draft child (`class-wc-product-grouped.php:244-256`).
`guardVariationRest`/`recordProductRest` bind no parent sync
queue, so nothing re-proves after it. Sequence: grouped parent
exact rows with a draft 50k child still listed in `_children`
(the P1 update shape leaves it listed) → seller creates/updates/
deletes any variation under it → shutdown raw sync writes rows
`["50000","950000"]` + lookup min 50000, zero audit, standing
indefinitely. Variable parents are safe here: deferred variable
sync is DISTINCT visible-child rows, validated parity.
**Proven by code chain + probe, fixable, blocking.**

Fix direction: bind the parent sync queue on variation
guard/record when the parent is grouped (variable too, for
uniformity), applied at shutdown after Woo's deferred sync
(priority > 10), zero audit; or refuse variation writes whose
parent is not variable. Locks: variation create/update under
grouped with draft child listed → rows/lookup exact zero audit
seller+admin; variable variation save unchanged; E live same.

## 3. Residual judged: P1 PUT response body pre-sync price — defect

E disclosed: the P1 PUT response body carries `price: 50000`
while stored rows/lookup are exact and a subsequent GET returns
900000. Mechanism verified in pinned Woo: `save_object` returns
a re-read object whose price prop is the raw-synced 50000
(`class-wc-rest-crud-controller.php:163-180`), the insert action
then runs the guard sync against meta only, and
`update_item` prepares the response from that same object
(`:245-268`) — the guard never refreshes the object's price
prop. Batch update items and wc-analytics inherit it per item;
the §2.1 create response likewise reports the planted price,
there matching storage until fixed.

Judgment: **proven minor defect, not acceptable residual.** A
PUT/batch response is the updated resource representation on
the primary seller surface; returning 50,000 for a resource
that is 900,000 in storage, lookup and the next GET is a wrong
API answer a seller client can act on, and it is cheaply
fixable in the same seam (after the sync in `recordProductRest`,
refresh the product object's price prop from the final stored
rows — min row or empty — before Woo prepares the response).
No stored/filter/checkout effect, hence −0.03, not −0.15; but
under the no-proven-defects rule it blocks the checkpoint
alongside §2 and must be locked (PUT + batch item response
price exact seller+admin, E live).

## 4. Other hunt results — no further proven seller defect

- **Batch REST grouped_products (update):** per-item
  create/update through the same guard+record; own probe
  no-type batch item resyncs exact zero audit. Batch create is
  §2.1. Crafted batch money/date types still refused pre-dispatch
  suffix-anchored across namespaces (`RestDispatchGuard.php
  :172-187`).
- **wc/v1:** seller product/coupon writes incl. batch and
  nested variations fail-closed 403 (`:155-167`, case-insensitive
  route match). Admin wc/v1 grouped routine/create writes raw
  sync unjudged — admin-only, same trusted-actor class as admin
  direct meta; residual, not a seller defect.
- **wc-analytics:** re-registers the v3 product/variation
  controllers, so pre-insert/insert hooks, guard and sync all
  fire identically; create shape is §2.1, response shape §3.
- **Abilities:** non-admin `woocommerce/*` write abilities
  fail-closed, readonly enumerated (`:125-145`); pinned schema
  does expose `grouped_products` on product create/update
  (`ProductAbilityTrait.php` mutation schemas), so an **admin**
  ability save raw-syncs unjudged — admin-only residual as wc/v1.
  Seller routine grouped/variable ability save: refused.
- **CSV import:** Woo importer ajax requires `edit_products`
  **and** `import` (pinned `class-wc-admin-importers.php:62`);
  the seller closed cap list has no `import`
  (`CapabilityMatrix.php:33-54`), so seller CSV parent sync is
  cap-blocked. Admin CSV grouped import/update raw-syncs —
  admin-only residual. The jaam price-batch CSV handler is
  judged separately, unchanged.
- **Duplicated product:** duplicate is always draft (pinned
  `class-wc-admin-duplicate-product.php:134-201`, clone save
  raw-syncs grouped rows incl. draft children, variable children
  duplicated), baseline seeded by `recordDuplicateBaseline`
  (`PricingHooks.php:2223-2252`); every publish path (form,
  REST status, quick status, bulk status) binds the sync, so
  poison/stale rows never reach the published filter. No defect.
- **Grouped child via variation endpoints:** covered in §2.2
  (orphan variation allowed, no grouped-row entry, deferred-sync
  re-poison is the defect). Updating a grouped simple child
  through the variation route cannot match (child `post_parent`
  is 0, route parent differs). Moving a variation between
  parents leaves the old variable parent to Woo's deferred
  DISTINCT sync — exact parity.
- **meta_data `_price` direct on parent:** seller refused 403
  pre-insert, audited (`PRODUCT_SENSITIVE_META`
  `PricingHooks.php:691-695`, recursive + id-form
  `sensitiveMetaKeys` `:709-744`); own probe confirms. Admin
  meta_data `_price` on a grouped parent: routine bind resyncs
  exact rows/lookup zero audit (own probe). Seller meta_data
  `_children` is not sensitive but the routine sync validates
  the persisted list, draft/private/variation ids excluded.
  Case-variant keys are inert (WP meta keys case-sensitive, Woo
  reads `_price` exact).
- **Conversion away (grouped/variable → simple, explicit
  `type=simple`):** sync fast-rejects, price decision judges any
  posted price; no unjudged purchasable cut found. Child
  publish/reprice alone still does not sync the grouped parent
  (Woo parity, accepted residual; next routine parent save on
  any named surface resyncs exact).

## 5. Residuals and owner items

Residuals −0.07 standing: abilities guard fail-closes only the
`woocommerce/*` prefix −0.01; REST identity fee/shipping/tax
not judged −0.01; ledger/G2 33 partial, actuals unrecorded, G2
red unsigned −0.02; held queue 500 dedupe cap −0.01; large
classes at frozen baselines (MetaCapGuard +49/50 headroom 1,
PricingHooks +43/50 headroom 7, RestDispatchGuard 1260 lines
uncapped, GW8 split debt) −0.01; slug without shortcode check,
owner-accepted −0.005; multi-row revert collapse latent
−0.005. Admin-only raw surfaces (wc/v1, abilities, CSV grouped
sync) are inside the abilities/large-class residual class, not
double-counted. Deduction table: residuals −0.07, §2 defects
−0.15, §3 response defect −0.03 → **9.75/10** (r17 9.78,
delta −0.03; r17 fix returned +0.15, new shapes cost −0.18).

Owner items, separate, not code defects: G2 red and unsigned
(session/signatures), T56 coupon-cap source, T58 operator/real
data, GW11 lazy tab-5 limitation (0.10 open), GW8 1.10 + GW21
0.75 split before phase-3 code (incl. RestDispatchGuard
1260-line split/cap), merchant/seller data, push/CI, PHP
coverage measurement. None blocks or unblocks the checkpoint
from this seat; §2–§3 do.

## Result

The r17 unified grouped/variable sync queue is verified closed
on every named update surface (form, REST incl. no-type P1/P4,
quick, bulk; seller+admin; exact validated [min,max]/DISTINCT
rows and lookup, zero audit, empty-validated stays empty,
RestSaleDates flush can no longer clobber parent rows), suites
are green on own runs (701/9550, targeted 7/218, growth-cap
green), and E's live 41/41 matrix is judged valid. The hunt
proved the same defect class on two unbound shapes: REST
**create** of a grouped parent queues no sync (pre-insert id 0)
so Woo's raw create sync plants a draft child's 50,000 in
`_price`/lookup/REST price seller+admin zero audit (own probe),
and a variation save under a grouped parent re-poisons exact
rows at shutdown via Woo's deferred raw parent sync with no
guard re-proof; the P1 PUT/batch response body reporting the
pre-sync 50,000 against exact storage/GET is a proven minor
defect in the same seam. **Score 9.75/10 (delta −0.03 vs r17).
Seller money safe: YES (filter/REST integrity NO). Commit local
incomplete checkpoint: NO** from the WP/Woo seat until create
and variation-parent sync are bound, the REST response price is
refreshed, and all three are locked seller+admin with E live.
No push; G2 stays red and unsigned.
