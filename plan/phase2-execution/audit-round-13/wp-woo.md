# Phase 2 confirmation audit r13 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after fix-round-12 A+B+C+E.
Read: `plan/BUILD-STATE.md` tail, `audit-round-12/synthesis.md`,
`audit-round-12/wp-woo.md` (my r12: 9.94, YES, no new defect),
`audit-round-12/security.md` (type-VALUE casing blocker),
`fix-round-12/A.md`, `fix-round-12/E-integration.md`.
Method: code review with file:line evidence against WooCommerce
11.3.2 / WordPress 7.2 source in `~/workspace/wordpress-test`
(read-only), own probe against the shipped guard classes
(`/tmp/wpwoo-r13-probe.php`), own suite runs this session:
targeted `Phase2FixRound12ATest` **OK (8 tests, 619 assertions)**
and full PHPUnit **OK (674 tests, 8205 assertions)**, portable
PHP 8.4.23 — matching E. Live WP was not run by this auditor;
E's live matrix was judged. No code edited, nothing
committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.52 / 10** (r12: 9.94; **delta −0.42**). The r12
  synthesis items are all verified closed (§1), but hunting the
  per-key purge against Woo's save order found one remaining
  proven seller shape (§2): a classic-form type-clear that posts
  a **changed price in the same save** is judged/audited as a
  clear to null, Woo writes the posted price onto the variable
  parent, the per-key purge keeps exactly that changed key, and
  a convert-back form post with no price keys resurfaces it as
  the purchasable simple price — a 90% seller cut that is never
  judged as a cut. Deduction −0.40 for the shape, −0.02 for its
  REST residue (same-save dates / admin price, §2.3); r12
  residuals −0.065 unchanged (§3).
- **Commit local incomplete checkpoint: NO** — proven fixable
  seller defect (§2). The fix is small (blank/clear the posted
  price values on an allowed type-clear, as E already did for
  sale dates, or judge them), but it must land with regressions
  + E live re-probe in the combined type+price shape before any
  checkpoint. G2 red/unsigned, T56, T58, GW11 remain owner
  items, separate (§4); no push either way.

## 1. r12 synthesis items — verified closed

- **Type-VALUE normalization parity.** `RestDispatchGuard::typeClears`
  (`Pricing/RestDispatchGuard.php:238-265`) now compares
  `normalizeType($type)` (`:403-432`): live WP always calls the
  real `sanitize_title()`, the unit fallback mirrors
  `sanitize_title_with_dashes`. Parity per path, checked against
  Woo source:
  - *Form:* Woo meta-box save resolves
    `sanitize_title(wp_unslash($_POST['product-type']))`
    (`class-wc-meta-box-product-data.php:336`); the guard feeds
    the same unslashed value (`PricingHooks.php:1593-1594`) to
    the same function — exact parity by construction, casing/
    space/punctuation included.
  - *REST batch:* no schema validation on batch subrequests;
    prepare builds the class via
    `WC_Product_Factory::get_classname_from_product_type`
    (`'WC_Product_' . implode('_', array_map('ucfirst',
    explode('-', $type)))`, factory `:123-125`) and falls back
    to the stored type when `class_exists` fails
    (`ProductRequestPreparationTrait.php`). The only spellings
    Woo converts to variable/grouped are exact case-variants of
    the single segment (any space/punctuation/extra segment
    makes a non-existent class name), and every such spelling
    normalizes to `variable`/`grouped` in the guard — the
    guard's set is a strict superset of Woo's conversion set,
    so no under-judging; `variable.`/` variable ` over-judge
    audit-only and the purge type proof drops the purge, as
    locked (A §1, E live 1b).
  - *REST single:* the item schema `type` enum is
    `array_keys(wc_get_product_types())` (products controller
    `:1246-1252`), so cased values are enum-refused before
    prepare; lowercase `variable`/`grouped` judge via the same
    `guardProductRest` path (`PricingHooks.php:1996`).
  - *Quick/bulk edit:* no type surface — Woo's bulk/quick save
    (`class-wc-admin-post-types.php:618-642`) never reads
    `product-type`, loads the product by its stored type, and
    only changes price on simple/external; `product_type`
    taxonomy is `show_ui=false`, not public, no REST base
    (`class-wc-post-types.php:66-81`), so no wp/v2 or quick-edit
    term-assignment conversion either.
  - *Abilities:* non-admin `woocommerce/*` writes remain
    fail-closed in `RestDispatchGuard::guard` (`:126-143`,
    unchanged, casing variants included, r12 §1 enumeration
    stands: 8 Woo + core readonly). Admin ability execution
    (incl. `product_type_alias` conversion in
    `ProductUpdate.php:116-155`) stays the accepted admin
    surface; it is not seller-reachable.
  - E live 1a–1c (batch `VARIABLE`/`GROUPED`, form
    `VARIABLE`/`variable.`/`GROUPED.`, seller+admin, judged/
    audited/purged/not purchasable) judged valid and complete
    for the shapes r12 demanded. **Closed** — for the type
    value itself. The combined type+price shape is §2.
