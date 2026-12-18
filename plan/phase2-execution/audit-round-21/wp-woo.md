# Phase 2 confirmation audit r21 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after micro-fix r20 A+C+E.
Read: `audit-round-20/wp-woo.md` (my r20: 9.87, seller money
YES / integrity NO, commit NO on non-canonical `_children`
spelling missing the reverse lookup), `audit-round-20/
synthesis.md`, `fix-round-20/A.md`, `fix-round-20/
E-integration.md` (PHPUnit 724/10599, live 120/120, GW21
repriced 1.00, GW24 spent). Method: code review with
file:line evidence against pinned WooCommerce 11.3.2 / WP in
`~/workspace/wordpress-test` (read-only), own LIKE/absint
probe over exotic spellings (§3), own suite runs this
session: targeted r20 A **OK (6 tests, 497 assertions)**,
full PHPUnit **OK (724 tests, 10599 assertions)**,
growth-cap green (PricingHooks +47/50 headroom 3,
MetaCapGuard +49/50 headroom 1, Panel +29/50), portable
PHP 8.4.23 — matching A/E exactly. Live WP was not run by
this auditor; E's live matrix was judged. No code edited,
nothing committed/pushed; this file is the only output.

## Score and verdict

- **Score: 9.91 / 10** (r20: 9.87; **delta +0.04**). The
  r20 defect is verified closed (§1), returning −0.05.
  The hunt proved **no new seller-reachable defect** (§§2–3):
  every spelling a seller or admin can plant through a
  named surface is normalized canonical at plant time, and
  the broadened reverse lookup covers the enumerated
  legacy/raw spellings on every child event. Standing
  residuals −0.09 (§4; −0.01 more than r20 for
  RestDispatchGuard 1830 → 1954 lines / 44 methods
  uncapped, GW21 repriced 1.00 by E).
- **Seller money / purchasability safe: YES** — grouped
  parents remain never purchasable, variable checkout
  charges the variation's own price, and no child-event
  shape cuts a surviving purchasable price. Filter/sort,
  REST `price`, lookup and catalogue integrity: **YES**
  within the disclosed residuals (§4: exotic-spelling
  legacy/raw plant, reverse-lookup LIMIT 250 bound,
  admin-only raw surfaces).
- **Commit local incomplete checkpoint: YES** from this
  seat — score above 9.5 and no proven fixable seller
  defect remains. The label must stay explicit: G2 red
  unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75 + 0.55 gate work, GW11 0.10 open, T58 open, T56
  undecided, GW8 1.10 + GW21 1.00 = 2.10 entry before
  phase-3 code, no push (§4). Owner items neither block
  nor unblock the checkpoint; they block any gate pass.

## 1. r20 defect — verified closed

Both halves of the r20 fix direction landed, in the one
file `Pricing/RestDispatchGuard.php` (1830 → 1954, +124,
methods 42 → 44, no new production file).

- **Normalize at plant time.** `canonicalChildren()`
  (`:1517-1537`) is exact Woo parity: `set_children()` is
  `array_filter(wp_parse_id_list((array) $children))`
  (pinned grouped `:226-230`), and `wp_parse_list` filters
  non-scalar entries before `absint` (pinned WP
  `functions.php:5145-5168`), so scalar values absint
  (float integral/fractional, leading-zero, padded,
  signed, `"4301.0"`), nested arrays/objects and zeros
  drop, duplicates dedupe first-occurrence, order and
  keys preserved, a scalar `_children` is a one-child
  list never comma/space-split ((array) cast runs first
  in Woo and here). `normalizePersistedChildren()`
  (`:1591-1611`) runs first inside `applySyncedPrice()`
  (`:1474-1501`) — the one seam every unified-sync apply
  funnels through (`applySyncHeal` record/shutdown-11/
  quick/bulk/child-event/variation-under-grouped,
  `applyTypeClear` conversion) — and rewrites a
  non-canonical row via `update_post_meta` to the
  canonical int array of the displayed children, zero
  audit. Canonical rows are not rewritten, a missing row
  is never created (product-object fallback stands,
  `groupedChildIds():1549-1564` returns null only when
  no row exists; an existing empty/non-list row is `[]`,
  not a fallback), simple/unknown final type is never
  touched, membership is never judged (draft/dead/
  variation/self ids stand; only spelling canonicalizes).
  `update_post_meta` without prev_value updates all rows
  for the key (pinned WP `meta.php:246-248`), so a
  crafted second row is overwritten canonical whenever
  the first row needed the rewrite; a canonical first
  row beside a crafted second needs no write because
  Woo and the guard both read the first row
  (`get_post_meta(..., true)`, pinned product store
  `read_product_data` `[0]` parity) and reverse
  verification drops the second-row nomination (§2).
  The rewrite alone is not a price-row change: exact
  rows/lookup stand without a lookup rewrite.
