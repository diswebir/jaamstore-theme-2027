# Phase 2 confirmation audit r19 — WordPress/WooCommerce Senior

Basis: HEAD `aea1316`, uncommitted phase-2 tree in
`~/workspace/jaamstore-muse-edite`, after micro-fix r18 A+C+E.
Read: `audit-round-18/wp-woo.md` (my r18: 9.75, seller money
YES / integrity NO, commit NO on create + variation-under-
grouped + response body), `audit-round-18/synthesis.md`,
`fix-round-18/A.md`, `fix-round-18/E-integration.md` (PHPUnit
710/9788, live probes 1–11). Method: code review with
file:line evidence against pinned WooCommerce 11.3.2 / WP in
`~/workspace/wordpress-test` (read-only), own cap-decision
probe against shipped `MetaCapGuard::decide`, own suite runs
this session: targeted r18 A **OK (9 tests, 238 assertions)**,
full PHPUnit **OK (710 tests, 9788 assertions)**, growth-cap
green (PricingHooks +47/50 headroom 3, MetaCapGuard +49/50
headroom 1, Panel +29/50), portable PHP 8.4.23 — matching A/E
exactly. Live WP was not run by this auditor; E's live matrix
was judged. No code edited, nothing committed/pushed; this
file is the only output.

## Score and verdict

- **Score: 9.78 / 10** (r18: 9.75; **delta +0.03**). All three
  r18 defects verified closed (§1), returning −0.15 −0.03.
  The hunt proved **one new defect family on the delete
  seam** (§2): a grouped child's trash/restore/delete never
  resyncs the parent (stale low rows/lookup/REST price,
  seller+admin, zero audit), and the same seam lets the
  seller **permanently force-delete** any product (single
  `force=true`, batch delete always force) against the
  matrix's seller `delete_product: null`. −0.15. Standing
  residuals −0.07 (§4).
- **Seller money / purchasability safe: YES** — grouped
  parents remain never purchasable (pinned
  `class-wc-product-grouped.php:84-86` `is_purchasable() ===
  false`, price html from visible children only), variable
  checkout charges the variation's own price, and §2 removes
  or hides purchasable children rather than cutting a
  surviving purchasable price. Filter/sort, REST `price`,
  lookup and catalogue integrity: **NO**.
- **Commit local incomplete checkpoint: NO** from this seat —
  score above 9.5 but a proven fixable seller defect remains
  (§2), and the governing rule is average above 9.5 **and**
  no proven defects. G2 red/unsigned, T56, T58, GW11,
  GW8+GW21 remain owner items, separate (§4); no push either
  way.

## 1. r18 defects — verified closed

- **REST create grouped parent (r18 §2.1).**
  `RestDispatchGuard::bindRestCreateSync`
  (`RestDispatchGuard.php:448-475`) binds the unified sync
  for the final id on create (grouped/variable object type,
  empty-type persisted fallback, simple/external/variation
  fast-reject), called in `recordProductRest`
  (`PricingHooks.php:2214`) before `recordSinglePrice`
  applies it — after the post-save review, so a review
  revert is re-proved exact in the same request. Single,
  batch-item and wc-analytics create all reach the same
  per-item guard + insert hook; routine and priced branches
  alike, since the bind no longer depends on the guard
  branch. `applySyncHeal` (`:627-642`) still re-proves the
  persisted term, consumes the entry on every attempt,
  writes exact validated rows + lookup, zero audit,
  empty-validated purges/stays empty. E live 1–4 judged
  valid: seller+admin create/batch/analytics/priced/
  `meta_data[_children]` exact rows/lookup/response, draft-
  only create empty, variable/simple/form create unchanged.
  **Closed.**
- **Variation under grouped parent (r18 §2.2).**
  `queueGroupedParentSync` (`:560-585`) on
  `woocommerce_after_product_object_save` and
  `queueGroupedParentSyncOnDelete` (`:599-607`) on
  `woocommerce_pre_delete_product` (pinned
  `abstract-wc-data.php:266` `woocommerce_pre_delete_{object_type}`,
  object_type `product` for variations too,
  `abstract-wc-product.php:43`), wired at
  `PricingHooks.php:72`. Grouped parent queues the sync at
  **shutdown 11** — strictly after Woo's deferred raw sync
  (shutdown 10, `class-wc-post-data.php:43`) and before the
  exact-restore flush (999); one registration per parent per
  request; variable parent queues nothing (deferred DISTINCT
  sync is validated parity); parentless products fast-reject
  on the prop; refused saves never reach after-save. E live
  5–7 judged valid (seller+admin create, admin REST
  update/delete, seller form-ajax save/remove with seller
  REST variation update/delete 403 fail-closed, variable
  control exact). **Closed** for object save/delete shapes;
  post-level trash/delete is §2.
