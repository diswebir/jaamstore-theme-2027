# Phase 2 micro-fix round 19 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`,
HEAD `aea1316`, uncommitted phase-2 tree. No commit, no push,
no live WP (E does live), no theme/docs edits. Inputs read:
`audit-round-19/{synthesis,architect,wp-woo,qa}.md`,
`fix-round-18/A.md`. Partition honoured: only
`wp-content/plugins/jaamstore-core/**` + core PHP tests edited,
plus this report. Standing facts unchanged by A: ledger
28/33/1, remaining 6.75, gate 0.55, load 7.30, GW11 0.10
open, G2 red unsigned. Caps green, no reset/exemption,
no new production file, denominator 83/90 unchanged.

## 1. Queue-consume leak (architect §2, QA §4)

- `RestDispatchGuard::queueShutdownSync(id)`
  (`RestDispatchGuard.php:716`) is now the one shutdown-11
  registration seam (dedupe registry unchanged): the closure
  calls `applyShutdownSync` (`:769`), which **re-binds the
  sync entry before apply** — the registration is the
  obligation, not the consumable entry. A later same-request
  parent save consuming the entry in its record hook
  (routine/priced form/REST, generic/products batch item,
  type-clear) or stale-clearing it (refused priced guard
  bind-false) no longer neuters the resync after Woo's
  deferred raw sync at shutdown 10. `applySyncHeal` still
  re-proves the final persisted type, so a parent converted
  to simple or deleted in the same request drops with rows
  untouched, nothing resurrects. A pending type-clear purge
  still resyncs exact itself (one child scan; re-bind only
  when no purge was pending).
- Quick/bulk audit (QA §4): `bindSyncQueue`
  (`PricingHooks.php:1680`) registered its shutdown closure
  at the **default priority 10** — after Woo's deferred sync
  only by registration order (Woo registers at init), with
  the same consume leak. It now registers through
  `queueShutdownSync` at explicit **11**; the quick/bulk
  price-record closures (`PricingHooks.php:1884,1928`) and
  the variation-bulk record closure
  (`VariationBulkGuard.php:188`) also move 10 → 11, so every
  guard shutdown sync/record is strictly after Woo 10 and
  before the exact-restore flush 999. The r18 priority lock
  was updated 10 → 11 (`Phase2FixRound18ATest` stale-clear
  witness).
- Conversion variant (architect §2):
  `queueShutdownSyncOnConversion` (`:750`, called from
  `bindSyncQueue` `PricingHooks.php:1688`) registers the
  shutdown-11 resync on a save posting grouped/variable
  when the persisted type differs. A variation save under
  the then-variable parent queued nothing, but a same-request
  variable→grouped conversion (generic batch) makes Woo's
  deferred shutdown-10 sync the raw grouped sync; the
  conversion registration re-proves exact at 11. Same-type
  saves pay no extra scan (persisted type read only when a
  grouped/variable type was posted).
- Regressions (`Phase2FixRound19ATest` tests 1–2): generic
  batch consume (seller variation + routine parent PUT,
  entry consumed asserted, raw `["50000","950000"]` →
  exact `["900000","950000"]` + lookup 900000, zero audit);
  products-batch stale-clear (seller refused deep-cut parent
  item, entry cleared asserted, refusal-only audit, exact);
  bulk consume (admin) and quick stale-clear (seller), both
  priority-11 asserted; variable→grouped conversion exact;
  grouped→simple final-type drop (judged price stands);
  deleted parent drop (no resurrection).

## 2. Grouped child trash/restore/delete (wp-woo §2.1)

- `queueParentSyncOnChildEvent` (`RestDispatchGuard.php:808`)
  on `wp_trash_post` + `before_delete_post`, and
  `queueParentSyncOnUntrash` (`:835`) on `untrashed_post`,
  wired in `registerVariationParentSync` (`:658`). Every
  surface funnels through these post events — REST product
  delete bypasses the WC object (`wp_trash_post`/
  `wp_delete_post` in the pinned posts controller), WP list
  trash, bulk trash, cron empty-trash, admin batch delete.
  Non-product posts fast-reject on post type before any query.