- **Broaden reverse query + verification (legacy/raw).**
  `parentsListingChild()` (`:935-1002`): 10 LIKE patterns
  over the meta_key-indexed `_children` rows, non-trashed
  product join, LIMIT 250 unchanged — canonical
  `i:{id};`, negative `i:-{id};`, numeric strings ending
  or starting with the id (`:"%{id}";` / `:"{id}%";`:
  leading-zero, padded, signed, `"4301.0"`, trailing
  space), float `d:{id};` / `d:{id}.%` and the
  negative-float pair, scalar meta_value starting or
  ending with the id (scalar `4301` / `"04301"` /
  `" 4301"` / `"4301.5"` persisted verbatim). Literal
  runs are `esc_like`-escaped; only `%` is LIKE syntax
  (the bare id runs are digits). Patterns only nominate;
  verification is canonical —
  `in_array(childId, groupedChildIds(parent), true)`
  plus final type grouped/variable, not self, not
  trashed — so index-key (`[4901 => 9999]`), nested
  (`[[4901]]`), longer-id (`49010`, `'49010'`, `'14901'`,
  scalar `14901`/`49010`), non-numeric-prefix
  (`'x4901'`), simple-parent, trashed-parent and
  self-listing false positives all queue nothing, meta
  and rows untouched, zero audit.
- **Surfaces.** Every named save surface binds the sync
  for a grouped/variable parent, seller+admin, so
  normalization fires at plant time on each: REST create
  (insert-hook bind, `bindRestCreateSync():557-572`),
  REST update routine/priced/type-clear and products-
  batch item (`guardProductRest` → `bindSyncQueue`,
  PricingHooks `:2018-2077`; refused priced saves save
  nothing, so no spelling plants unnormalized), classic
  form (`guardSinglePrice`, PricingHooks `:1591-1655`,
  sync binds even on price rejection because other
  fields save), quick/bulk edit (shutdown-11,
  `bindSyncQueue` shutdown branch), variation save/delete
  under a grouped parent (`queueGroupedParentSync` /
  `queueGroupedParentSyncOnDelete`, `:684-695,1015-1026`),
  conversion to grouped/variable (`applyTypeClear` +
  `queueShutdownSyncOnConversion():751-763`). A posted
  `type=simple` conversion away binds nothing and needs
  nothing: final type simple, crafted `_children` inert,
  and any later conversion back re-enters through a
  bound surface and normalizes then. Surfaces that
  cannot plant the spelling at all: wp/v2 product meta
  (protected `_children` is not registered `show_in_rest`
  meta), custom-fields ajax (`add_meta`/update branch
  refuse `is_protected_meta`, pinned WP
  `post.php:1045`, `ajax-actions.php` update branch),
  seller duplicate/CSV (cap-absent), wc/v1 and abilities
  writes (fail-closed at dispatch for sellers). Admin
  raw surfaces (wc/v1, abilities, CSV import) remain the
  disclosed residual — and even there, the enumerated
  spellings are caught by the broadened reverse lookup
  on the next child event, which then normalizes the
  row at shutdown 11.
