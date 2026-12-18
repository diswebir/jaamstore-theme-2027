# Phase 2 confirmation audit r20 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after micro-fix r19 A+E.
Read: `audit-round-19/wp-woo.md` (my r19: 9.78, seller money
YES / integrity NO, commit NO on child trash/restore/delete +
seller force/batch delete), `audit-round-19/synthesis.md`
(consume leak + test isolation convergent),
`fix-round-19/A.md`, `fix-round-19/E-integration.md`
(PHPUnit 718/10102, live 70/70, GW21 repriced 0.95).
Method: code review with file:line evidence against pinned
WooCommerce 11.3.2 / WP in `~/workspace/wordpress-test`
(read-only), own probe against shipped
`RestDispatchGuard::queueParentSyncOnChildEvent` (§2), own
suite runs this session: targeted r19 A **OK (8 tests, 314
assertions)**, full PHPUnit **OK (718 tests, 10102
assertions)**, growth-cap green (PricingHooks +47/50 headroom
3, MetaCapGuard +49/50 headroom 1, Panel +29/50), portable
PHP 8.4.23 — matching E exactly. Live WP was not run by this
auditor; E's live matrix was judged. No code edited, nothing
committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.87 / 10** (r19: 9.78; **delta +0.09**). All r19
  defects verified closed (§1), returning −0.15. The hunt
  proved **one new defect on the same child-event seam**
  (§2): a grouped parent whose persisted `_children` is a
  non-canonical spelling a seller can plant via
  `meta_data[_children]` (scalar id, float/leading-zero/
  padded numeric in the array) displays and syncs exact,
  but the reverse lookup misses it, so child
  trash/restore/delete/status leaves the parent stale low,
  seller+admin, zero audit. −0.05. Standing residuals −0.08
  (§4; +0.01 for RestDispatchGuard 1443 → 1830 uncapped).
- **Seller money / purchasability safe: YES** — grouped
  parents remain never purchasable, variable checkout
  charges the variation's own price, and §2 removes or
  hides a purchasable child rather than cutting a surviving
  purchasable price. Filter/sort, REST `price`, lookup and
  catalogue integrity: **NO**.
- **Commit local incomplete checkpoint: NO** from this seat —
  score above 9.5 but a proven fixable seller defect remains
  (§2), and the governing rule is average above 9.5 **and**
  no proven defects. G2 red/unsigned, T56, T58, GW11,
  GW8+GW21 (repriced 1.10 + 0.95 = 2.05) remain owner items,
  separate (§4); no push either way.

## 1. r19 defects — verified closed

- **Queue-consume leak (synthesis #1).**
  `queueShutdownSync` (`RestDispatchGuard.php:720-738`) is
  the one shutdown-11 seam; the closure calls
  `applyShutdownSync` (`:773-782`), which re-binds before
  apply unless a type-clear purge was pending (the purge
  resyncs exact itself and consumes by design). A later
  same-request parent save consuming/stale-clearing the
  entry (routine/priced form/REST, products-batch item,
  refused priced bind-false) no longer neuters the resync
  after Woo's deferred raw sync (shutdown 10, pinned
  `class-wc-post-data.php:43`); final-type re-proof in
  `applySyncHeal` (`:1014-1030`) drops converted/deleted
  parents with nothing resurrected. Quick/bulk
  `bindSyncQueue` (`PricingHooks.php:1680-1690`) registers
  through the same seam at explicit 11; quick/bulk price
  record closures (`PricingHooks.php:1882,1926`) and
  variation-bulk record (`VariationBulkGuard.php:184`) also
  11, before exact-restore 999 (grouped/variable `_price`
  sentinel-skipped there, `RestSaleDates.php:356-390`).
  Conversion variant `queueShutdownSyncOnConversion`
  (`:754-763`): variable→grouped same-request after a
  variation save registers the 11 resync; same-type saves
  pay no scan. Order between the two priority-11 closures
  (sync vs record) is safe both ways: record-first consumes
  and sync re-binds; sync-first leaves record a no-op sync
  plus history from exact rows. E live 1–3,7 judged valid
  (generic `/batch/v1` Woo subrequests 400
  `rest_batch_not_allowed` — unreachable shape, disclosed;
  bulk variation+parent and products/batch are the live
  one-request shapes, batch-sequence consume unit-locked).
  **Closed.**
