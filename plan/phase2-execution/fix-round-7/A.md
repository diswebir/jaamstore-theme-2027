# Phase 2 micro-fix round 7 — A (core)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`audit-round-7/{synthesis,security,wp-woo,architect,seo-perf}.md`.
Partition: core only (B theme, C docs, E live probes/integration).

## Fixes

### Parse exactly as Woo (security §3.1/3.2, wp-woo §1)

New `Roles/WooRequestParse.php` mirrors the Woo handler parse:
`absint()`, `intval()`, `wc_clean(wp_unslash(...))`,
`sanitize_text_field(wp_unslash(...))`, nonce unslash, absint id
lists. Live WP/Woo functions win; fallbacks mirror them in unit
tests. Applied to every priority-0 guard:

- `VariationBulkGuard`: empty `product_id`/`bulk_action` returns
  (Woo dies, no audit); `product_id` absint — `product_id=-{id}`
  is now judged, not waved through as `<= 0`; action/data
  `wc_clean(wp_unslash)`. Children bounded (`MAX_VARIATIONS=1000`
  cap+1 probe, fail-closed over cap, no `posts_per_page=-1`),
  rows + 30-day baselines batch-prefetched via
  `WooPriceRepository::rowsByIds` (no per-variation
  `currentRow()`/`baseline()` N+1).
- `MetaCapGuard::guardOrderItemAjax`: mark-order-status is GET
  (`_wpnonce`, sanitize status, absint order_id); other item AJAX
  is POST with absint order_id; nonce proof first, including
  `calc_line_taxes` whose Woo nonce is `calc-totals`, not
  `order-item` (verified in Woo 11.3.2 TaxesController). Item/rate
  ids absint in the pure reduction, save-items data looked up by
  the raw posted key exactly as `wc_save_order_items` does.
- Refund AJAX (`refund_line_items`, `delete_refund`) and negative
  fee: nonce proof before any audit; rejection audit rate-limited
  with a constant object id so varying refund/order ids coalesce
  into one row per window; refund ids absint list, fee amount
  `wc_clean(wp_unslash)`, order_id absint.
- Order meta AJAX: Woo source `$_POST` (REQUEST test seam),
  order/meta ids exact `intval` (Woo does not absint there),
  meta key `sanitize_text_field(wp_unslash)`. Delete-note id exact
  intval from POST.
- `DownloadAccessGuard`: grant order_id/loop intval, product_ids
  absint list; revoke download_id wc_clean, product/order intval,
  permission_id absint (negative owned permission judged by
  ownership before Woo deletes it).

### Sale-date day truncation (security §3.1b, wp-woo §2)

`SaleDateClock::parseFormBound()` mirrors Woo form storage:
truncate to day boundary, with the offset/Z date taken in UTC
(Woo `date()` under WordPress) and then read site-local by the
setter; naive input keeps its written date. Bulk schedule judges
the truncated bound; array-shaped schedule dates refuse cleanly
with no PHP warnings. Product/variation form bounds truncate via
`PricingHooks::parseFormSaleDate`. Quick-edit is exact Woo: only
`''`/valid `Y-m-d` apply, a timed string leaves the persisted
bound unchanged (`parseQuickEditSaleDate`). REST dates keep the
posted instant (no truncation).

### REST meta id-form, line meta, identity (security §3.4, wp-woo §3)

`OrderIdentityGuard` now resolves meta entries by posted key AND
the persisted key their `id` renames/deletes
(`metaEntryGuarded`/`metaListGuarded`/`payloadLineMetaGuarded`/
`metaByMid`); unknown mid adds a new row under the posted key
(judged), unknown persisted map fails closed. Internal line-item
meta keys per family (line/fee/shipping/tax/coupon, incl.
`_reduced_stock`, `_restock_refunded_items`, `_jaam_*`) are
guarded on create, paid update, and unpaid update (id-form on an
unpaid order no longer slips past the paid-only pre-check).
Paid line identity adds `name`/`tax_class` ('' ≡ 'standard') and
`sku` (Woo resolves the product from a non-empty sku before
product_id; exact echo passes, swap/unknown fails closed with
the same clean 403). Product/coupon/variation sensitive-meta
scan resolves top-level id-form against a fresh-loaded persisted
meta map (Woo mutates the pre-insert object with posted meta
before the guard runs).

### Download proof + refunded ruling (security §3.6, wp-woo §4)

Grant success audit only after Woo preconditions are proven:
`loop`/`order_id`/`product_ids` present (missing = Woo dies, no
audit row at all), billing email non-empty, every requested
product downloadable **with files**. Ruling: a fully refunded
order (status `refunded`, or refunded total covering the order
total) carries no seller re-issuable download entitlement even
with `date_paid` set — seller grant/regenerate refused, admin
goodwill grant still allowed and audited.

### Lease heartbeat, rollback terminal, recovery budget (architect §1/§2, seo-perf)

- `BulkPriceBatch::renewClaim()`: a running slice renews
  `claimed_at` by CAS when ≥60s old, before each row and before
  persisting; claim lost aborts without saving (already-written
  rows are idempotent for the winner). A slice hanging past the
  900s lease therefore cannot be reclaimed under a live executor;
  exactly one executor writes each row. Honest bound: one single
  writer call hanging past the lease can still overlap on that
  one row — heartbeat bounds the overlap to that row.
- Rollback all-conflict is terminal: status `rollback_blocked`
  (fits `status varchar(16)`), `claimed_at=null`, items reset to
  `applied`. Recovery never picks it up (no loop, no re-audit);
  manual retry is allowed and window-exempt. Retention prune
  includes the terminal status. Observed, not fixed here: item
  status `rollback_conflict` is 17 chars against
  `jaam_price_batch_items.status varchar(16)` (pre-existing r6);
  integration/E should widen or rename with a migration decision.