- **Child events.** Trash (`wp_trash_post`), permanent
  delete (`before_delete_post`, incl. cron empty-trash
  and admin force/batch delete), restore
  (`untrashed_post` reverse lookup + own sync for a
  restored grouped/variable parent), and publish-ness
  status transitions without a trash event (REST restore
  `status:publish`, publish↔draft/private/future, cron
  `future→publish`) all funnel through
  `queueParentSyncOnChildEvent/Untrash/StatusTransition`
  (`:814-885`, wired `:663-680`) into the same
  shutdown-11 re-binding closure (`queueShutdownSync` /
  `applyShutdownSync`, `:722-784`), so a same-request
  parent save consuming the pending entry cannot neuter
  the resync after Woo's deferred raw sync at shutdown
  10. Trash entry and creation transitions
  (new/auto-draft/inherit) correctly queue nothing
  beyond the trash event itself; non-publish↔non-publish
  queues nothing (validated set is publish-only,
  `syncedPriceRows` grouped branch `:1753-1835`).
  Child events while the parent is trashed skip the
  parent; parent restore re-proves own rows. Parent
  trash/delete queues only a grandparent listing it,
  never its own sync, and final-type re-proof in
  `applySyncHeal():1046-1060` drops converted/deleted
  parents with nothing resurrected.
- **Batch-delete message (synthesis cheap residual).**
  Seller batch-delete refusal now states the whole batch
  was not processed, creates included
  (`RestDispatchGuard.php:209-214`: «هیچ‌کدام از
  آیتم‌های این دسته (ساخت، به‌روزرسانی و حذف) انجام
  نشد»); single force-delete message unchanged, admin
  batch and create-only batch pass unaudited. E live 5
  judged valid (403, nothing created/deleted, one audit).
- **Evidence judged.** A unit locks: 6 tests / 497
  assertions — update table 10 spellings × seller+admin
  each followed by child trash, create/form/batch/
  priced/quick/bulk/variation surfaces, variable-stale/
  simple/missing/unknown-type/empty controls, order/
  dedupe/keys/membership/comma-scalar/bool parity, 14
  legacy spellings planted without sync + restore/
  status/delete/two-parent mirrors, 10 false positives
  + self, batch message; fake `$wpdb` simulates SQL
  LIKE over the real stored meta_value string. Mutations
  M1–M12 all red, restored hash-identical. E live
  120/120 (first pass 88/120 harness-shape only,
  disclosed and corrected on the unchanged tree):
  scalar/float/leading-zero/padded create+update
  canonical persisted with child trash/restore/delete/
  status parent exact, legacy DB-planted scalar/float/
  leading-zero reverse resync with the row canonical
  afterwards, seller batch create+delete whole-batch
  refusal, P1/force/quick spots unchanged, seller+admin,
  exact rows/lookup/response price, zero rejection
  audit on heal/resync. My own targeted + full runs
  reproduce A's counts exactly. **Closed.**

## 2. Meta-shape hunt — no further proven seller defect

- **All spellings, canonical and legacy.** Enumerated
  against `absint` (pinned WP `load.php:1482-1508`:
  `(int)` cast then `abs`, float non-finite → 0):
  int, negative int, float integral/fractional and
  negatives, numeric strings with a single-side affix
  (leading-zero, leading/trailing space, sign,
  `".0"`/`".5"` suffix, trailing junk) — all either
  normalized at plant time on every named surface or
  nominated by the 10 reverse patterns and verified
  canonical for legacy rows. Bool `true` in the array
  (`b:1;`, child 1 only) and combined both-side affixes
  (`" 4301.5"`, `"04301.0"`, `"+4301.0"`, `"\t4301\n"`,
  `"x4301y"`, scientific string `"4.301e3"` — my own
  probe confirms each absints to the child yet misses
  all 10 patterns) are closed by normalization on every
  create/update sync surface; they survive only as a
  pre-existing row planted through a raw surface with
  no sync (admin wc/v1 / abilities / CSV), until a
  routine parent save normalizes it. That is A's
  disclosed residual, inside the admin-raw class, not a
  seller shape: no seller surface writes `_children`
  without the sync bind (§1), and there is no production
  catalogue yet in which a seller-planted pre-r20 row
  could already sit. Scalar bool `true` persists as
  meta_value `1` and is nominated by the scalar
  patterns for child 1; scalar float persists as its
  decimal string and is nominated likewise.
