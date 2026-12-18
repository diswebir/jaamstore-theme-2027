# Phase 2 micro-fix round 18 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live), no theme/docs edits. Inputs read:
`audit-round-18/{synthesis,security,wp-woo,qa}.md`,
`fix-round-17/A.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report. Standing facts unchanged by A: ledger
28/33/1, remaining 6.75, gate 0.55, load 7.30, GW11 0.10
open, G2 red unsigned.

## 1. REST create grouped parent sync (security §3.1, wp-woo §2.1)

- `RestDispatchGuard::bindRestCreateSync(product, creating)`
  (`RestDispatchGuard.php:448`), called in
  `PricingHooks::recordProductRest` (`PricingHooks.php:2214`)
  immediately before `recordSinglePrice` applies the queues.
  On create the guard saw pre-insert id 0 and queued nothing
  in both routine (`PricingHooks.php:2047`) and priced
  (`:2082`) branches; the insert hook knows the final id, so
  the unified sync binds there for a created grouped/variable
  parent and applies in the same record moment — after the
  post-save review, so a review revert is re-proved exact too.
  Single create, batch-create items and wc-analytics create
  all reach the same per-item guard + insert hook (pinned
  `batch_items` calls `create_item` per item; analytics
  re-registers the v3 controllers), routine and priced
  branches alike, because the bind no longer depends on which
  guard branch ran. The object is Woo's re-read saved object
  (canonical type): simple/external/variation creates
  fast-reject with no taxonomy read; an unknown type falls
  back to the persisted-type check; `applySyncHeal` still
  re-proves the persisted term, so a type Woo fell back from
  drops with rows untouched. Seller+admin, zero audit,
  exact validated rows/lookup, empty-validated stays/purges
  to empty (heal semantics).
- Regressions (`Phase2FixRound18ATest` tests 1–2): seller
  single create routine draft child, admin private child,
  seller batch-create item, admin wc-analytics create item —
  Woo raw rows `["50000","900000"]` → exact
  `["900000","900000"]`, lookup 900000/900000 onsale 0, zero
  audit, response price `900000`, queue consumed; priced
  create seller+admin (`regular_price` posted, draft child)
  → `["900000","950000"]` exact; create via
  `meta_data[_children]` with empty rows heals exact from
  persisted `_children`; dispatch guard passes
  `/wc/v3/products/batch` and `/wc-analytics/products/batch`
  create to the item guard+record for seller.
- No-regress: empty-validated grouped create (draft only)
  seller+admin purges planted `["50000","50000"]` to empty +
  lookup null/null + response `''`; no-children create stays
  empty with no lookup write; variable create seller+admin
  empty rows/response `''` zero audit, priced variable create
  purges the planted single row to empty-validated truth;
  simple create queues nothing, judged/response price stands;
  form create seller+admin binds on the auto-draft id and
  heals exact (unchanged surface, locked).

## 2. Variation save/delete under grouped parent (wp-woo §2.2)

- `RestDispatchGuard::queueGroupedParentSync(object)`
  (`RestDispatchGuard.php:560`) hooked on
  `woocommerce_after_product_object_save`, and
  `queueGroupedParentSyncOnDelete(check, object)` (`:599`) on
  `woocommerce_pre_delete_product` (check returned untouched;
  a non-null check = aborted delete queues nothing), wired by
  `registerVariationParentSync` (`:551`) from
  `PricingHooks::register` (`PricingHooks.php:72`). The
  after-save hook is the save every surface funnels through
  (REST single/batch/analytics variation, form, bulk, nested)
  and fires after Woo registers its deferred parent sync
  (`maybe_defer_product_sync` → shutdown priority 10
  `do_deferred_product_sync`, pinned `class-wc-post-data.php:43`);
  a grouped parent queues the unified sync applied at
  **shutdown priority 11** — strictly after Woo's deferred
  raw `update_prices_from_children` (10), before the
  exact-restore flush (999). One shutdown registration per
  parent per request however many variation saves/deletes
  queue it (`pendingParentSyncShutdown`, `:513`; closure
  clears its own entry), so apply scans children once.
  Seller+admin, zero audit; a refused variation save never
  reaches the after-save hook, so nothing queues. The
  child's own type is unchecked: Woo defers the parent sync
  for ANY saved/deleted object with a `parent_id`, so a
  simple product reparented under a grouped parent queues
  the same resync (locked). Parentless products fast-reject
  on the `parent_id` prop with zero taxonomy reads.
- Variable parent queues nothing: Woo's deferred variable
  sync is DISTINCT visible-child rows, validated parity — no
  double scan on the normal variation path. Cost is one
  cached term read to prove the parent type (measured:
  exactly 1 term read, no queue, no shutdown entry, no child
  prime, seller+admin, save and delete).
- Regressions (tests 3–4): seller REST variation create
  under grouped (exact rows, draft 50k listed) → deferred raw
  `["50000","950000"]` → priority-11 resync exact
  `["900000","950000"]` + lookup min 900000, zero audit,
  priority asserted `11`, one shutdown entry; admin REST
  variation update (private child) exact; seller form
  variation save exact with only the variation price-change
  audit (`variation` surface); variation delete exact,
  aborted delete queues/registers nothing; simple child under
  grouped exact; three variation saves → one shutdown entry,
  one bounded child scan (post prime `[3]`, meta prime `[2]`
  validated only).

## 3. PUT/batch/analytics response body price (wp-woo §3)

- `RestDispatchGuard::refreshRestPrice(product)`
  (`RestDispatchGuard.php:487`), called in `recordProductRest`
  (`PricingHooks.php:2216`) after `recordSinglePrice` applies
  the sync. Mechanism (pinned Woo): `save_object` re-reads
  the object before the insert hook (price prop = raw-synced
  50000), the insert hook syncs meta only, then
  `create_item`/`update_item` prepare the response from that
  same object; `batch_items` collects each item's response
  and wc-analytics re-registers the same v3 controllers — so
  refreshing the grouped/variable object's price prop from
  the final stored rows (first row = validated min,
  empty-validated `''`) in the insert hook covers single
  create/update, batch create/update items and analytics
  shapes alike. No `rest_prepare` filter (would tax every
  GET/list read and mask stored truth); no save follows in
  Woo's flow, so the prop change is response-only.
  Simple/variation objects untouched (own judged price).
  No shape found that cannot reach this seam; admin-only
  wc/v1/abilities/CSV raw surfaces remain the accepted
  trusted-actor residuals from r18 wp-woo §4, unchanged.
- Regressions (test 5 + create shapes in test 1): PUT
  `grouped_products` incl. draft child seller+admin and
  batch-update/analytics-update items — object price `50000`
  pre-record → stored rows exact and response price `900000`,
  lookup exact, zero audit; variable stale title-only PUT
  response `900000`; empty-validated PUT response `''`;
  simple PUT allowed-band cut response is the judged price,
  one audit, refresh adds none.

## 4. QA witness gaps (distinct assertions, mutations red)

`Phase2FixRound18ATest` tests 6–8; each mutation below was
run against the r18 suite, turned red, and restored
hash-identical (final hashes §5; registration was then
compressed into `registerVariationParentSync` for the growth
cap and the suite re-run green):

- **REST priced-branch sync bind** (QA M8): retained grouped
  parent, stale rows, no type key, `regular_price` unchanged
  — only the priced bind (`PricingHooks.php:2082`) can queue
  (asserted: pending contains id right after guard, no
  type-clear entry masks it), seller+admin exact rows/
  response, zero audit. M4 (priced bind removed) red, 1 failure.
- **bindSyncQueue stale-clear** (QA M13): stale sync entry,
  then quick-edit title (seller) / bulk non-price (admin) on
  the now-simple product — `bindSyncQueue`
  (`PricingHooks.php:1678`) needed=false must clear it
  (quick/bulk have no entry pre-clear masking it); pending
  empty, no shutdown registered, rows untouched; grouped
  quick-title control still binds + shutdown priority 10.
  M5 (bind only-when-needed) red, 1 failure.
- **No sync bind on refused REST priced save** (QA M17):
  seller deep cut refused with a stale entry pre-queued —
  entry bind-false stands, refused priced branch must not
  re-bind; pending empty, rows untouched, refusal only audit.
  M6 (bind even when refused) red, 1 failure.
- **Form priced bind on rejected save** (QA M18): seller
  form deep cut on retained grouped parent rejected, prices
  restored, sync still binds (`PricingHooks.php:1642`),
  record + exact-restore flush leave exact rows/lookup,
  refusal only audit; admin priced form control binds exact.
  M7 (bind only-when-ok) red, 1 failure.
- Further mutations, all red: M1 create bind removed (2
  failures), M2 grouped-parent queue disabled (1), M2b
  shutdown priority 11→10 (1), M3 response refresh removed
  (4), M8 delete queue removed (1), M9 variable parent queues
  too (1), M10 create bind grouped missed (2).

## 5. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (2 existing files, **no new production file**):
`Pricing/PricingHooks.php` 2295 → 2299 (+4: register call,
create-bind + refresh calls; growth-cap headroom was 7),
`Pricing/RestDispatchGuard.php` 1260 → 1443 (+183, uncapped;
create-bind/response-refresh/variation-parent seam landed
here — GW8/GW21 split debt deepens, flagged, not priced by
A). Tests: new `tests/php/Phase2FixRound18ATest.php`
(9 tests, 238 assertions). Final hashes:
PricingHooks `2f9f1002…`, RestDispatchGuard `a83b7e83…`.

Commands (portable PHP, as prior rounds):
`~/workspace/wordpress-test/runtime/php/php vendor/bin/phpunit …`

- Targeted r18 A: **OK (9 tests, 238 assertions)**.
- Targeted r10–r18 A: **OK (61 tests, 2541 assertions)**.
- Full PHPUnit: **OK (710 tests, 9788 assertions)** default
  and `--order-by=reverse`; random seed 20261218 same counts
  (1 pre-existing PHPUnit deprecation). Delta vs r17 baseline
  701/9550 is +9 tests / +238 assertions.
- Growth checker green, no reset/exemption: PricingHooks
  **+47/50** (2299, headroom 3), MetaCapGuard **+49/50**
  (3016, untouched, headroom 1), Panel **+29/50** (1819,
  untouched, headroom 21).
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells; no new
  production file). `tests/php` 60 → 61 files.
- `php -l`: **151 files** (90 production + 61 tests/php) clean.

## 6. Residual risks / for E live

E live must probe, seller+admin, exact rows/lookup/response
price + audit count each:

1. REST create grouped publish
   `grouped_products=[900k, draft/private 50k]` → rows
   `["900000","900000"]`, lookup min 900000, response
   `price` 900000, zero audit; priced create
   (`regular_price` beside grouped) and
   `meta_data[_children]` create likewise.
2. Batch-create item and wc-analytics create item, same
   shape → per-item response price 900000, exact rows/lookup.
3. Empty-validated grouped create (draft child only) → rows
   empty, lookup min/max null, response price `''`; variable
   create and form create unchanged; simple create unchanged.
4. Variation create/update under grouped parent with draft
   child listed → after request end (shutdown) rows/lookup
   exact, zero audit; variation delete (single + batch) and
   form variation save/remove likewise; variation save under
   variable parent exact with no behaviour change.
5. PUT `grouped_products=[900k,950k,draft50k]` no type →
   response body `price` 900000 (not 50000), stored rows
   `["900000","950000"]`, lookup min 900000, GET 900000, zero
   audit; batch-update item and wc-analytics update item
   response price exact; variable stale title-only PUT
   response exact; empty-validated PUT response `''`.
6. QA shapes live-adjacent: REST priced save on retained
   grouped parent resyncs; refused REST priced save saves
   nothing and queues nothing (next routine save still
   resyncs); rejected form priced save resyncs exact rows
   with refusal-only audit; quick/bulk stale-clear is
   unit-witnessed (no live shape).
7. Shutdown ordering in live WP: Woo deferred sync (10) →
   guard resync (11) → exact-restore flush (999); confirm on
   the variation-under-grouped shape that rows/lookup are
   exact after the full request, not just in the response.
8. RestDispatchGuard 1443 lines uncapped (+183 this round)
   and PricingHooks headroom now 3: GW8+GW21 split/cap
   pricing before phase 3 stands (C/PM). MetaCapGuard
   headroom 1 unchanged. Admin-only raw surfaces (wc/v1,
   abilities, CSV grouped sync) unchanged residuals.
