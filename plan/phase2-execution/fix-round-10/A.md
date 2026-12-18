# Phase 2 fix round 10 — A (core)

Base HEAD `aea1316` + uncommitted phase 2 + fix rounds 1–9
(B/C r10 work may also be in tree). Read audit-round-10
synthesis + wp-woo + security + architect + QA + merchant.
No commit/push, `refrence/` untouched, owner items untouched.
New logic landed in new `Pricing/RestDispatchGuard.php`;
growth cap green with NO baseline reset: PricingHooks 2293
(**+41**/50, was +48 — net −7 this round via in-place edits +
condensed stale docblocks), MetaCapGuard 3015 (+48,
untouched), Panel 1819 (+29, untouched) vs baseline
1790/2252/2967 (`node scripts/check-growth-cap.mjs` exit 0).
Coverage denominator: one new production file
(`RestDispatchGuard.php`) — E recount expected **83/90**
(phpunit.xml comment + JS denominator lock currently red
89→90 + docs are E/C refresh, not edited here).

## 1. wc/v1 products unguarded → fail-closed refusal

Chose the fail-closed branch: `RestDispatchGuard::guard`
(rest_pre_dispatch, wired in place of the r9 create-id
registration; it runs the r9 `guardRestCreateIds` after its
own checks) refuses every non-admin write (POST/PUT/PATCH/
DELETE) on `/wc/v1/products…` and `/wc/v1/coupons…` with an
audited (rate-limited) 403 `price_guard_rejected`, surface
`rest_v1_write_forbidden`, reason `wc_v1_{products,coupons}_
write_forbidden`. Covers PUT price/sale/dates, nested
`variations[]`, create, batch, delete, coupon create/update/
batch. Reads, wc/v2–v4 and admin are unaffected; the
legitimate seller paths (wc/v3, forms) keep full judging.
v1 enumeration (Woo 11.3.2 Version1/): orders + order-refunds
sit under MetaCapGuard's namespace-insensitive dispatch
guard; customers, customer-downloads, order-notes, product
attributes/terms/categories/tags/reviews/shipping-classes,
reports, tax-classes, taxes, webhooks carry no seller
price/coupon write (admin/manage_woocommerce-class caps the
seller matrix does not grant). Only products/coupons needed
the refusal.

## 2. Clear → reprice baseline bypass closed

- First-pricing an EXISTING id with price history is judged
  against its OWN baseline: `substituteDecision` delegates to
  `priceDecision` when `history->baseline(id)` is priced
  (product form/REST, variation form/object/REST), and
  `priceDecision` itself judges the step vs the baseline in
  the cleared state (quick-edit path included). Two-request
  probe regression: 1,000,000/500,000 → clear (audited,
  baseline seeded) → 100,000/90,000 and bare 10,000 refused
  403 with `baseline_regular=1000000` in audit; 950,000
  reprice still allowed.
- Clearing a priced product is judged/audited on every
  surface (explicit clear already audited + seeds the lock;
  sale-only clear now seeds too). Type change to
  variable/grouped (`RestDispatchGuard::typeClears`, REST
  `type` + form `product-type`) is judged as an explicit
  clear of prices AND sale bounds AND `_price`-only rows:
  surfaces `rest_type_clear(_dates)` /
  `product_meta_type_clear(_dates)`; form rejection also
  unsets `product-type` so Woo keeps the old type.
  Already-unpriced parent clears nothing, unaudited.
- `PriceHistory::baselineFromEntries` is priced-entry aware:
  a leading null entry (created unpriced → priced → cleared)
  no longer reads as a null baseline; priced state at the
  30-day cutoff wins, else first priced entry in-window;
  priced only before the window and cleared since = expired
  (canon window). Genuine no-history new product stays
  exempt and unaudited (regression-asserted).

## 3. Crafted batch non-scalar money/date → clean 403

`RestDispatchGuard` refuses bool/array/object money/date
values at rest_pre_dispatch, before Woo's batch prepare can
500: products + variations (`regular_price`, `sale_price`,
four sale-date keys) and coupons (`amount`,
`minimum_amount`, `maximum_amount`, `date_expires[_gmt]`),
create + update items, nested `variations[]` rows, and
top-level keys Woo copies into create subrequests. Audited
surface `rest_batch_crafted_type` with the exact field path
(e.g. `update.date_on_sale_from_gmt`); null stays legal
(isset semantics). Single-item shapes keep the existing
schema/pre-insert refusals; orders batch stays under
MetaCapGuard. Admin exempt (existing pattern).

## 4. Queue payload + mixed denominator

Blocked-queue conflict rows now carry `new_stock_status`
(+ `expected_stock_status`) beside the already-present
applied `new_regular`/`new_sale`/`sku`; immediate rollback
result conflicts carry the same applied target via
`BulkPriceBatch::conflictRow` (sku, expected/new regular/
sale, new/expected stock). Denominators exclude
never-applied rows: rollback `progress.total` and queue
`total_rows` (+ new queue `progress`) count applied-ever
rows only (rolled_back + applied/conflict), so
restored + conflicts + remaining reconciles on mixed
held/unchanged/invalid/error batches (regression: 8-row
batch, 4 never-applied → total 4).