- **Response body price (r18 §3).** `refreshRestPrice`
  (`:487-508`) refreshes the grouped/variable object's price
  prop from final stored rows (first row = validated min,
  empty-validated `''`) in the insert hook after the sync —
  the same object Woo prepares create/update/batch/analytics
  responses from; simple/variation untouched, no
  `rest_prepare` tax on reads. E live 8–9 judged valid: PUT/
  batch/analytics response `900000` against exact storage/
  lookup/GET seller+admin, variable stale and empty-validated
  responses exact. **Closed.**

## 2. New proven seller defect — child trash/restore/delete seam

### 2.1 Grouped child trash/restore/delete never resyncs the parent

A grouped child is a simple product with `parent_id` 0, so
neither Woo's deferred parent sync
(`abstract-wc-product.php:1721-1726`, parent_id only) nor
the r18 `queueGroupedParentSync` (`RestDispatchGuard.php
:570-573`, grouped parent_id only) ever queues for it, and
core registers **no** `wp_trash_post` / `untrashed_post` /
`transition_post_status` / `before_delete_post` /
`woocommerce_rest_delete_product` hook anywhere in Pricing
(grep-verified). REST product delete does not even use the
WC object: pinned `class-wc-rest-posts-controller.php
:415-483` calls `wp_trash_post` / `wp_delete_post(force)`
directly, so `woocommerce_pre_delete_product` never fires
on that surface either.

Seller reachability is by design for trash:
`CapabilityMatrix.php:87` grants seller `trash_product` via
`edit_products`, `MetaCapGuard::decide` (`MetaCapGuard.php
:243-256`) maps seller `delete_product` on a non-trash
product to `['edit_products']` and `untrash_post` likewise
(own probe: publish/draft → `edit_products`, trash →
`do_not_allow`, untrash → `edit_products`).

Sequence: grouped parent exact rows `["900000","950000"]`,
lookup 900000/950000 → seller trashes the published 900k
child (REST `DELETE /wc/v3/products/{child}`, WP list
trash, or batch) → child unpublished, parent `_children`
still lists it, rows/lookup/REST `price` still 900000,
grouped page shows only the 950k child, zero audit, standing
indefinitely until a routine parent save. Mirror shapes:
admin trash/delete of the child (same stale parent — truth
resync is seller+admin parity everywhere else); seller
restore of a previously-trashed cheap child to publish
(untrash restores `_wp_trash_meta_status`) while parent rows
exclude it (stale high); permanent child delete (§2.2)
leaves the dead id in `_children` with its price in the
rows. This is not the accepted Woo-parity child-reprice
residual: trash/delete is a catalogue-integrity event the
seller is explicitly granted, on the same filter/REST truth
the unified sync exists to guarantee, and it is fixable in
the same seam. **Proven by code chain + cap probe, fixable,
blocking.** −0.08.

Fix direction (for the fix round, not done here): hook
child status/delete events (`wp_trash_post`,
`untrashed_post`, `before_delete_post`, and/or
`transition_post_status` for `product`), reverse-lookup
grouped parents whose `_children` contains the child, queue
the unified sync at shutdown 11, zero audit, seller+admin.
Locks: seller+admin child trash/restore/force-delete →
parent rows/lookup exact zero audit; parent trash/restore
unchanged; E live same shapes.

### 2.2 Seller permanent force-delete against the matrix