- **Structural shapes.** Nested arrays/objects inside
  `_children` are filtered by Woo's `wp_parse_list` and
  by `canonicalChildren` alike — the child never
  displays, so no stale parent can form. A whole-row
  object (raw-plant only; JSON meta_data cannot create a
  PHP object) reads through `(array)` cast in both Woo
  and the guard, and an int/string prop spelling is
  nominated by the same patterns. Double-serialized
  string values read back as a scalar string absinting
  to 0 in both Woo and the guard and normalize to `[]`.
  Non-sequential/string keys with int values are already
  canonical (`raw === canonical`, no rewrite needed)
  and match `i:{id};` in reverse. Duplicate `_children`
  rows: first row is truth for Woo and guard alike;
  a non-canonical first row rewrites all rows canonical,
  a canonical first row makes later rows inert
  nominations that verification drops — display, rows
  and lookup never diverge. Meta-key case/whitespace
  variants (`_Children`, ` _children`) are inert: the
  meta cache is keyed by the exact stored key (pinned
  WP `meta.php:710-725`), so Woo never displays them
  and reverse nominations verify-drop. `_children` on a
  variation or simple product is inert and untouched.
- **Neighbouring meta.** `_children` is still the only
  non-internal, non-sensitive product meta key whose
  spelling feeds a reverse lookup or a synced price:
  price/date keys are seller-refused in `meta_data`
  (`PRODUCT_SENSITIVE_META`, PricingHooks `:692-695`,
  id-form resolved against persisted meta), internal
  keys (`_price`, `_stock_status`, `_visibility`, …,
  pinned product store `:35-84`) are excluded from
  `meta_data` writes by Woo itself, and
  `_upsell_ids`/`_crosssell_ids` spellings move no
  money, filter row or lookup. Grouped child price
  reads take the child's first `_price` row, Woo
  `get_price` parity; variable rows are the distinct
  variation rows, validated per variation. No new
  meta-shape money/integrity defect found.
- **Bounds.** Reverse-lookup LIMIT 250 stands, now with
  broader nomination (false-positive spellings such as
  `['x4301']` consume candidate slots before verification
  drops them). A child listed — or false-positive
  nominated — by more than 250 candidate rows can still
  leave a parent beyond the bound stale on a child
  event. This was already true of canonical listings in
  r19/r20 and was ruled a disclosed bound inside the
  large-class residual, not a defect; legit bundle
  counts are far below it, and the fix (paginated
  candidate scan) belongs with the GW21 split. Not
  double-counted, not new.

## 3. Other hunt results — no further proven seller defect

- **Parent trash/restore/delete, variation post events,
  status transitions, duplicate/import, cron,
  abilities/wc/v1/wc-analytics:** unchanged from r20 §3
  and re-judged against the r20 diff, which touches
  only `_children` canonicalization, reverse patterns
  and the batch message. Nothing in the diff reopens
  queue-consume, force/batch delete refusal
  (`guard():173-222`, `forceFlag`/`batchDeleteCount`
  parity intact), or the shutdown-11 ordering against
  Woo's deferred sync (10) and exact-restore (999).
  Child reprice with no parent save and scheduled-sale
  start/end on a grouped child remain the accepted
  Woo-parity staleness class; the reverse lookup covers
  their later trash/restore/delete/status.