- **Grouped child trash/restore/delete (r19 §2.1).**
  `queueParentSyncOnChildEvent` (`:812-824`) on
  `wp_trash_post` + `before_delete_post`,
  `queueParentSyncOnUntrash` (`:839-849`) on
  `untrashed_post` (reverse lookup + own sync for a restored
  grouped/variable parent), and E's
  `queueParentSyncOnStatusTransition` (`:866-880`) on
  `transition_post_status` for publish-ness changes without
  a trash event (REST restore `status:publish`, publish→
  draft/private, draft→publish, cron `future→publish`),
  wired at `:658-677`. Trash entry excluded (already
  queued), creation transitions excluded, non-publish↔
  non-publish correctly queues nothing (validated set is
  publish-only, `syncedPriceRows:1664`). Reverse lookup
  `parentsListingChild` (`:916-976`): one bounded
  meta_key-indexed `_children` query, non-trashed product
  parents, int/string serialized spellings, LIMIT 250,
  PHP verification (really listed, grouped/variable, not
  self, not trashed). Trashed parent skipped, restore
  re-proves own rows; parent trash queues only a
  grandparent. Every surface funnels through the post
  events: REST/WP-list/bulk trash, admin force/batch
  delete, cron empty-trash (`before_delete_post`), wp/v2
  product delete/status (`product` is `show_in_rest`,
  pinned `class-wc-post-types.php:418`). E live 4–5 judged
  valid seller+admin. **Closed for canonical `_children`
  spellings; §2 is the non-canonical residue.**
- **Seller force/batch delete (r19 §2.2).** Dispatch
  refusal in `guard` (`:173-222`): single
  `DELETE /(products|coupons)/{id}(/variations/{id})?` with
  truthy force, batch `POST …/batch` with a processed
  delete list, suffix-anchored case-insensitive (wc/v2,
  wc/v3, wc-analytics), audited Persian 403, trash/restore
  preserved. `forceFlag` (`:251-259`) is exact
  `rest_sanitize_boolean` parity (pinned WP
  `rest-api.php:1661-1672`): `'false'`/`'0'`/empty-array
  trash, every other non-empty value refuses — including
  `[1]`, `'yes'`, `'FALSE'` correctly passing as trash.
  `batchDeleteCount` (`:267-278`) matches Woo's
  `batch_items` processing (pinned
  `class-wc-rest-controller.php:313-356`): string/float/
  `true` items count and refuse (Woo would force-delete
  `(int)` of them), `[0]`/`[{id:0}]`/nested `[[id]]`/
  `{ID:id}` pass as Woo no-ops/errors, associative
  `{id:…}` delete counts via its values, query-string
  `delete[]` refused via the same merged `get_params` Woo
  reads. Trailing slash is stripped before dispatch
  (`rest-api.php:496` `untrailingslashit`), method override
  (`_method`/header) is normalized before `rest_pre_dispatch`
  (pinned `class-wp-rest-server.php:437-443`), force in
  JSON vs query resolves through the same `get_param` Woo
  reads. Non-REST permanent delete stays blocked by
  MetaCapGuard `pre_delete_post` (seller, audited,
  `MetaCapGuard.php:345-356`) behind the cap decision
  (trash-view bulk delete, empty-trash, ajax delete-post on
  an already-trashed product, wp/v2 `force=true` singular
  route the regex does not claim) — clean-403 shape differs
  there, deletion does not happen. Admin unaffected. E
  live 6 judged valid. **Closed.**