`CapabilityMatrix.php:89` `delete_product` seller `null`,
`:88` `empty_trash` seller `null`, and the closed cap list
(`:33-54`) holds no `delete_*` product cap — permanent
deletion is admin-only by design. But `MetaCapGuard::decide`
cannot see the REST `force` flag: it grants
`['edit_products']` for any non-trash product, and pinned
REST delete (`class-wc-rest-posts-controller.php:415-483`)
then honours `force=true` with `wp_delete_post($id, true)`.
Batch delete is worse: pinned `class-wc-rest-controller.php
:313-356` sets `force => true` on **every** batch delete
item, and batch permission is `edit_others_posts` →
`edit_others_products`, which the seller holds. So the
seller can permanently delete any product — grouped child
(parent left stale per §2.1), grouped/variable parent
(variations force-deleted via `delete_post_data`,
`class-wc-post-data.php:525-565`), simple catalogue — with
no trash recovery and no audit hook on the path. Own probe
confirms the cap decision; matrix `allows(delete_product)`
is false for the seller. **Proven, fixable, blocking.**
−0.07. (Security seat convergence expected; counted once
here as catalogue integrity.)

Fix direction: refuse seller force-delete at
`rest_pre_dispatch` (DELETE product route with truthy
`force`, batch `delete` non-empty, wc-analytics equivalents)
with audit, keeping trash/untrash as designed; or make the
meta-cap decision force-aware. Locks: seller single force +
batch delete refused audited, seller trash/restore still
work, admin force/batch unchanged; E live.

## 3. Other hunt results — no further proven seller defect

- **Trash/restore/delete parent.** Seller trash of a grouped
  parent unpublishes it (lookup row remains but catalogue
  queries join published posts; no filter harm), restore
  returns it to its pre-trash status with rows as at trash —
  exact unless a child changed meanwhile (§2.1 class).
  Variable parent trash trashes variations
  (`class-wc-post-data.php:587-613` `delete_variations(id,
  false)`), restore untrashes all trashed variations
  (`class-wc-product-variable-data-store-cpt.php:1069-1089`)
  — Woo behaviour, rows unchanged; resurrecting an
  individually-trashed variation on parent restore is an
  admin-shaped edge inside §2.1's fix seam. Seller permanent
  parent delete is §2.2; admin parent delete leaves children
  published at their own judged prices, no parent filter.
- **Duplicate publish.** Duplicate requires
  `manage_woocommerce` (pinned
  `class-wc-admin-duplicate-product.php:45`), which the
  seller lacks — admin-only creation, always draft (`:171`),
  clone save raw-syncs grouped rows incl. draft children.
  Every publish surface the seller or admin then uses (form,
  REST status, quick, bulk, scheduled form) binds the sync,
  so poison/stale rows never reach the published filter.
  Admin publish via abilities/wc-v1/CSV is the standing
  trusted-actor residual (§4). No defect.
- **CSV import grouped (admin).** Woo importer requires
  `edit_products` + `import`; seller closed cap list has no
  `import`, so seller CSV is cap-blocked. Admin CSV grouped
  create/update raw-syncs unjudged — admin-only residual,
  unchanged. Jaam price-batch CSV excludes grouped parents
  (`WooPriceRepository.php:53` type `simple`/`variable`
  only, variations expanded), so no seller grouped price
  write there.
- **Abilities create.** Seller non-admin `woocommerce/*`
  write abilities fail-closed at dispatch
  (`RestDispatchGuard.php:125-145`, readonly enumerated);
  pinned schema exposes `grouped_products` on create/update
  (`ProductAbilityTrait.php:186`, `:515` `set_children`,
  save `:743`), so an **admin** ability create/update
  raw-syncs — admin-only residual. Woo MCP endpoint removed
  in 11.3 (`RestAbilityFactory.php:19`), no alternate seller
  route found.
- **wc/v1 create admin/seller.** Seller product/coupon
  writes incl. create/batch/nested variations fail-closed
  403 (`RestDispatchGuard.php:148-167`). Admin wc/v1 grouped
  create/routine raw-syncs: v1 controller extends
  `WC_REST_Posts_Controller` and fires
  `woocommerce_rest_insert_product`, not the `_product_object`
  hook the guard binds — admin-only residual, unchanged.
- **Variation reparent.** REST variation route blocks it:
  `check_variation_parent` (pinned variations v2 controller
  `:228-240`) 404s a parent mismatch on get/update/delete,
  and prepare sets parent_id only when 0 (`:397-399`).
  Product-endpoint update of a variation id 404s on post
  type. Product REST `parent_id` on a simple grouped child
  (pinned products controller `:960-961`) queues the **new**
  grouped parent's resync via after-save; the child remains
  grouped-listed/visible/buyable on the old parent
  (`get_primed_visible_children` filters visibility, not
  parentage), so no stale-low price is planted — the guard's
  parentless validation would only purge its row on the old
  parent's next routine save, opposite direction, no seller
  gain. No defect claimed.