- **Per-key purge.** Snapshot covers all five `TYPE_CLEAR_META`
  keys (`RestDispatchGuard.php:271-274`, `priceMeta :388-397`);
  `applyTypeClear` (`:352-386`) consumes on every attempt,
  type-gates on the persisted term/object type (also normalized,
  `:442/:454`), then purges per key iff current == snapshot.
  The architect shape (classic conversion, `_price` syncs from
  priced variations, other keys still purge) and the QA
  snapshot/type gate locks are unit-proven (A §2) and the
  classic shape live-proven (E 2a; the already-variable parent
  kept synced `_price` rows while dates purged). Failed-save
  leak protection intact (E 2b: next judged 950000 stands).
  **Closed as designed** — but the design assumption "a changed
  key was changed by a later judged item or a sync" is false
  for a price posted in the type-clear save itself (§2).
- **Posted sale-date blanking vs Woo save order.** Guard at
  `woocommerce_process_product_meta` priority 5, Woo meta-box
  save at 10, record/purge at 99 (`PricingHooks.php:53-54`,
  Woo `class-wc-admin-meta-boxes.php:54`). On an allowed
  type-clear the guard blanks `$_POST['_sale_price_dates_from/to']`
  (`PricingHooks.php:1633-1634`) before Woo re-parses and
  re-writes them, so the dates really clear and the audit
  matches storage; E live re-probe (seller `VARIABLE`, admin
  `variable.`) purges price and dates. **Closed for dates.**
  The same blanking was not extended to the posted price
  fields — that is §2.
- **`MetaCapGuard::guardRefundRest` get_params reorder.**
  Route+method gate first, then `canRefund()`, params read
  only inside (`Roles/MetaCapGuard.php:1063-1070`). The gate
  regex `#/(?:refunds(?:/\d+)?|orders(?:/\d+(?:/refunds(?:/\d+|/preview)?)?|/batch)?)$#i`
  is a true superset of every params consumer:
  `isRefundRestRequest` (`:504-535`: refunds, orders/{id}/refunds
  [/preview], orders/batch, orders[/{id}]),
  `WooRequestParse::restOrderIdViolation` (`WooRequestParse.php:328-386`:
  orders/{id}, orders/batch, POST orders) and
  `restOrderPayloads` (`MetaCapGuard.php:1365-1385`:
  orders/{id}, orders/batch). DELETE still reads params, is
  judged by `isRefundRestRequest` first, then returns before
  the id check (`:1085`) — same order as before the reorder.
  Refund-capable users return before any param read; the guard
  was already a no-op for them. Scalar `status` cast fixed via
  `reasonText` (`:540`). Counting test + E live 4 (seller
  refund 403 zero-change audited, unrelated/admin unaffected)
  judged valid. **Closed.**
- **Queue aggregate queries, WPDB correctness.**
  `WpdbPriceBatchStore::blockedBatches` (`:563-670`): one
  `SUM(status='rolled_back')` / `SUM(status IN (...)) …
  GROUP BY batch_id LIMIT %d` aggregate over the scoped batch
  ids, then per batch (only when conflict_count > 0) a
  needed-columns `WHERE batch_id=%s AND status IN (...)
  ORDER BY id LIMIT 100` shown-conflict query. Correctness:
  `status` is `varchar(32) NOT NULL` (SchemaSetup items table),
  so the boolean SUMs are exact 0/1 counts, never NULL; a batch
  with zero items is absent from the aggregate and defaults to
  0/0; `%s` IN-placeholders and `LIMIT %d` are wpdb-safe;
  actor scoping happens on the batches query before ids are
  collected, so the aggregate cannot leak another actor's
  counts; `KEY batch_id (batch_id)` serves both queries
  (server-side scan bounded by the ≤1000-item batch, transfer
  bounded by limit×100 shown rows + ≤limit aggregate rows).
  `itemFromRow` reads only selected columns (plus optional
  `reasons`, absent → `[]`, and the queue view does not consume
  reasons). `InMemoryPriceBatchStore::blockedBatches` shapes
  identically (exact counts + first 100 conflicts).
  `blockedQueueView` (`BulkPriceBatch.php:1272-1395`) consumes
  the aggregates, `total_rows`/progress denominators stay
  restored+conflicts, `conflicts_truncated` exact, and titles
  come from `WooPriceRepository::titlesByIds` (`:211-249`):
  hard cap 500 ids, chunks of 250, one
  `SELECT ID, post_title … IN (…) LIMIT %d` per chunk on the
  posts PK, no meta/history/baseline scan; deleted ids absent
  → empty title, key always present. E live 3 (mixed 125+3
  queue, counts/titles/SKU/applied amounts exact, both seal
  `rolled_back` restored exact) judged valid. **Closed.**