- **Normalization side effects:** the rewrite is
  zero-audit truth, not a price decision; it never
  changes membership, order or displayed children, so
  REST `grouped_products` and storefront order stand.
  It fires only for proven grouped/variable final type,
  so a crafted `_children` on a simple product is never
  laundered into a judged shape. Exact price rows beside
  a normalized row stand without a lookup rewrite —
  no spurious `woocommerce_updated_product_price`, no
  transient churn beyond the existing sync apply.

## 4. Residuals and owner items

Residuals −0.09 standing: abilities guard fail-closes
only the `woocommerce/*` prefix −0.01; REST identity
fee/shipping/tax not judged −0.01; ledger/G2 33 partial,
actuals unrecorded, G2 red unsigned −0.02; held queue
500 dedupe cap −0.01; large classes at frozen baselines
(MetaCapGuard +49/50 headroom 1, PricingHooks +47/50
headroom 3, RestDispatchGuard now **1954 lines / 44
methods uncapped**, GW8 split debt) −0.03; slug without
shortcode check, owner-accepted −0.005; multi-row revert
collapse latent −0.005. Reverse-lookup LIMIT 250 bound,
exotic-spelling legacy/raw-plant residual (§2) and
admin-only raw surfaces sit inside the large-class/
abilities residuals, not double-counted. Deduction
table: residuals −0.09, no proven defect → **9.91/10**
(r20 9.87, delta +0.04; r20 fix returned +0.05, guard
growth −0.01).

Owner items, separate, not code defects: **G2 red and
unsigned** (session/signatures, accepted value zero),
**T56** coupon-cap source undecided, **T58** operator/
real data (the ledger's 1 open task; 28 built / 33
partial / 1 open, remaining 6.75 + 0.55 gate work,
actuals 0/62), **GW11** lazy tab-5 limitation 0.10 open
with no recorded acceptance, **GW8 1.10 + GW21 1.00 =
2.10** entry program before phase-3 code (GW21 repriced
0.95 → 1.00 by E at 1954 lines: core 0.85 + QA 0.10 +
delivery/docs 0.05; incl. RestDispatchGuard split/cap
and PricingHooks headroom 3; out of gate/load, 2-day
entry capacity stands), merchant/seller data, push/CI,
PHP coverage measurement. None blocks or unblocks the
incomplete checkpoint from this seat; all block a gate
pass and phase-3 entry until the entry program runs.

## Result

The r20 seam is verified closed both ways: the unified
sync rewrites any non-canonical persisted `_children` to
the canonical int array of the displayed children at
plant time on every named surface (REST create/update/
batch/priced, classic form, quick/bulk, variation-under-
grouped, conversion; seller+admin, zero audit, membership
and order unjudged), and the reverse lookup's 10 patterns
plus canonical verification catch the enumerated
scalar/float/leading-zero/padded/signed legacy spellings
on child trash/restore/delete/status, normalizing the
row at shutdown 11 — suites green on own runs (724/10599,
targeted 6/497, growth-cap green), E's live 120/120
judged valid, batch-delete refusal now states the whole
batch was not processed. The meta-shape hunt found no
further seller-reachable defect: combined-affix and
scientific spellings, `[true]`, nested/object/duplicate-
row and key-variant shapes are either normalized at
plant time, inert in Woo and guard alike, or confined
to the disclosed admin-raw/legacy residual with the
LIMIT 250 bound. **Score 9.91/10 (delta +0.04 vs r20).
Seller money safe: YES (filter/REST/catalogue integrity
YES within disclosed residuals). Commit local incomplete
checkpoint: YES** from the WP/Woo seat, labelled G2 red
unsigned, accepted 0%, ledger 28/33/1, remaining
6.75 + 0.55 gate work, GW11 0.10 open, T58 open, T56
undecided, GW8 1.10 + GW21 1.00 before phase-3 code.
No push; G2 stays red and unsigned.