- **meta_data create shapes.** Seller `meta_data[_price/
  _regular_price/_sale_price/dates]` on create refused 403
  pre-insert, audited (`PRODUCT_SENSITIVE_META`
  `PricingHooks.php:692-695`, recursive + id-form
  `sensitiveMetaKeys` `:710-744`); admin meta_data price on
  grouped create is resynced exact by the create bind +
  response refresh. `meta_data[_children]` (array) heals
  exact from persisted meta (E live 3); string/nested shapes
  cast through validated ids or fall back to the product
  object (`groupedChildIds` `RestDispatchGuard.php
  :1086-1098`) — purge direction only, no planted price.
  Duplicate `meta_data` entries resolve to the final
  persisted value the sync reads. Case-variant keys inert.
- **Scheduled publish.** REST create `status=future` +
  future `date_created` (pinned products controller `:792`,
  `:1155-1167`) binds the create sync exact with exact
  response price; form schedule binds on the auto-draft id;
  quick-edit date binds at guard entry. Cron
  `publish_future_post` (`wp-includes/post.php:5716-5739`)
  only flips status — rows exact as scheduled. Child
  changes between schedule and publish are the §2.1 /
  accepted child-change class, no new shape. Duplicate then
  schedule binds exact at schedule time.

## 4. Residuals and owner items

Residuals −0.07 standing: abilities guard fail-closes only
the `woocommerce/*` prefix −0.01; REST identity fee/shipping/
tax not judged −0.01; ledger/G2 33 partial, actuals
unrecorded, G2 red unsigned −0.02; held queue 500 dedupe cap
−0.01; large classes at frozen baselines (MetaCapGuard
+49/50 headroom 1, PricingHooks +47/50 headroom 3,
RestDispatchGuard 1443 lines uncapped, GW8 split debt)
−0.01; slug without shortcode check, owner-accepted −0.005;
multi-row revert collapse latent −0.005. Admin-only raw
surfaces (wc/v1, abilities, CSV grouped sync, duplicate
publish via those) are inside the abilities/large-class
residual class, not double-counted. Deduction table:
residuals −0.07, §2 defects −0.15 → **9.78/10** (r18 9.75,
delta +0.03; r18 fix returned +0.18, new delete-seam family
costs −0.15).

Owner items, separate, not code defects: G2 red and unsigned
(session/signatures), T56 coupon-cap source, T58 operator/
real data, GW11 lazy tab-5 limitation (0.10 open), GW8 1.10
+ GW21 0.75 split before phase-3 code (incl. RestDispatchGuard
1443-line split/cap, PricingHooks headroom 3), merchant/
seller data, push/CI, PHP coverage measurement. None blocks
or unblocks the checkpoint from this seat; §2 does.

## Result

The r18 create/variation/response seam is verified closed:
REST/batch/wc-analytics grouped create binds the unified
sync for the final id (exact validated rows/lookup/response,
zero audit, empty-validated stays empty, seller+admin),
variation save/delete under a grouped parent resyncs at
shutdown 11 after Woo's deferred raw sync, and PUT/batch/
analytics response bodies report the synced price — suites
green on own runs (710/9788, targeted 9/238, growth-cap
green), E's live 1–11 matrix judged valid. The hunt proved
the same integrity class on the post-level delete seam: a
grouped child's trash/restore/delete never resyncs the
parent (child `parent_id` 0, REST delete bypasses the WC
object, no trash/untrash/delete hook in core), leaving stale
low rows/lookup/REST price seller+admin zero audit; and the
seller can permanently force-delete any product (single
`force=true`, batch delete always force) against the
matrix's admin-only `delete_product`. **Score 9.78/10 (delta
+0.03 vs r18). Seller money safe: YES (filter/REST/catalogue
integrity NO). Commit local incomplete checkpoint: NO** from
the WP/Woo seat until child trash/restore/delete resyncs
grouped parents and seller force/batch delete is refused,
both locked seller+admin with E live. No push; G2 stays red
and unsigned.