## 2. NEW proven defect: type-clear + changed posted price in the same form save (−0.40, seller-blocking)

The type-clear decision judges the posted prices as **null**
(clear) regardless of what was posted:
`guardSinglePrice` passes `$typeClear ? null : postedPrice(...)`
for both prices and both sale bounds
(`PricingHooks.php:1616-1631`), audits
`product_meta_type_clear` with `new_regular=null, new_sale=null`,
and — since E r12 — blanks only the posted **dates**
(`:1634`). The posted `_regular_price`/`_sale_price` values ride
into Woo's save untouched.

Woo's save half writes them: the meta-box save constructs the
variable object (whose read cleared the regular/sale props,
`class-wc-product-variable-data-store-cpt.php:166-167`), then
`set_props` applies the posted `regular_price`/`sale_price`
(`class-wc-meta-box-product-data.php:396-399`; no variable
setter override exists), and the CPT data store's
`update_post_meta` persists changed props — `_regular_price`
becomes the posted value. `handle_updated_props` skips the
`_price` sync for variable/grouped (`price_is_synced`,
`class-wc-product-data-store-cpt.php:909-938`), so `_price`
keeps the snapshot value. At priority 99 the per-key purge then
keeps exactly the changed key (`current !== snapshot` is its
"later judged item / sync" exemption) and purges the rest.

Own probe (`/tmp/wpwoo-r13-probe.php`, shipped classes, seller
caps, product 1,000,000/500,000 + dated):

```
step1 guard ok: true            (product-type=variable, _regular_price=100000)
step1 posted _regular_price after guard: '100000'   (dates blanked to '')
audit: price_single_changed surface=product_meta_type_clear new_regular=NULL new_sale=NULL
audit: price_single_changed surface=product_meta_type_clear_dates new_regular=NULL
purge queued: [800]
meta after Woo save + purge: {"_regular_price":"100000","_sku":"SKU-800"}
step2 guard ok (no price keys): true   (product-type=simple, no _regular_price/_sale_price/dates keys)
step2 audit rows: 0
```

Step 2 is the resurfacing: `guardSinglePrice` returns true
early when no price/date key is posted and it is not a
type-clear (`PricingHooks.php:1596-1600`), so nothing is
judged or audited. Woo constructs the simple object, which
reads the retained `_regular_price=100000` prop; `set_props`
skips the null (unposted) price props
(`abstract-wc-data.php:871-873`); `update_version_and_type`
records `product_type` in `updated_props` on the type change
(`class-wc-product-data-store-cpt.php:1211-1214`) and runs
before `handle_updated_props` (`:390-391`), whose price-prop
intersection therefore syncs `_price` to the retained regular
price (`:927-936`). Result: purchasable simple product at
100,000 — a 90% seller cut from 1,000,000, never judged as a
cut, no confirm reason, audit trail showing only a type-clear
to null. The baseline lock never engages: step 1 was judged as
a clear, step 2 posts no price to judge against the baseline.
(Grouped without a children change behaves the same; grouped
with changed children is wiped by `update_prices_from_children`
and is not the shape. A changed `_sale_price` alone retains
likewise, regular variant is the clean proof.)

This predates r12 in mechanism (the all-or-nothing purge kept
even more), but it is a remaining proven seller shape on the
current tree, in exactly the seam r12 touched: E blanked the
posted dates because "Woo re-writes them, defeating purge" —
the posted prices defeat it the same way, and per-key purge
now ratifies the changed key instead of merely failing to
purge the others. Neither A's unit cases (form posts unchanged
1,000,000/500,000) nor E's live form probes (unchanged fixture
prices) exercised a changed price beside the type.

### 2.1 Fix direction (for the fix round, not applied here)