## 5. Abandon audit after seal

`abandonBlocked` seals first, audits after. Seal-save
failure audits nothing, restores blocked, retry writes
exactly one `price_batch_rollback_abandoned` event
(store-decorator regression). Audit failure after the seal
restores blocked (failed audit wrote no row), so its retry
also writes exactly one; if that restore save also fails
the batch stays sealed/terminal and is reported
`audit_failed` — never a duplicate on retry.

## 6. Reason helper

`WooRequestParse::reasonText`: array/object/bool/null → `''`,
scalar → unslashed+trimmed. Wired at abandon handler,
`confirmedWithReason` (second-confirm flag must also be
scalar), both `reason_text` audit sites, and variation
confirm source. Array reason no longer satisfies the
abandon required-reason gate or the REST 10–20% second
confirm, and never audits as the literal `"Array"`
(regression: REST 15% cut refused with array reason,
allowed + truthfully audited with scalar reason).

## 7. Test isolation (seeds 2024/555/99/2025)

- `Phase2FixRound5ETest`: clears `jaam_audit_rl_*` coalesce
  transients in setUp/tearDown, pins user 7 on all stub
  globals + seller caps, save/restores caps/user/orders/
  options.
- `Phase2FixRound3BTest`: pins current user 0 on all stub
  globals, clears `jaam_price_result_*` + coalesce
  transients, save/restores caps/user/transients/options.
- `Phase2OptionsTest`: had no tearDown — now save/restores
  options/roles/mimes/post-types/caps/user/transients, pins
  admin caps and user **0** (the store's non-WP unit seam; a
  leaked positive id flips `inWordPress()` and demands a
  rollback token), clears coalesce transients.
- `SvgUploadGateTest` (broad-sweep victim): pins caps/user
  empty, save/restores hooks/mimes/caps/user/options/
  transients — a leaked `manage_options` had made the
  upload_files-only logo upload succeed.
- New `Phase2FixRound10ATest` itself save/restores all
  globals and unsets a leaked `jaam_d_products_handler`.
No assertion weakened anywhere.

## Tests

- New `tests/php/Phase2FixRound10ATest.php`: 8 tests /
  134 assertions (v1 matrix, crafted batch all types,
  two-request clear→reprice, history-vs-genuine-new +
  baseline vectors, type-clear REST+form, mixed denominator
  + queue/immediate payload, abandon save-failure retry,
  reason helper + REST confirm).
- Full PHPUnit: **OK (644 tests, 7270 assertions)** default
  order (includes B's r10 tests already in tree).
- Broad seed sweep, all green at 644/7270: seeds 42, 123,
  999, 7, 1, 13, 31337, 8, 12345, **2024, 555, 99, 2025**,
  plus `--order-by=reverse`. (PHPUnit deprecation notice 1,
  pre-existing.)
- Growth cap script exit 0 (above). JS denominator lock red
  only on the 89→90 count (E recount 83/90).

## E probe list (live, zero-change unless stated)

1. wc/v1 seller: PUT product price, PUT sale dates only,
   POST create with price, POST batch update, PUT nested
   `variations[]`, coupon POST/PUT/batch → all 403
   `price_guard_rejected`, product/coupon hash + history +
   audit (surface `rest_v1_write_forbidden`) checked; GET
   v1 still reads; admin v1 PUT still works; seller wc/v3
   PUT still judged normally.
2. Clear→reprice two requests (REST and form): priced
   1,000,000/500,000 → clear both (200, audit
   `price_single_changed`, history seeded) → reprice
   100,000/90,000 = 403 zero-change; reprice 950,000 = 200.
   Genuine new unpriced product first price = 200, no audit.
3. Type change: priced+dated simple → REST `type:variable`
   and `type:grouped` (no price keys) = 200 with
   `rest_type_clear` + `rest_type_clear_dates` audit and
   prices/dates/`_price` actually cleared; then reprice
   100,000 on the cleared id = 403. Form `product-type`
   variable same. Already-variable parent type re-save =
   no clear audit.
4. Crafted batch: products batch `date_on_sale_from_gmt:[]`,
   create `regular_price:{}`, variations batch
   `sale_price:[]`, coupons batch `amount:{}` /
   `date_expires:[]`, nested variations crafted, top-level
   crafted key + create → all clean 403 (not 500),
   zero-change, audit field path exact.
5. Queue: mixed batch (held/unchanged/invalid + applied)
   rollback conflict → queue row shows applied regular/
   sale/stock + sku, `total_rows`/`progress.total` =
   applied-ever only, restored+conflicts+remaining
   reconciles in immediate result and queue header.
6. Abandon: array reason `jaam_abandon_reason[]=x` refused
   (reason required); scalar reason abandons once, one
   audit event; retry after abandon refused. REST 15% cut
   with array `jaam_price_change_reason` = 403; scalar
   reason + confirm = 200, audit reason truthful.
7. Suites: full PHPUnit + 13-seed sweep + reverse (above),
   Vitest after E denominator recount 83/90, checker LAST.