- `parentsListingChild` (`:881`): one bounded reverse query
  over meta_key-indexed `_children` rows joined to
  non-trashed product posts, serialized-int (`i:{id};`) and
  serialized-string (`:"{id}";`) spellings, `LIMIT 250`
  candidate rows; each candidate verified in PHP (persisted
  `_children` really contains the child — index-position
  LIKE false positives drop — final type grouped/variable,
  not the child itself, not trashed), then the same
  shutdown-11 `queueShutdownSync`, seller+admin+system,
  zero audit. Variable parents persist no `_children`
  (children derive from post_parent; variation object delete
  defers Woo's validated sync), so in practice this finds
  grouped parents; a stale `_children` from a
  grouped→variable conversion still resyncs exact.
- Parent trash queues no own sync (only a grandparent
  listing it); a child event while the parent is trashed is
  skipped, and parent **restore queues its own sync**
  (grouped/variable), so children changed while the parent
  sat in trash re-prove exact on restore.
- Regressions (tests 3–4): seller+admin child trash
  (900k child → parent `["950000","950000"]` + lookup),
  restore (→ `["900000","950000"]`), permanent delete;
  REST trash bypass shape; admin batch-delete shape; child
  in two parents incl. string-spelled `_children` (only-child
  parent purges to empty); parent trash no-spurious +
  restore-own-sync; grandparent resync; variable parent +
  variation trash/restore no queue; variable product as
  grouped child; non-product no query; index false positive
  verified away; crafted `_children` on simple queues
  nothing. SQL shape asserted (`_children` scope, trash
  exclusion, LIMIT 250).
- Residual, disclosed: a child listed by more than 250
  candidate `_children` rows (incl. false positives) could
  leave parents beyond the bound stale until their next
  routine save; legit bundle counts are far below this.

## 3. Seller force/batch delete (wp-woo §2.2)

- Dispatch refusal in `RestDispatchGuard::guard`
  (`RestDispatchGuard.php:131`, section 4 at `:173`):
  single `DELETE /(products|coupons)/{id}` (variations
  nested included) with a truthy force flag, and
  `POST /(products|coupons)(/{id}/variations)?/batch` with
  a non-empty processed delete list (Woo forces every batch
  item), refused for every non-admin. Suffix-anchored +
  case-insensitive, so wc/v2, wc/v3, wc-analytics and
  generic-batch subrequests land here; wc/v1 delete and the
  abilities `product-delete` already refused above and stay
  refused. Coupons included (matrix `delete_coupon` seller
  null, same seam).
- Existing refusal shape: `WP_Error price_guard_rejected`,
  status 403, `details.reason`
  `product|coupon_force_delete_forbidden` /
  `product|coupon_batch_delete_forbidden`, Persian message
  pointing at trash («حذف دائمی برای فروشنده بسته است؛ آن را
  به زباله‌دان بفرستید تا قابل برگشت باشد. چیزی حذف نشد.»),
  rate-limited audit `price_single_rejected` with
  surface/reason/route + product_id/delete_count.
- Trash/restore preserved: force absent/`false`/`'false'`/
  `'0'` passes (`forceFlag` `:251` mirrors
  `rest_sanitize_boolean`, which runs after pre_dispatch —
  `?force=false` is trashing); batch without delete, empty
  delete, and `delete:[0]` no-ops pass
  (`batchDeleteCount` `:267` counts only items Woo would
  process). Admin passes at the guard entry, force/batch
  unaffected. Note: MetaCapGuard's `pre_delete_post`
  backstop already blocked the seller role at `wp_delete_post`
  (Woo then returned 500 cannot-delete); this layer gives
  the clean audited 403 at dispatch and covers any non-admin
  the role-scoped backstop does not.
- Regressions (test 5): 13 refused shapes (v3/v2/analytics/
  case-variant/variations/coupons, force spellings
  true/'true'/1/'yes', batch incl. create+delete whole-batch
  refusal) each 403 + Persian + one audit; v1 + abilities
  refusals; 10 trash/restore pass shapes unaudited; admin
  all-pass unaudited.

## 4. Test isolation (QA §1, seed 42424242)

- `FixRound4CTest::tearDown` now clears
  `jaam_d_products_handler` (the rowsByIds include-asserting
  handler leaked into the r16 heal tests).
- `Phase2FixRound16ATest` setUp saves + clears the handler,
  tearDown never restores a leaked one; the r19 suite does
  the same and witnesses it.
- Evidence: minimal pair
  (`testRowsByIdsBatchesIncludeAndParents` + both r16 heal
  tests) **OK (3 tests, 62 assertions)**; full suite seed
  **42424242 green** plus fresh seeds 20261219 / 7770019 /
  123456789 / 987654321 (below).

## 5. QA witnesses (QA §4 mutations 13/14/17)

Tests 6–7, each mutation run against the r19 suite, red,
restored hash-identical:

- Create-bind unknown-type fallback: object type `''` +
  persisted grouped binds and resyncs exact; persisted
  simple binds nothing. M7 fallback removed: 1 failure.
- `refreshRestPrice` type check: simple (rows differ and
  rows empty) and variation price props untouched, grouped
  control refreshes. M8 type check removed: 1 failure.
- `bindRestCreateSync` creating check: `creating=false`
  binds nothing, `true` binds. M9 check removed: 1 failure.
- Further mutations, all red: M1 re-bind removed (2
  failures), M2 shutdown 11→10 (3), M3 child event disabled
  (2), M4 `_children` verification removed (1, index false
  positive), M5 force flag always false (1), M6 batch-delete
  count zero (1), M10 conversion queue removed (1), M11
  restore-own-sync removed (1). The trashed-parent PHP
  verify is defence-in-depth behind the SQL trash exclusion
  (asserted in the SQL shape); removing it alone stays green
  by design.

## 6. Files + evidence (exact numbers, portable PHP 8.4.23)

Production (3 existing files, **no new production file**):
`Pricing/RestDispatchGuard.php` 1443 → 1795 (**+352**,
uncapped — force/batch refusal, shutdown queue seam,
child-event reverse lookup; GW21 adequacy at 1443 had no
slack, so this growth must be repriced by C/PM in GW23, not
silently absorbed), `Pricing/PricingHooks.php` 2299 → 2299
(net 0; growth **+47/50**, headroom 3),
`Pricing/VariationBulkGuard.php` 488 → 489 (+1, priority 11).
MetaCapGuard +49/50 headroom 1, Panel +29/50, both untouched.
Tests: new `tests/php/Phase2FixRound19ATest.php` (8 tests,
304 assertions); isolation edits in `FixRound4CTest` +
`Phase2FixRound16ATest`; r18 priority lock 10 → 11.
Final hashes: RestDispatchGuard `6167e9e8…`,
PricingHooks `47e5fb20…`, VariationBulkGuard `8bc106a0…`.

Commands (`~/workspace/wordpress-test/runtime/php/php
vendor/bin/phpunit …`):

- Targeted r19 A: **OK (8 tests, 304 assertions)**.
- Targeted r10–r19 A: **OK (69 tests, 2845 assertions)**.
- Full PHPUnit: **OK (718 tests, 10092 assertions)**
  default and `--order-by=reverse`; random seeds
  **42424242** (was red 2 failures), 20261219, 7770019,
  123456789, 987654321 all same counts (1 pre-existing
  PHPUnit deprecation). Delta vs r18 baseline 710/9788 is
  +8 tests / +304 assertions.
- Growth checker green, no reset/exemption: PricingHooks
  **+47/50** (2299, headroom 3), MetaCapGuard **+49/50**
  (3016, headroom 1), Panel **+29/50** (1819, headroom 21).
- Denominator **83/90 unchanged** (90 production PHP;
  src+inc+template-parts = 83, 7 named shells).
  `tests/php` 61 → 62 files.
- `php -l`: **152 files** (90 production + 62 tests/php)
  clean.

## 7. Residual risks / for E live

E live must probe, seller+admin, exact rows/lookup/response
price + audit count each:

1. Generic batch [variation create under grouped (draft
   50k listed), routine parent PUT] in ONE request → after
   shutdown rows `["900000","950000"]`, lookup min 900000,
   zero audit. Products batch [variation create item,
   refused deep-cut parent update item] likewise (refusal
   audit only). Bulk/quick grouped parent edit followed in
   the same request by a parent save, if reachable live.
2. Variable→grouped conversion in one request after a
   variation save (generic batch) → exact after shutdown;
   grouped→simple conversion judged price stands.
3. Grouped child trash via REST `DELETE` (no force), WP
   list trash and bulk trash, seller+admin → parent rows/
   lookup/GET price exact at request end, zero audit;
   restore child → exact including it; admin force-delete
   child and admin batch delete child → parent exact;
   parent trash/restore rows stand, and child trashed while
   parent in trash + parent restore → exact.
4. Seller `DELETE /wc/v3/products/{id}?force=true` → 403
   Persian, product still published, one audit; seller
   products batch `{delete:[id]}` and variations batch
   delete → 403, nothing deleted (create items in the same
   batch also not created); wc-analytics force/batch delete
   likewise; seller trash + restore still work; admin
   force delete + batch delete unchanged.
5. Shutdown ordering live: Woo deferred raw sync (10) →
   guard resync/record (11) → exact-restore flush (999) on
   shapes 1–3, rows exact after the full request.
6. RestDispatchGuard 1795 lines uncapped (+352 this round):
   GW8+GW21 split/cap repricing before phase 3 stands
   (C/PM, GW23). PricingHooks headroom 3, MetaCapGuard 1.
   Reverse-lookup LIMIT 250 bound and admin-only raw
   surfaces (wc/v1, abilities, CSV) unchanged residuals.
