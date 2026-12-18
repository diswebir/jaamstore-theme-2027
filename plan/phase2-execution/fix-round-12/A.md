# Phase 2 micro-fix round 12 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live). Inputs read: `plan/BUILD-STATE.md`
tail, `audit-round-12/{synthesis,security,architect,seo-perf,qa}.md`,
`fix-round-11/E-integration.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + `tests/php/**` (core)
edited; theme/docs/BUILD-STATE/checker stored output untouched
(B/C in parallel).

## 1. SECURITY BLOCKER — type VALUE casing/punctuation

`RestDispatchGuard::typeClears` compared the posted type
strictly (`in_array((string) $type, ['variable','grouped'], true)`)
while Woo resolves it case-insensitively (REST batch classname
+ lowercasing autoloader; form `sanitize_title(product-type)`),
so `{"type":"VARIABLE"}` batch and `product-type=VARIABLE` /
`variable.` converted priced+dated products unjudged,
unaudited, sale bounds cleared, no purge, purchasable
retained-price parent — seller and admin.

Fix: normalization **inside** `typeClears` via new
`RestDispatchGuard::normalizeType()` with exact
`sanitize_title` parity — live WP always calls the real
`sanitize_title()` (filter included); the unit-environment
fallback mirrors `sanitize_title_with_dashes` (strip tags,
transliterate accents, remove entities, dot→hyphen,
lowercase, strip punctuation, whitespace→hyphen,
collapse/trim hyphens). `VARIABLE`, `Variable`, ` variable`,
`variable.`, `variable!`, `-variable-`, `GROUPED.` judge as
the conversion Woo performs; `var iable`, `variable_`,
`variable-foo`, `SIMPLE`, non-scalars do not. Accepted
trade-off (security §3.1): REST `variable.` is over-judged/
audited, Woo falls back to simple, and the purge type proof
drops the purge — audit-only, locked by test.

Audit of every other place a type value is judged/compared
in core (grep `variable|grouped|is_type|get_type|product-type`
over `jaamstore-core/src`):

- `RestDispatchGuard::productType()` (purge type proof):
  was `strtolower` on term slug / `get_type()`; now the same
  `normalizeType()` — canonical values, parity locked anyway.
- `PricingHooks::guardSinglePrice` (`$_POST['product-type']`)
  and `guardProductRest` (`$params['type']`): both feed
  `typeClears`, so both inherit the normalization; the
  rejected-form path unsets `product-type` (Woo keeps old
  type) regardless of spelling. No PricingHooks edit needed
  (growth stays +47).
- `WooPriceRepository`: `is_type('variable')` on the product
  object and `'type' => [...]` query constants — canonical
  Woo values, no posted value judged.
- `BulkPriceEditor` row `type` passthrough (display),
  `VariationBulkGuard` bulk-action names (exact on Woo's
  side too), coupon `discount_type` (already fail-closed,
  r12 security §3.1 re-attack), order `status` (lowercased;
  scalar guard §3 below), `MetaCapGuard` `get_type()` coupon/
  order-item checks (canonical object types). No other
  divergence found.

Regressions (`Phase2FixRound12ATest`): `typeClears` variant
matrix (16 converting / 13 non-converting spellings,
unpriced/dated-only rows); REST batch subrequest path
seller+admin × VARIABLE/GROUPED/Variable/Grouped/` variable `
— judged (`rest_type_clear` + `rest_type_clear_dates`
audited), purge queued, retained meta purged post-save,
parent left with only `_sku` (not purchasable at retained
price); form path seller+admin × VARIABLE/`variable.`/
` grouped `/Variable/`GROUPED.` — `product_meta_type_clear`
(+dates) audited, purged (with the §2 `_price` sync in the
same save).

## 2. Architect — per-key type purge

`applyTypeClear` purged only when all three snapshotted keys
matched exactly; a `_price` sync during the type-clear save
(classic-editor conversion + priced variations) defeated
purging `_regular_price`/`_sale_price`/sale dates.

Fix: snapshot now covers all five `TYPE_CLEAR_META` keys
(incl. sale dates); inside the type gate (product really
variable/grouped now, when resolvable) each key purges
**per-key** iff its current value still equals the queued
snapshot. Synced `_price` stands, other keys purge; a key a
later judged item changed stands, untouched residue purges.
Consume-on-attempt, bind-supersede, admin purge unchanged.

Regressions: form path above (sync during save, other keys
purged, `_price=900000` retained); QA cheap locks —
snapshot gate separately (type variable + `_regular_price`
changed → that key kept, rest purged; removing the snapshot
compare is mutation-red), type gate separately (snapshot
untouched + type simple → nothing purged); grouped `_price`
sync; failed-save leak with cased queue (next priced item
950000 supersedes, stale purge never lands — r11 protection
intact).

## 3. SEO — `MetaCapGuard::guardRefundRest` get_params gate

Params were read unconditionally on every REST request
(incl. anonymous storefront GET and admin) before any
route/method check. Reordered: route + method first, then
`canRefund()`, params only for orders/refunds write routes
(`#/(?:refunds(?:/\d+)?|orders(?:/\d+(?:/refunds(?:/\d+|/preview)?)?|/batch)?)$#i`,
POST/PUT/PATCH/DELETE) by users without the refund cap —
the exact superset of routes where `isRefundRestRequest`,
`restOrderIdViolation` and `restOrderPayloads` consume
params. Refund-capable users return before any param read
(the guard was already a no-op for them); unrelated routes
short-circuit before the cap check, so no new per-request
cap cost. DELETE single-order/refund handling preserved
(refund routes judged first, then DELETE returns).
Optional scalar guard landed same-line: order `status`
casts in `orderPayloadReducesMoney` and the paid-reduction
status check now route through
`WooRequestParse::reasonText` — `status:["refunded"]` is
empty, no Array-cast warning, not a refund hit.

Counting test locks zero `get_params` reads: seller
unrelated/read routes (store cart/products, wp/v2 posts,
products PUT/batch, orders/refunds GET, abilities),
anonymous store traffic, and admin on orders PUT-refunded /
refunds POST / orders-batch / store GET. Seller
orders/refunds writes (incl. cased `ORDERS/REFUNDS`,
wc-analytics) still read params inside the gate and refuse
403 exactly as before; clean seller order edit passes.

Growth cap: MetaCapGuard 3015 → **3016 (+49/50**, was +48;
net +1 line — gate added, inner canRefund + second gate
removed), PricingHooks **+47/50** unchanged, Panel +29/50
untouched. Checker green. No new production file.

## 4. SEO queue core — aggregate counts + title-only lookup

Was: `WpdbPriceBatchStore::blockedBatches` ran
`SELECT * … WHERE batch_id IN (5 batches)` with no LIMIT
(worst 5×1000 = 5000 item rows to count in PHP), and
`BulkPriceBatch::blockedQueueView` filled ≤500 titles via
`WooPriceRepository::rowsByIds` → `withBaselines` →
unfiltered price-history scan per price-tab open.

Now:

- One aggregate query: `SELECT batch_id,
  SUM(status='rolled_back') restored_count,
  SUM(status IN ('applied','rollback_conflict'))
  conflict_count … GROUP BY batch_id LIMIT n`.
- Shown conflicts per batch: needed columns only,
  `WHERE batch_id=%s AND status IN (...) ORDER BY id
  LIMIT 100` (skipped when aggregate conflict_count = 0).
  Store rows carry `restored_count`/`conflict_count` +
  `items` = first 100 conflicts. `InMemoryPriceBatchStore`
  shapes identically; interface doc updated.
- `BulkPriceBatch::blockedQueueView` consumes the exact
  aggregates (legacy-row fallback to item counting) and
  fills titles via new
  `WooPriceRepository::titlesByIds()`: one
  `SELECT ID, post_title … WHERE ID IN (…) LIMIT chunk`
  per 250 ids, hard cap 500 ids, no meta/history/baselines;
  deleted ids absent (empty title), trashed rows keep the
  stored title as the old currentRow fallback did.

Payload seam to theme **identical**: per batch
`conflict_count`, `conflicts_truncated`, `restored_count`,
`total_rows`, `progress`; per conflict exactly
`id/title/sku/expected_regular/expected_sale/new_regular/
new_sale/new_stock_status/expected_stock_status` (title+sku
keys always core-supplied, empty when deleted/no SKU — QA
`coreSupplied` lock, core half; theme lookup half is B's).
Cap 5 batches × 100 lines and >100 iterative semantics
preserved: count exact beyond the cap, first 100 by id
shown, `conflicts_truncated` exact at 100/101/125/900.

Tests prove: InMemory queue 125/100/101/0/1-conflict batches
(counts, truncation, shown ids, payload keys, empty
sku/title keys, title queries chunked, zero history
queries, source lock that the queue view contains
`titlesByIds` and not `rowsByIds`); $wpdb fake 5 batches ×
(100 restored + 900 conflicts) — view counts 900 exact,
item rows ever returned **505** (5 aggregate + 500 shown,
never 5000), query log = 1 aggregate (GROUP BY/SUM/LIMIT)
+ 5 shown (no `SELECT *`, LIMIT 100) + 2 title queries
(`SELECT ID, post_title`, LIMIT 250), zero `price_history`
queries; `titlesByIds` cap/chunk/deleted exact.

## 5. Files changed (A partition only)

Production (7, all existing — **no new production file**):

- `wp-content/plugins/jaamstore-core/src/Pricing/RestDispatchGuard.php`
  (normalizeType, per-key purge, 5-key snapshot)
- `wp-content/plugins/jaamstore-core/src/Roles/MetaCapGuard.php`
  (route/method/cap gate before get_params, scalar status)
- `wp-content/plugins/jaamstore-core/src/Pricing/WpdbPriceBatchStore.php`
  (aggregate + bounded shown-conflict queries)
- `wp-content/plugins/jaamstore-core/src/Pricing/InMemoryPriceBatchStore.php`
  (same aggregate shape)
- `wp-content/plugins/jaamstore-core/src/Pricing/PriceBatchStore.php`
  (interface doc for the aggregate shape)
- `wp-content/plugins/jaamstore-core/src/Pricing/BulkPriceBatch.php`
  (aggregate consumption, titlesByIds)
- `wp-content/plugins/jaamstore-core/src/Pricing/WooPriceRepository.php`
  (titlesByIds)

Tests (1 new): `tests/php/Phase2FixRound12ATest.php`
(8 tests, 609 assertions).

## 6. Evidence (exact numbers, portable PHP 8.4.23)

- Targeted: `Phase2FixRound12ATest` **OK (8 tests, 609
  assertions)**; with r9/r10/r11 A suites **OK (40 tests,
  1125 assertions)**.
- Full PHPUnit on the shared tree (includes parallel B/C
  additions): **OK (674 tests, 8195 assertions)** default
  and `--order-by=reverse`; random seed 42 same counts
  (1 pre-existing PHPUnit deprecation). Baseline was
  662/7525; A adds 8 tests/609 assertions.
- Growth checker green: PricingHooks **+47/50** (2299),
  MetaCapGuard **+49/50** (3016, +1 this round), Panel
  **+29/50** (1819). No reset, no exemption.
- `php -l`: all 8 changed files clean.
- Denominator: **83/90 unchanged** — no new production
  file (`find wp-content -name '*.php'` = 90, 7 named
  shells). E recount expectation: 83/90, no change.
- Mutations (backup/restore, hash-verified): reverting
  `normalizeType` in `typeClears` → red; all-or-nothing
  snapshot compare → red; removing `canRefund()` from the
  REST gate → red (admin zero-read lock). Restored green.

## 7. Residual risks / for E live

- E live must probe: REST batch `type:VARIABLE` and form
  `product-type=VARIABLE`/`variable.` on priced+dated
  products, seller + admin → judged, audited, retained meta
  purged, parent not purchasable; classic-editor conversion
  with priced variations in one save (`_price` syncs, other
  keys purged); queue aggregate counts exact on a >100
  conflict batch; lowercase spot-regression.
- `titlesByIds` reads stored `post_title`; for variations
  this is the stored composed title, where `rowsByIds`
  returned the product object's `get_name()` — guidance
  text only, keys/semantics unchanged, but E should eyeball
  a variation conflict title live.
- Shown-conflict query is one LIMIT-100 query per returned
  batch (5 on the theme path; store limit cap 100) plus one
  aggregate — bounded and indexed by batch_id, but query
  count grows with the requested batch limit by design
  (window functions avoided for MySQL 5.7 compatibility).
- Unit fallback for `normalizeType` mirrors
  `sanitize_title_with_dashes` for ASCII + transliteration;
  live always uses real `sanitize_title`, so parity there
  is exact by construction.
- MetaCapGuard now has 1 line of growth headroom (+49/50),
  PricingHooks 3 (+47/50) — next core touch in either file
  needs same-line edits or the GW8 split.