- **Test isolation + QA witnesses (synthesis #4/#6):**
  seed 42424242 green in E and in my full run; witnesses
  inside the r19 suite (314 assertions incl. E's 10).
  **Closed** from this seat.

## 2. New proven seller defect — non-canonical `_children` spelling misses reverse lookup

`_children` is **not** an internal meta key (pinned
`class-wc-product-data-store-cpt.php:35-75` list has no
`_children`), and the seller sensitive-meta refusal covers
only price/date keys (`PricingHooks.php:692-695`), so
`meta_data[_children]` writes raw meta through
`MetaDataUtil::update` → `update_meta_data` →
`save_meta_data`. On update, `save_meta_data()` runs first
and the grouped store rewrites `_children` only when the
children prop changed (pinned grouped store `:24-42`,
product store `update()`), so a meta-only PUT persists the
posted spelling verbatim; on create the forced prop write
runs before `save_meta_data()`, so the meta spelling
overwrites it there too. Woo then reads it back through
`set_children` → `wp_parse_id_list` (pinned grouped
`:228-230`, WP `functions.php:5164-5168`), which absints
every spelling below to the same child id — the child
displays on the grouped page, REST `grouped_products`
lists it, and the guard sync proves rows/lookup/response
exact (`groupedChildIds` scalar → null → product-object
fallback, `RestDispatchGuard.php:1473-1485`;
`syncedPriceRows` grouped branch). The save looks perfect.

The reverse lookup only recognises two spellings
(`parentsListingChild:944-954`): `i:{id};` and
`:"{id}";`. Persisted spellings it misses, all
seller-plantable in one PUT/POST and all display/sync-exact
at plant time:

- scalar `meta_data[_children] = 4301` (or `"4301"`):
  meta_value `4301`, neither LIKE matches, and even a
  candidate row would fail verification
  (`groupedChildIds` returns null for non-array meta, so
  `listed` stays false, `:958-970`);
- float in array `[4301.0]`: serialized `d:4301;`;
  `[4301.5]` absints to 4301, serialized `d:4301.5;`;
- numeric strings `["04301"]`, `["4301.0"]`, `[" 4301"]`,
  `["+4301"]`: serialized with the padding, LIKE misses
  (verification `(int)` cast would pass if returned).

Sequence: grouped parent exact rows `["900000","900000"]`
via scalar `_children` listing only the published 900k
child → seller trashes that child (REST DELETE no force,
WP list, bulk — all designed seller shapes) → no parent
queued, rows/lookup/REST `price` stay 900000 with zero
visible children, zero audit, indefinitely until a routine
parent save. Mirror: restore/republish/delete/status of
the child, admin actor, two-parent and grandparent shapes
all inherit the miss. Own probe against shipped
`queueParentSyncOnChildEvent` with a LIKE-simulating
`$wpdb` stub: scalar int, scalar string, `[4301.0]` and
nested `[[4301]]` → pending `[]`, no shutdown action;
int-array control `[4301]` → pending `[4300]`, shutdown
11 registered (nested is purge-direction only — absint of
an array is 1, so it never displays the child — and is not
counted). This is the r19 §2.1 stale-parent class on a
crafted meta spelling, the exact shape family this guard
exists to close. **Proven by code chain + probe, fixable,
blocking.** −0.05.

Fix direction (for the fix round, not done here): normalize
at the seam that already proves truth — when the unified
sync applies to a grouped parent, rewrite persisted
`_children` to the canonical int array of the displayed
children (closes every spelling at plant time, seller+admin,
zero audit), and/or broaden the reverse query (scalar
equality, `d:{id}` patterns) plus verification
normalization (scalar/float/numeric-string cast). Locks:
seller+admin scalar/float/leading-zero plant → child
trash/restore/force-delete/status → parent rows/lookup
exact zero audit; canonical shapes unchanged; E live same
shapes.

## 3. Other hunt results — no further proven seller defect

- **Parent trash/restore/delete.** Seller trash of grouped/
  variable parent, child events while trashed, restore via
  untrash link / REST status PUT / trash→draft→publish all
  re-prove own rows (transition own-sync fires on the
  publish leg). Bulk trash of parent+child in either order
  ends exact (queued-then-trashed sync applies to the
  trashed parent; skipped-then-restored re-proves). Admin
  batch delete parent+child either order: no resurrection
  at shutdown 11 (final-type drop). Admin force-delete
  grouped parent reparents children to 0 with own judged
  prices (pinned products v2 controller delete branch);
  variable parent force-delete deletes variations, seller
  shape refused at dispatch. Variable parent restore
  resurrecting an individually-trashed variation is Woo
  behaviour with exact rows after own sync — standing.
- **Variation post-level events.** Object save/delete
  (REST, form remove, bulk) defers Woo's validated variable
  sync and queues the grouped-parent resync; seller REST
  variation update/delete stays cap-denied fail-closed.
  Post-level variation trash/status has no seller surface
  (`product_variation` not `show_in_rest`/no list UI,
  pinned `class-wc-post-types.php:423-437`); cron
  empty-trash of an already-trashed variation and admin
  scheduled variation publish leave variable rows as Woo
  itself leaves them — admin/Woo-parity residual, not
  counted. Grouped-child scheduled publish is covered by
  the transition hook (better than Woo).
- **Status transitions.** Publish-ness is the exact
  validated-set boundary: draft↔private↔pending↔trash
  queue nothing beyond the trash event, `future→publish`
  cron and `publish→future` queue, parent `future→publish`
  re-proves own rows. Visibility/stock changes do not move
  the validated grouped set (display is status-only,
  pinned `wc_products_array_filter_visible_grouped`);
  variation stock/visibility object saves defer the
  variable sync. Child reparent via REST `parent_id`
  remains the r19-judged opposite-direction shape (no
  stale-low planted, no seller gain).
- **Duplicate / import.** Duplicate is admin-only
  (`manage_woocommerce`), always draft; every seller/admin
  publish surface then binds the sync or the transition
  own-sync, so clone rows never reach the published filter
  unjudged. Woo CSV import is admin-only (`import` cap
  absent from the seller matrix) — grouped/variation/status
  raw-sync residual unchanged. Jaam price-batch CSV
  excludes grouped parents and writes variations through
  object save (deferred variable sync); grouped-child
  reprice staleness there is the accepted child-reprice
  class, as is Woo scheduled-sale start/end on a grouped
  child (judged price, parent lookup stale until parent
  save — Woo parity).
- **Cron.** Empty-trash child/parent/grandparent shapes
  exact (§1); scheduled publish child/parent exact;
  scheduled sales above. No cron shape deletes seller-side
  or bypasses the child-event hooks.
- **Abilities / wc/v1 / wc-analytics.** Seller write
  abilities and wc/v1 product/coupon writes incl. delete
  fail-closed at dispatch; wc-analytics force/batch delete
  refused by the suffix anchor (E live 6). Admin raw
  surfaces (wc/v1, abilities, CSV) unchanged residuals.

## 4. Residuals and owner items

Residuals −0.08 standing: abilities guard fail-closes only
the `woocommerce/*` prefix −0.01; REST identity fee/shipping/
tax not judged −0.01; ledger/G2 33 partial, actuals
unrecorded, G2 red unsigned −0.02; held queue 500 dedupe cap
−0.01; large classes at frozen baselines (MetaCapGuard
+49/50 headroom 1, PricingHooks +47/50 headroom 3,
RestDispatchGuard now **1830 lines / 41 methods uncapped**,
GW8 split debt) −0.02; slug without shortcode check,
owner-accepted −0.005; multi-row revert collapse latent
−0.005. Reverse-lookup LIMIT 250 (A-disclosed; a child
listed by >250 candidate `_children` rows can leave parents
beyond the bound stale) sits inside the large-class/bound
residual, not double-counted. Admin-only raw surfaces are
inside the abilities/large-class class. Deduction table:
residuals −0.08, §2 defect −0.05 → **9.87/10** (r19 9.78,
delta +0.09; r19 fix returned +0.15, new spelling defect
costs −0.05, guard growth −0.01).

Owner items, separate, not code defects: G2 red and unsigned
(session/signatures), T56 coupon-cap source, T58 operator/
real data, GW11 lazy tab-5 limitation (0.10 open), GW8 1.10
+ GW21 0.95 (repriced by E at 1830 lines; entry 2.05 before
phase-3 code, incl. RestDispatchGuard split/cap and
PricingHooks headroom 3), merchant/seller data, push/CI, PHP
coverage measurement. None blocks or unblocks the checkpoint
from this seat; §2 does.

## Result

The r19 seam is verified closed: the shutdown-11 closure
re-binds so a same-request parent save cannot consume the
resync (quick/bulk and conversion variants included),
grouped child trash/restore/delete and publish-ness status
transitions resync parents seller+admin zero audit, and
seller permanent force/batch delete is refused at dispatch
with trash/restore preserved and admin unaffected — suites
green on own runs (718/10102, targeted 8/314, growth-cap
green), E's live 70/70 judged valid. The hunt proved the
same integrity class through a crafted `_children`
spelling: `meta_data[_children]` scalar/float/padded-numeric
values persist verbatim, display and sync exact at plant
time, but miss the reverse lookup's two LIKE spellings, so
the child's later trash/restore/delete/status leaves the
grouped parent stale low seller+admin zero audit. **Score
9.87/10 (delta +0.09 vs r19). Seller money safe: YES
(filter/REST/catalogue integrity NO). Commit local
incomplete checkpoint: NO** from the WP/Woo seat until
non-canonical `_children` spellings are normalized or
reverse-matched, locked seller+admin with E live. No push;
G2 stays red and unsigned.