- Recovery budget is rows **examined**, not writes
  (`examined` on apply/rollback outcomes). Stuck batches are
  fetched as bounded IDs (`PriceBatchStore::stuckBatchIds`,
  +1 probe), one full batch loaded at a time, at most
  `MAX_RECOVERY_BATCHES=5` attempted per call; the last outcome
  flags `recovery_remaining` and `PricingHooks` re-arms cron on
  incomplete **or** exact-budget-exhaust with batches remaining.
- Production rollback handler passes `rowsByIds` prefetch
  (seo-perf §9).

### Enumeration (security §3.5)

- `POST /wc/v3/orders/{id}/refunds/preview` is a refund-cap
  surface in the detector.
- `products/batch` / `coupons/batch`: Woo `batch_items` calls
  `create_item`/`update_item` per item, so per-item pre-insert
  price/coupon + sensitive-meta (incl. id-form) guards are the
  batch guard; partial success per item, refused item zero-change.
- `wp/v2/product`: seller `edit_products` operational surface;
  price meta is not REST-registered (`show_in_rest`), permanent
  delete cap-blocked, trash is the matrix seller surface.
- CSV importer: Woo requires `edit_products` + `import`; seller
  caps carry no `import`/`export`/`manage_woocommerce`/delete_*.
- Order actions: `send_order_details[_admin]` operational,
  `regenerate_download_permissions` judged, any unknown
  extension action stripped for a seller with rate-limited
  `order_action_rejected` audit (new closed-list event); admin
  untouched.
- Threat-model §2.1 rows added for preview, products/coupons
  batch, `wp/v2/product`, CSV importer, unknown order actions
  (C had already added the send-details row).

## Growth cap

New classes preferred (`WooRequestParse`, logic in
`OrderIdentityGuard`). Measured by `scripts/check-growth-cap.mjs`:
PricingHooks 2203 → 2252 (**+49**), MetaCapGuard 2921 → 2967
(**+46**), Panel 1790 → 1790 (+0, B partition). Baseline not
updated by A; integration records the delta.

## Tests

New `tests/php/Phase2FixRound7ATest.php` (11 tests): Woo parse
mirror; bulk negative product_id set-price + 90% sale refused,
bad nonce no audit, bounded-children source contract; order-item
negative order_id remove + mark-refunded zero-change, calc-totals
nonce, negative item/rate ids; refund audit after nonce +
rate-limit coalescing across varying ids; bulk schedule/form/
quick-edit truncation incl. offset UTC-date edge and array date;
REST meta id-form, nested line meta, sku/name/tax_class identity,
product sensitive id-form; download loop/email/file proof,
refunded ruling, negative permission ownership; enumeration
preview/batch/caps/order actions; lease heartbeat race
exactly-one + slow-slice completion; rollback 60-row
all-conflict terminal/no-recovery-loop/manual retry; recovery
examined budget ≤25 at 0 writes, preload cap, rearm flag,
rollback rowsByIds source contract.

Old tests updated only where the Woo-exact contract changed:
r4/r5 AJAX fixtures now send the real Woo nonce (and POST
method), r6 download fixtures send `loop`/billing email/files,
r4 fee loop clears the audit-rate window per amount, FixRound3C
retention status list includes `rollback_blocked`.

Full PHPUnit (portable PHP 8.4.23): **OK (521 tests, 6253
assertions)** at A completion; B/C/E work in the shared tree may
move the count after this report.

## Live probes for E (not executed by A)

Zero-change assertions (hash/diff of order, items, stock, notes,
meta, audit count), not status alone:

1. Bulk `product_id=-{id}` set regular price to 1; sale-from-
   regular 90%; schedule `date_from` timed/offset expanding a
   deep sale. Expect 403, variation prices/dates unchanged.
2. `remove_order_item` + `mark_order_status` with
   `order_id=-{paid id}` (valid nonces): 403, item/stock/notes/
   status unchanged. `calc_line_taxes` cut with `calc-totals`
   nonce and negative order_id.
3. REST order update: meta `{id:<mid of _jaam_ row>,
   key:"innocent", value:null}` paid and unpaid; nested line
   `_reduced_stock`; sku swap with product_id echo; name and
   tax_class swap. Expect clean 403, order hash unchanged.
   Product/coupon meta id-form rename of `_regular_price` /
   coupon sensitive row.
4. `delete_refund` bad nonce (no audit row), then valid nonce
   with varying refund ids (one coalesced audit row).
5. Download grant missing `loop`, empty billing email,
   downloadable product with no files (no success audit);
   refunded order seller grant + regenerate refused, admin
   grant audited; revoke negative owned vs cross-order
   permission id.
6. `refunds/preview` seller POST 403; `products/batch` +
   `coupons/batch` one evil item + one legitimate item (evil
   zero-change, legitimate lands, per-item error named);
   `wp/v2/product` price-meta attempt has no effect, delete
   refused; importer screen/AJAX cap-refused; unknown
   `wc_order_action` stripped for seller, send-details stands.
7. Batch: long slice past lease with concurrent recovery
   (exactly one writer per row); 60-row all-conflict rollback
   reaches `rollback_blocked`, recovery does not re-run it,
   manual retry after price fix succeeds; conflict-heavy stuck
   batches: one recovery call examines ≤25 rows, exact exhaust
   re-arms cron.

## Not claimed closed

Seller-role/G2 pass (needs E live probes + audit r8), T56 coupon
cap owner decision, contact channel, held dedupe 500, logo/SVG,
audit-failure alert, dismiss/secret regex, G2 owner items, and
the item-status varchar(16) truncation noted above.