On an allowed type-clear, make storage match the judged clear:
blank `$_POST['_regular_price']`/`_sale_price']` beside the
dates in `guardSinglePrice`, and clear the price/date props on
the product object in `guardProductRest` (prepare already ran;
the object is in hand) — or judge the posted prices as the new
prices instead of null. Regressions: form seller+admin
type-clear with changed regular/sale (deep cut) → retained meta
fully purged, convert-back no-price-keys post resurfaces
nothing; REST batch/single type+price and type+dates; E live
re-probe of both steps with hashes.

### 2.2 REST residue of the same family (−0.02)

REST type+price is mostly backstopped for sellers by the
post-save final-meta review (`recordProductRest`,
`PricingHooks.php:2132-2189`): a deep posted cut is re-judged
against the snapshot, reverted, then purged. Two residues
remain: (a) an **allowed-band** posted price (e.g. 950,000)
beside `type=variable` is kept by the per-key purge while the
audit records a clear to null — storage/audit divergence,
price itself within cap; (b) posted **sale dates** beside a
REST type-clear are written by prepare/save, changed vs
snapshot, and kept by the purge, while
`rest_type_clear_dates` audits them cleared (inert on a
priceless parent, but the audit is false and the window
resurfaces on a later judged reprice that posts no dates —
that reprice does judge the retained bounds via the row
fallback, which bounds the harm). Admin REST/form type+price
keeps the changed key with a clear audit — admin integrity
only, admin can cut directly. Same fix as §2.1 closes all
three.

## 3. Remaining write-surface enumeration + unchanged residuals

Re-enumerated from the WP/Woo seat; no other unguarded seller
write surface found beyond §2:

- **Namespaces:** wc/v1 product/coupon fail-closed (siblings
  under own Woo caps), wc/v2+v3+analytics `_object` judging
  (incl. §2.2 residue), wc/v4 behind its flag with `_object`
  hook, wc-admin manage_woocommerce-class, wc/store/v1
  cart/checkout with aggregate coupon guard, wc-telemetry/
  wccom admin, wp/v2/product (price meta not REST-registered,
  product_type taxonomy not REST-exposed), wp-abilities/v1
  fail-closed for non-admin writes. XML-RPC off.
- **Forms/ajax:** classic product form (§2), quick/bulk edit
  (no type, price judged, simple/external only), variation
  bulk/quick (judged), order/refund ajax + dispatch +
  `woocommerce_create_refund` + status-change guards, coupon
  form/REST cap guard, CSV importer (requires `edit_products`
  + `import`; seller lacks `import`), duplicate (baseline
  seeded), download grants, held/queue apply-rollback-abandon
  (actor-bound, audited).
- **Unchanged r12 residuals (−0.065):** abilities guard
  fail-closes only the `woocommerce/*` prefix (no other write
  ability exists in this install; third-party/future core
  write ability would rely on its own permission callback)
  −0.01; REST identity fee/shipping/tax not judged −0.01;
  ledger/G2 33 partial, actuals unrecorded, G2 red unsigned
  −0.02; held queue 500 dedupe cap −0.01; large classes with
  frozen baselines, GW8 split debt (PricingHooks and
  MetaCapGuard each at +49/50, headroom 1 — the §2.1 fix must
  fit same-line or price the split) −0.01; slug without
  shortcode check, owner-accepted −0.005.

Deduction table: §2 shape −0.40, §2.2 residue −0.02, §3
residuals −0.065 → **9.52/10** (r12 9.94, delta −0.42).

## 4. Owner items (separate, not code defects)

G2 red and unsigned (session/signatures), T56 coupon-cap
source, T58 operator/real data, GW11 lazy tab-5 limitation,
GW8 split before phase-3 code, merchant/seller data, push/CI,
PHP coverage measurement. None of these is the blocker; §2 is.

## Result

Every r12 synthesis item is verified closed with source-level
parity (type-value normalization superset on REST, exact on
form, no type surface in quick/bulk/abilities for sellers;
per-key purge and date blanking correct against Woo's save
order; refund get_params gate a true superset; queue
aggregates WPDB-correct and bounded), and suites are green
(674/8205 own run). But the same save-order hunt proves a
remaining seller shape: form type-clear + changed posted price
is judged as a clear, stored as the posted price, kept by the
per-key purge, and resurfaced unjudged on convert-back — a
direct deep cut with a falsified audit. **Score 9.52/10
(delta −0.42 vs r12). Commit checkpoint: NO** until §2 is
fixed with regressions and E live re-probes the combined
type+price shape and the convert-back step. No push; G2 stays
red and unsigned.
